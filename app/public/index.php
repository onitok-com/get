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
require_once $libDir . '/GetRenderer.php';

use Onitok\Get\GetAuth;
use Onitok\Get\GetConfig;
use Onitok\Get\GetReleases;
use Onitok\Get\GetRenderer;
use Onitok\Get\GetStore;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

try {
    $cfg = GetConfig::load();
    $csrf = GetAuth::csrfToken();
    $actor = GetAuth::actor();
    $releases = ['schema' => 'onitok.releases/v1', 'latest' => null, 'releases' => []];
    $tokens = [];
    $downloads = [];
    if ($actor !== null) {
        $releases = GetReleases::listReleases($cfg);
        $store = new GetStore((string)$cfg['db_path']);
        $tokens = $store->listTokens((string)$actor['sub']);
        $downloads = $store->listDownloads((string)$actor['sub']);
    }
    echo GetRenderer::render($actor, $csrf, $cfg, $releases, $tokens, $downloads);
} catch (\Throwable $e) {
    $code = $e->getCode();
    http_response_code((is_int($code) && $code >= 400 && $code < 600) ? $code : 500);
    echo 'Onitok Get error: ' . GetRenderer::h($e->getMessage());
}
