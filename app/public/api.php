<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

$libDir = getenv('ONITOK_GET_LIB_DIR') ?: (is_dir(dirname(__DIR__) . '/onitok-get-app/lib')
    ? dirname(__DIR__) . '/onitok-get-app/lib'
    : dirname(__DIR__) . '/lib');

require_once $libDir . '/GetConfig.php';
require_once $libDir . '/GetAuth.php';
require_once $libDir . '/GetStore.php';
require_once $libDir . '/GetReleases.php';

use Onitok\Get\GetAuth;
use Onitok\Get\GetConfig;
use Onitok\Get\GetReleases;
use Onitok\Get\GetStore;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');

$sendJson = static function (int $status, array $payload): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

try {
    $op = (string)($_GET['op'] ?? '');
    $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $cfg = GetConfig::load();

    if ($op === 'healthz' && $method === 'GET') {
        $sendJson(200, ['ok' => true, 'service' => 'onitok-get', 'schema' => 'onitok.get/v1', 'auth_required' => true]);
    }

    if ($op === 'auth/login' && $method === 'GET') {
        GetAuth::beginLogin($cfg);
    }

    if ($op === 'auth/callback' && $method === 'GET') {
        GetAuth::handleCallback($cfg, $_GET);
        header('Location: /', true, 302);
        exit;
    }

    if ($op === 'session' && $method === 'GET') {
        $actor = GetAuth::actor();
        $sendJson(200, [
            'ok' => true,
            'authenticated' => $actor !== null,
            'email' => $actor['email'] ?? null,
            'csrf' => GetAuth::csrfToken(),
        ]);
    }

    if ($op === 'auth/logout' && $method === 'POST') {
        GetAuth::requireCsrf();
        GetAuth::logout();
        $sendJson(200, ['ok' => true]);
    }

    $store = new GetStore((string)$cfg['db_path']);

    // Download allows authenticated PersonAuth cookie OR valid Bearer token bound to a PersonAuth user
    if ($op === 'download' && $method === 'GET') {
        $actor = GetAuth::actor();
        $via = 'session';
        if ($actor === null) {
            $bearer = GetAuth::extractBearerToken($_SERVER);
            $actor = $store->authenticateBearer($bearer);
            $via = 'bearer';
        }
        if ($actor === null) {
            $sendJson(401, ['ok' => false, 'error' => 'Pobieranie pakietu .deb wymaga zalogowania przez PersonAuth lub ważnego tokenu Bearer.']);
        }
        $file = trim((string)($_GET['file'] ?? ''));
        if ($file === '') {
            $rels = GetReleases::listReleases($cfg);
            $file = (string)($rels['releases'][0]['filename'] ?? '');
        }
        $artifact = GetReleases::resolveArtifact($cfg, $file);
        $store->recordDownload(
            (string)$actor['sub'],
            (string)$actor['email'],
            (string)$artifact['filename'],
            (string)$artifact['sha256'],
            $via,
            (string)($_SERVER['REMOTE_ADDR'] ?? '')
        );

        header('Content-Type: application/vnd.debian.binary-package');
        header('Content-Disposition: attachment; filename="' . $artifact['filename'] . '"');
        header('Content-Length: ' . $artifact['size_bytes']);
        header('X-Artifact-Sha256: ' . $artifact['sha256']);
        readfile((string)$artifact['path']);
        exit;
    }

    // All remaining endpoints require active PersonAuth browser session (fail-closed HTTP 401)
    $actor = GetAuth::requireUser();

    if ($op === 'releases' && $method === 'GET') {
        $sendJson(200, ['ok' => true] + GetReleases::listReleases($cfg));
    }

    if ($op === 'tokens/list' && $method === 'GET') {
        $sendJson(200, ['ok' => true, 'tokens' => $store->listTokens((string)$actor['sub'])]);
    }

    if ($op === 'downloads' && $method === 'GET') {
        $sendJson(200, ['ok' => true, 'downloads' => $store->listDownloads((string)$actor['sub'])]);
    }

    if ($op === 'tokens/create' && $method === 'POST') {
        GetAuth::requireCsrf();
        $raw = (string)file_get_contents('php://input', false, null, 0, 16384);
        $body = json_decode($raw, true);
        $label = is_array($body) ? (string)($body['label'] ?? '') : '';
        $tok = $store->createToken((string)$actor['sub'], (string)$actor['email'], (int)$cfg['token_ttl_seconds'], $label);
        $sendJson(200, ['ok' => true, 'token' => $tok]);
    }

    if ($op === 'tokens/revoke' && $method === 'POST') {
        GetAuth::requireCsrf();
        $raw = (string)file_get_contents('php://input', false, null, 0, 16384);
        $body = json_decode($raw, true);
        $id = is_array($body) ? trim((string)($body['id'] ?? '')) : '';
        if ($id === '') {
            $sendJson(400, ['ok' => false, 'error' => 'Brak identyfikatora tokenu.']);
        }
        $revoked = $store->revokeToken((string)$actor['sub'], $id);
        $sendJson(200, ['ok' => true, 'revoked' => $revoked]);
    }

    $sendJson(400, ['ok' => false, 'error' => 'Nieznana operacja API.']);
} catch (\Throwable $e) {
    $code = $e->getCode();
    $status = (is_int($code) && $code >= 400 && $code < 600) ? $code : 500;
    $sendJson($status, ['ok' => false, 'error' => $e->getMessage()]);
}
