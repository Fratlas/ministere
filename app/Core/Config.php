<?php
/**
 * Chargement de la configuration (fichier local + variables d'environnement).
 * Aucun secret n'est stocke dans le code versionne.
 */
final class Config
{
    private static ?array $data = null;

    private const DEFAULTS = [
        'app_env' => 'production',
        'db' => ['host' => '127.0.0.1', 'port' => '3306', 'name' => '', 'user' => '', 'pass' => ''],
        'security' => [
            'force_https' => true,
            'csp_mode' => 'enforce',
            'trust_proxy' => false,
            'rate_limit_per_minute' => 300,
            'login_max_attempts' => 5,
            'login_lockout_seconds' => 900,
            'session_idle_timeout' => 1800,
            'session_absolute_timeout' => 28800,
            'admin_ip_allowlist' => [],
        ],
        'cache_ttl' => 300,
    ];

    private static function load(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }

        $data = self::DEFAULTS;
        $file = APP_ROOT . '/config/config.local.php';
        if (is_file($file)) {
            $local = require $file;
            if (is_array($local)) {
                $data = array_replace_recursive($data, $local);
            }
        }

        $env = [
            'APP_ENV' => ['app_env'],
            'DB_HOST' => ['db', 'host'],
            'DB_PORT' => ['db', 'port'],
            'DB_NAME' => ['db', 'name'],
            'DB_USER' => ['db', 'user'],
            'DB_PASS' => ['db', 'pass'],
        ];
        foreach ($env as $var => $path) {
            $value = getenv($var);
            if ($value !== false && $value !== '') {
                if (count($path) === 1) {
                    $data[$path[0]] = $value;
                } else {
                    $data[$path[0]][$path[1]] = $value;
                }
            }
        }

        return self::$data = $data;
    }

    /** Lecture par chemin pointe : Config::get('security.force_https') */
    public static function get(string $key, $default = null)
    {
        $value = self::load();
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function isProduction(): bool
    {
        return self::get('app_env') !== 'development';
    }

    public static function hasLocalFile(): bool
    {
        return is_file(APP_ROOT . '/config/config.local.php');
    }
}
