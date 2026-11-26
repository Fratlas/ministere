<?php
/**
 * Petit cache applicatif : APCu si disponible, sinon fichiers dans storage/cache.
 * Utilise pour eviter de rejouer les memes requetes SQL a chaque visite.
 */
final class Cache
{
    private static function apcu(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = function_exists('apcu_enabled') && apcu_enabled();
        }
        return $ok;
    }

    private static function dir(): string
    {
        return APP_ROOT . '/storage/cache/data';
    }

    private static function path(string $key): string
    {
        return self::dir() . '/' . hash('sha256', $key) . '.json';
    }

    private static function prefix(): string
    {
        return 'minfin:' . self::generation() . ':';
    }

    /** Numero de generation : l'incrementer invalide tout le cache d'un coup. */
    private static function generation(): int
    {
        if (self::apcu()) {
            $gen = apcu_fetch('minfin:gen', $ok);
            return $ok ? (int) $gen : 0;
        }
        $file = self::dir() . '/.generation';
        return is_file($file) ? (int) @file_get_contents($file) : 0;
    }

    public static function get(string $key, &$hit = false)
    {
        $hit = false;
        if ((int) Config::get('cache_ttl', 300) <= 0) {
            return null;
        }
        $key = self::prefix() . $key;

        if (self::apcu()) {
            $value = apcu_fetch($key, $hit);
            return $hit ? $value : null;
        }

        $file = self::path($key);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        $payload = $raw === false ? null : json_decode($raw, true);
        if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
            @unlink($file);
            return null;
        }
        $hit = true;
        return $payload['v'];
    }

    public static function set(string $key, $value, ?int $ttl = null): void
    {
        $ttl = $ttl ?? (int) Config::get('cache_ttl', 300);
        if ($ttl <= 0) {
            return;
        }
        $key = self::prefix() . $key;

        if (self::apcu()) {
            apcu_store($key, $value, $ttl);
            return;
        }

        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0750, true);
        }
        $file = self::path($key);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode(['exp' => time() + $ttl, 'v' => $value], JSON_UNESCAPED_UNICODE);
        if ($json !== false && @file_put_contents($tmp, $json, LOCK_EX) !== false) {
            @rename($tmp, $file);
        }
    }

    /** Lit le cache ou calcule la valeur (le resultat n'est pas mis en cache si $callback renvoie null). */
    public static function remember(string $key, callable $callback, ?int $ttl = null)
    {
        $value = self::get($key, $hit);
        if ($hit) {
            return $value;
        }
        $value = $callback();
        if ($value !== null) {
            self::set($key, $value, $ttl);
        }
        return $value;
    }

    /** Invalide tout le cache (appele apres chaque modification dans l'admin). */
    public static function flush(): void
    {
        if (self::apcu()) {
            if (!apcu_add('minfin:gen', 1)) {
                apcu_inc('minfin:gen');
            }
            return;
        }

        $dir = self::dir();
        if (!is_dir($dir)) {
            return;
        }
        @file_put_contents($dir . '/.generation', (string) (self::generation() + 1), LOCK_EX);
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            @unlink($file);
        }
    }
}
