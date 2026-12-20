<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/lib/GetConfig.php';
require_once dirname(__DIR__) . '/app/lib/GetStore.php';
require_once dirname(__DIR__) . '/app/lib/GetReleases.php';
require_once dirname(__DIR__) . '/app/lib/GetAuth.php';
require_once dirname(__DIR__) . '/app/lib/GetRenderer.php';

use Onitok\Get\GetConfig;
use Onitok\Get\GetReleases;
use Onitok\Get\GetRenderer;
use Onitok\Get\GetStore;

function assertGet(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

$tmp = sys_get_temp_dir() . '/onitok-get-test-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
$relDir = $tmp . '/releases';
mkdir($relDir, 0700, true);

try {
    $debName = 'onitok-infra_0.2.0_all.deb';
    $debContent = "!<arch>\ndebian-binary   0           0     0     100644  4         `\n2.0\n";
    file_put_contents($relDir . '/' . $debName, $debContent);
    $debSha = hash('sha256', $debContent);
    file_put_contents($relDir . '/releases.json', json_encode([
        'schema' => 'onitok.releases/v1',
        'latest' => '0.2.0',
        'releases' => [[
            'version' => '0.2.0',
            'package' => 'onitok-infra',
            'arch' => 'all',
            'filename' => $debName,
            'sha256' => $debSha,
            'size_bytes' => strlen($debContent),
            'built_at' => '2026-12-20T22:00:00Z',
        ]],
    ]));

    $cfgFile = $tmp . '/get.config.php';
    $dbFile = $tmp . '/get.sqlite';
    file_put_contents($cfgFile, "<?php\nreturn " . var_export([
        'base_url' => 'http://127.0.0.1:18997',
        'db_path' => $dbFile,
        'releases_dir' => $relDir,
        'token_ttl_seconds' => 900,
    ], true) . ";\n");

    putenv("ONITOK_GET_CONFIG={$cfgFile}");
    putenv("ONITOK_GET_DB={$dbFile}");
    putenv("ONITOK_GET_RELEASES_DIR={$relDir}");

    $cfg = GetConfig::load();
    $list = GetReleases::listReleases($cfg);
    assertGet(count($list['releases']) === 1 && $list['releases'][0]['sha256'] === $debSha, 'listReleases matches sha256');

    // Path traversal rejection
    $traversalBlocked = false;
    try {
        GetReleases::resolveArtifact($cfg, '../get.config.php');
    } catch (\Throwable $e) {
        $traversalBlocked = $e->getCode() === 400;
    }
    assertGet($traversalBlocked, 'path traversal rejected with 400');

    // Store token lifecycle & audit
    $store = new GetStore($dbFile);
    $tok = $store->createToken('sub_alice', 'alice@acme.example', 900, 'srv-01');
    assertGet(str_starts_with($tok['token'], 'onitok_dl_'), 'token prefix');
    $auth = $store->authenticateBearer($tok['token']);
    assertGet($auth !== null && $auth['email'] === 'alice@acme.example', 'bearer auth succeeds');

    // Renderer hides download links when logged out
    $loggedOutHtml = GetRenderer::render(null, 'csrf_test', $cfg, $list, [], []);
    assertGet(!str_contains($loggedOutHtml, 'op=download'), 'logged-out HTML hides download links');
    assertGet(str_contains($loggedOutHtml, 'Zaloguj się przez PersonAuth'), 'logged-out HTML shows login gate');

    // Start PHP built-in server to test live HTTP auth gating + Bearer download
    $port = 18997;
    $pubDir = dirname(__DIR__) . '/app/public';
    $libDir = dirname(__DIR__) . '/app/lib';
    $cmd = sprintf(
        'ONITOK_GET_LIB_DIR=%s ONITOK_GET_CONFIG=%s ONITOK_GET_DB=%s ONITOK_GET_RELEASES_DIR=%s php -S 127.0.0.1:%d -t %s >/dev/null 2>&1 & echo $!',
        escapeshellarg($libDir),
        escapeshellarg($cfgFile),
        escapeshellarg($dbFile),
        escapeshellarg($relDir),
        $port,
        escapeshellarg($pubDir)
    );
    $pid = trim((string)shell_exec($cmd));
    register_shutdown_function(static function () use ($pid): void {
        if ($pid !== '' && ctype_digit($pid)) {
            exec('kill ' . (int)$pid . ' >/dev/null 2>&1');
        }
    });

    // Wait up to 2s
    for ($i = 0; $i < 20; $i++) {
        $ctx = stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]);
        $h = @file_get_contents("http://127.0.0.1:{$port}/api.php?op=healthz", false, $ctx);
        if (is_string($h) && str_contains($h, '"ok":true')) {
            break;
        }
        usleep(100000);
    }

    $httpGet = static function (string $url, array $headers = []): array {
        $hdrStr = implode("\r\n", $headers);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $hdrStr,
                'ignore_errors' => true,
                'timeout' => 3,
            ],
        ]);
        $body = (string)@file_get_contents($url, false, $ctx);
        $statusLine = $http_response_header[0] ?? 'HTTP/1.1 000';
        preg_match('/\s(\d{3})\s/', $statusLine, $m);
        return ['code' => (int)($m[1] ?? 0), 'body' => $body];
    };

    // Unauthenticated requests MUST fail closed with 401
    $unauthDl = $httpGet("http://127.0.0.1:{$port}/api.php?op=download&file=" . urlencode($debName));
    assertGet($unauthDl['code'] === 401, 'unauthenticated download returns HTTP 401');

    $unauthRel = $httpGet("http://127.0.0.1:{$port}/api.php?op=releases");
    assertGet($unauthRel['code'] === 401, 'unauthenticated releases list returns HTTP 401');

    // Invalid bearer MUST fail with 401
    $badBearer = $httpGet("http://127.0.0.1:{$port}/api.php?op=download&file=" . urlencode($debName), [
        'Authorization: Bearer onitok_dl_invalid_token_1234567890',
    ]);
    assertGet($badBearer['code'] === 401, 'invalid bearer returns HTTP 401');

    // Valid bearer MUST download exact .deb bytes + log audit
    $okDl = $httpGet("http://127.0.0.1:{$port}/api.php?op=download&file=" . urlencode($debName), [
        'Authorization: Bearer ' . $tok['token'],
    ]);
    assertGet($okDl['code'] === 200 && $okDl['body'] === $debContent, 'valid bearer downloads exact .deb payload');

    $dls = $store->listDownloads('sub_alice');
    assertGet(count($dls) === 1 && $dls[0]['via'] === 'bearer' && $dls[0]['sha256'] === $debSha, 'download audit recorded');

    // Revoked bearer MUST fail with 401
    assertGet($store->revokeToken('sub_alice', $tok['id']), 'token revoked');
    $revokedDl = $httpGet("http://127.0.0.1:{$port}/api.php?op=download&file=" . urlencode($debName), [
        'Authorization: Bearer ' . $tok['token'],
    ]);
    assertGet($revokedDl['code'] === 401, 'revoked bearer returns HTTP 401');

    echo "PASS: all onitok-com/get unit + HTTP auth-gate tests passed\n";
} finally {
    exec('rm -rf ' . escapeshellarg($tmp));
}
