<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

$libDir = getenv('ONITOK_GET_LIB_DIR') ?: (is_dir(dirname(__DIR__) . '/onitok-get-app/lib')
    ? dirname(__DIR__) . '/onitok-get-app/lib'
    : dirname(__DIR__) . '/lib');

require_once $libDir . '/GetConfig.php';
require_once $libDir . '/GetAuth.php';

use Onitok\Get\GetAuth;
use Onitok\Get\GetConfig;

try {
    $cfg = GetConfig::load();
    GetAuth::handleCallback($cfg, $_GET);
    header('Location: /', true, 302);
    exit;
} catch (\Throwable $e) {
    $code = $e->getCode();
    http_response_code((is_int($code) && $code >= 400 && $code < 600) ? $code : 403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pl"><meta charset="utf-8"><title>Błąd logowania</title>'
        . '<body style="font-family:sans-serif;background:#070b14;color:#e2e8f0;padding:40px">'
        . '<h2>Błąd logowania PersonAuth (get.onitok.com)</h2><p>'
        . htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</p><p><a style="color:#38bdf8" href="/">Wróć do get.onitok.com</a></p></body></html>';
}
