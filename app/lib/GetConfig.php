<?php
// SPDX-License-Identifier: Apache-2.0
declare(strict_types=1);

namespace Onitok\Get;

/**
 * Runtime configuration loader for get.onitok.com.
 */
final class GetConfig
{
    public const DEFAULT_CONFIG_FILE = '/var/www/vhosts/onitok.com/onitok-get-private/get.config.php';
    public const DEFAULT_DB_FILE = '/var/www/vhosts/onitok.com/onitok-get-private/get.sqlite';
    public const DEFAULT_RELEASES_DIR = '/var/www/vhosts/onitok.com/onitok-get-private/releases';

    public static function load(): array
    {
        $envCfg = getenv('ONITOK_GET_CONFIG');
        $file = (is_string($envCfg) && $envCfg !== '') ? $envCfg : self::DEFAULT_CONFIG_FILE;
        $loaded = is_file($file) ? (require $file) : [];
        if (!is_array($loaded)) {
            $loaded = [];
        }

        $envDb = getenv('ONITOK_GET_DB');
        $dbPath = (is_string($envDb) && $envDb !== '')
            ? $envDb
            : (string)($loaded['db_path'] ?? self::DEFAULT_DB_FILE);

        $envRel = getenv('ONITOK_GET_RELEASES_DIR');
        $relDir = (is_string($envRel) && $envRel !== '')
            ? $envRel
            : (string)($loaded['releases_dir'] ?? self::DEFAULT_RELEASES_DIR);

        return [
            'base_url' => rtrim((string)($loaded['base_url'] ?? 'https://get.onitok.com'), '/'),
            'personauth_issuer' => rtrim((string)($loaded['personauth_issuer'] ?? 'https://personauth.com'), '/'),
            'personauth_client_id' => (string)($loaded['personauth_client_id'] ?? 'get-onitok-com'),
            'personauth_redirect_uri' => (string)($loaded['personauth_redirect_uri'] ?? 'https://get.onitok.com/auth-callback.php'),
            'db_path' => $dbPath,
            'releases_dir' => rtrim($relDir, '/'),
            'token_ttl_seconds' => max(60, (int)($loaded['token_ttl_seconds'] ?? 900)),
        ];
    }
}
