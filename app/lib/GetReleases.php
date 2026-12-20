<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

namespace Onitok\Get;

use RuntimeException;

/**
 * Release catalog and authenticated .deb artifact resolver (artifacts stored outside webroot).
 */
final class GetReleases
{
    public const FILENAME_PATTERN = '/^onitok-infra_[0-9]+\.[0-9]+\.[0-9]+_[a-z0-9]+\.deb$/';

    public static function listReleases(array $cfg): array
    {
        $dir = (string)($cfg['releases_dir'] ?? '');
        $manifest = $dir . '/releases.json';
        if (!is_file($manifest)) {
            return ['schema' => 'onitok.releases/v1', 'latest' => null, 'releases' => []];
        }
        $decoded = json_decode((string)file_get_contents($manifest), true);
        if (!is_array($decoded) || !is_array($decoded['releases'] ?? null)) {
            return ['schema' => 'onitok.releases/v1', 'latest' => null, 'releases' => []];
        }
        $clean = [];
        foreach ($decoded['releases'] as $rel) {
            if (!is_array($rel)) {
                continue;
            }
            $fn = (string)($rel['filename'] ?? '');
            if (preg_match(self::FILENAME_PATTERN, $fn) !== 1) {
                continue;
            }
            $path = $dir . '/' . $fn;
            if (!is_file($path)) {
                continue;
            }
            $clean[] = [
                'version' => (string)($rel['version'] ?? ''),
                'package' => (string)($rel['package'] ?? 'onitok-infra'),
                'arch' => (string)($rel['arch'] ?? 'all'),
                'filename' => $fn,
                'sha256' => (string)($rel['sha256'] ?? hash_file('sha256', $path)),
                'size_bytes' => (int)($rel['size_bytes'] ?? filesize($path)),
                'built_at' => (string)($rel['built_at'] ?? ''),
                'min_requirements' => (string)($rel['min_requirements'] ?? 'Linux, Python 3.10+, Docker Compose v2'),
            ];
        }
        return [
            'schema' => 'onitok.releases/v1',
            'latest' => $decoded['latest'] ?? ($clean[0]['version'] ?? null),
            'releases' => $clean,
        ];
    }

    public static function resolveArtifact(array $cfg, string $filename): array
    {
        if (preg_match(self::FILENAME_PATTERN, $filename) !== 1) {
            throw new RuntimeException('Nieprawidłowa nazwa pakietu .deb.', 400);
        }
        $dir = (string)($cfg['releases_dir'] ?? '');
        $path = $dir . '/' . $filename;
        if (!is_file($path)) {
            throw new RuntimeException('Żądany pakiet .deb nie istnieje.', 404);
        }
        $realDir = realpath($dir);
        $realPath = realpath($path);
        if ($realDir === false || $realPath === false || !str_starts_with($realPath, $realDir . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Błąd ścieżki artefaktu.', 400);
        }
        return [
            'filename' => $filename,
            'path' => $realPath,
            'size_bytes' => (int)filesize($realPath),
            'sha256' => (string)hash_file('sha256', $realPath),
        ];
    }
}
