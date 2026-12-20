<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

namespace Onitok\Get;

use PDO;
use RuntimeException;

/**
 * SQLite store for time-bounded CLI download tokens and authenticated download audit logs.
 */
final class GetStore
{
    private PDO $pdo;

    public function __construct(string $dbPath)
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Nie można utworzyć katalogu bazy pobrań.', 500);
        }
        $this->pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS download_tokens (
    id TEXT PRIMARY KEY,
    token_hash TEXT UNIQUE NOT NULL,
    token_prefix TEXT NOT NULL,
    sub TEXT NOT NULL,
    email TEXT NOT NULL,
    label TEXT NOT NULL DEFAULT '',
    expires_at INTEGER NOT NULL,
    revoked_at INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS download_audit (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sub TEXT NOT NULL,
    email TEXT NOT NULL,
    filename TEXT NOT NULL,
    sha256 TEXT NOT NULL,
    via TEXT NOT NULL,
    remote_ip TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL
);
SQL);
    }

    public function createToken(string $sub, string $email, int $ttlSeconds, string $label = ''): array
    {
        $rawToken = 'onitok_dl_' . bin2hex(random_bytes(24));
        $hash = hash('sha256', $rawToken);
        $id = 'tok_' . bin2hex(random_bytes(8));
        $now = time();
        $exp = $now + max(60, min(86400, $ttlSeconds));
        $cleanLabel = mb_substr(trim($label), 0, 80);

        $stmt = $this->pdo->prepare(<<<SQL
INSERT INTO download_tokens (id, token_hash, token_prefix, sub, email, label, expires_at, revoked_at, created_at)
VALUES (:id, :hash, :prefix, :sub, :email, :label, :exp, 0, :created)
SQL);
        $stmt->execute([
            ':id' => $id,
            ':hash' => $hash,
            ':prefix' => substr($rawToken, 0, 16) . '…',
            ':sub' => $sub,
            ':email' => $email,
            ':label' => $cleanLabel,
            ':exp' => $exp,
            ':created' => gmdate('c', $now),
        ]);

        return [
            'id' => $id,
            'token' => $rawToken,
            'token_prefix' => substr($rawToken, 0, 16) . '…',
            'label' => $cleanLabel,
            'expires_at' => gmdate('c', $exp),
            'expires_in_seconds' => $exp - $now,
        ];
    }

    public function listTokens(string $sub): array
    {
        $stmt = $this->pdo->prepare(<<<SQL
SELECT id, token_prefix, label, expires_at, revoked_at, created_at
FROM download_tokens
WHERE sub = :sub
ORDER BY created_at DESC
LIMIT 20
SQL);
        $stmt->execute([':sub' => $sub]);
        $rows = $stmt->fetchAll();
        $now = time();
        foreach ($rows as &$row) {
            $exp = (int)$row['expires_at'];
            $rev = (int)$row['revoked_at'];
            $row['active'] = $rev === 0 && $exp >= $now;
            $row['expires_at_iso'] = gmdate('c', $exp);
        }
        return $rows;
    }

    public function revokeToken(string $sub, string $tokenId): bool
    {
        $stmt = $this->pdo->prepare(<<<SQL
UPDATE download_tokens
SET revoked_at = :now
WHERE id = :id AND sub = :sub AND revoked_at = 0
SQL);
        $stmt->execute([':now' => time(), ':id' => $tokenId, ':sub' => $sub]);
        return $stmt->rowCount() > 0;
    }

    public function authenticateBearer(string $rawToken): ?array
    {
        if ($rawToken === '') {
            return null;
        }
        $hash = hash('sha256', $rawToken);
        $stmt = $this->pdo->prepare(<<<SQL
SELECT id, sub, email, expires_at, revoked_at
FROM download_tokens
WHERE token_hash = :hash
LIMIT 1
SQL);
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        if ((int)$row['revoked_at'] !== 0 || (int)$row['expires_at'] < time()) {
            return null;
        }
        return [
            'sub' => (string)$row['sub'],
            'email' => (string)$row['email'],
            'token_id' => (string)$row['id'],
        ];
    }

    public function recordDownload(string $sub, string $email, string $filename, string $sha256, string $via, string $remoteIp): void
    {
        $stmt = $this->pdo->prepare(<<<SQL
INSERT INTO download_audit (sub, email, filename, sha256, via, remote_ip, created_at)
VALUES (:sub, :email, :filename, :sha256, :via, :ip, :created)
SQL);
        $stmt->execute([
            ':sub' => $sub,
            ':email' => $email,
            ':filename' => $filename,
            ':sha256' => $sha256,
            ':via' => $via,
            ':ip' => mb_substr($remoteIp, 0, 64),
            ':created' => gmdate('c'),
        ]);
    }

    public function listDownloads(string $sub): array
    {
        $stmt = $this->pdo->prepare(<<<SQL
SELECT filename, sha256, via, remote_ip, created_at
FROM download_audit
WHERE sub = :sub
ORDER BY id DESC
LIMIT 20
SQL);
        $stmt->execute([':sub' => $sub]);
        return $stmt->fetchAll();
    }
}
