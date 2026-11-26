<?php
/**
 * Couche de protection centrale du site.
 *
 *  - En-tetes HTTP de securite (CSP, anti-clickjacking, HSTS, nosniff...)
 *  - Pare-feu applicatif (WAF) : methodes, traversal, scanners, injections evidentes
 *  - Limitation de debit par IP (anti-flood / anti-brute-force)
 *  - Sessions admin durcies (cookies HttpOnly/Secure/SameSite, expiration, empreinte)
 *  - Jetons CSRF + verification d'origine
 *  - Validation des entrees (URL, entiers, textes)
 *  - Journal de securite (storage/logs/security.log)
 */
final class Security
{
    private static bool $booted = false;
    private static ?string $nonce = null;

    /* ------------------------------------------------------------------ */
    /*  Demarrage                                                          */
    /* ------------------------------------------------------------------ */

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        self::configureErrors();

        if (PHP_SAPI === 'cli') {
            return;
        }

        self::forceHttps();
        self::sendHeaders();
        self::firewall();
        self::globalRateLimit();
    }

    private static function configureErrors(): void
    {
        $logDir = APP_ROOT . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        error_reporting(E_ALL);
        ini_set('log_errors', '1');
        ini_set('error_log', $logDir . '/php-error.log');
        ini_set('expose_php', '0');

        if (Config::isProduction()) {
            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');

            set_exception_handler(static function (Throwable $e): void {
                error_log('[' . date('c') . '] Uncaught ' . get_class($e) . ': ' . $e->getMessage()
                    . ' in ' . $e->getFile() . ':' . $e->getLine());
                self::abort(500, 'Une erreur interne est survenue. Merci de reessayer plus tard.');
            });
        }
    }

    /* ------------------------------------------------------------------ */
    /*  HTTPS + en-tetes                                                   */
    /* ------------------------------------------------------------------ */

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        if (Config::get('security.trust_proxy')) {
            return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        }
        return false;
    }

    private static function isLocalHost(): bool
    {
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) || str_ends_with($host, '.test');
    }

    private static function forceHttps(): void
    {
        if (!Config::isProduction() || !Config::get('security.force_https') || self::isHttps() || self::isLocalHost()) {
            return;
        }
        // Derriere un proxy/CDN (Cloudflare, LiteSpeed...) : ne pas creer de boucle de redirection.
        if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
            || str_contains((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), 'https')) {
            return;
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || !preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
            return;
        }
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }

    /** Nonce CSP disponible pour de futurs scripts inline. */
    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    private static function sendHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('X-Permitted-Cross-Domain-Policies: none');

        if (self::isHttps() && Config::isProduction()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }

        $mode = Config::get('security.csp_mode', 'enforce');
        if ($mode !== 'off') {
            $directives = [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com https://cdnjs.cloudflare.com",
                "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com https://cdnjs.cloudflare.com https://fonts.googleapis.com",
                "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com",
                "img-src 'self' data: blob: https:",
                "media-src 'self' https:",
                "frame-src 'self' https://www.google.com https://maps.google.com https://www.youtube.com https://www.youtube-nocookie.com",
                "connect-src 'self' https://cdn.jsdelivr.net https://unpkg.com",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ];
            if (self::isHttps()) {
                $directives[] = 'upgrade-insecure-requests';
            }
            $csp = implode('; ', $directives);
            header(($mode === 'report-only' ? 'Content-Security-Policy-Report-Only: ' : 'Content-Security-Policy: ') . $csp);
        }
    }

    /** En-tetes "ne pas mettre en cache" pour les pages privees (admin). */
    public static function noCache(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Pare-feu applicatif                                                */
    /* ------------------------------------------------------------------ */

    private const BLOCKED_PATHS = '~(?:\.\./|\.\.\\\\|%2e%2e|/\.(?:git|env|svn|hg|ht|idea|vscode|DS_Store)'
        . '|/(?:wp-admin|wp-login|wp-content|wp-includes|xmlrpc\.php|phpmyadmin|pma|adminer|vendor|node_modules|storage|config|cgi-bin)(?:/|$)'
        . '|\.(?:sql|bak|old|orig|swp|log|ini|sh|env|lock|dist|yml|yaml|zip|tar|gz|7z|rar)$)~i';

    private const BAD_AGENTS = '~(sqlmap|nikto|nmap|masscan|acunetix|wpscan|dirbuster|gobuster|feroxbuster|nuclei|zgrab|havij|netsparker|w3af|jorgee|fimap|commix|xsstrike)~i';

    private const ATTACK_PATTERNS = '~(?:union[\s/*+]+(?:all[\s/*+]+)?select|information_schema|sleep\s*\(\s*\d|benchmark\s*\(|load_file\s*\(|into\s+(?:out|dump)file'
        . '|<\s*script|javascript\s*:|vbscript\s*:|on(?:error|load|mouseover|focus)\s*='
        . '|/etc/passwd|php://|phar://|data://|expect://|file://|\$\{jndi:|<\?php|base64_decode\s*\()~i';

    private static function firewall(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD', 'POST', 'OPTIONS'], true)) {
            self::block(405, 'method:' . $method);
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if (strlen($uri) > 2048) {
            self::block(414, 'uri-too-long');
        }
        if (str_contains($uri, "\0") || stripos($uri, '%00') !== false) {
            self::block(400, 'null-byte');
        }

        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        if (preg_match(self::BLOCKED_PATHS, $path) || preg_match(self::BLOCKED_PATHS, $uri)) {
            self::block(404, 'blocked-path');
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua !== '' && preg_match(self::BAD_AGENTS, $ua)) {
            self::block(403, 'bad-agent');
        }

        // Parametres GET + cookies : on refuse les charges d'attaque evidentes.
        $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $decoded = rawurldecode(rawurldecode(str_replace('+', ' ', $query)));
        if ($decoded !== '' && preg_match(self::ATTACK_PATTERNS, $decoded)) {
            self::block(403, 'attack-pattern:query');
        }
        foreach ($_COOKIE as $value) {
            if (is_string($value) && preg_match(self::ATTACK_PATTERNS, $value)) {
                self::block(403, 'attack-pattern:cookie');
            }
        }

        // Les tableaux inattendus dans GET servent souvent a faire planter le code.
        foreach ($_GET as $value) {
            if (is_array($value)) {
                self::block(400, 'array-param');
            }
        }
    }

    private static function block(int $code, string $reason): void
    {
        self::log('blocked', ['reason' => $reason, 'code' => $code]);
        self::abort($code);
    }

    public static function abort(int $code, ?string $message = null): void
    {
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: text/html; charset=UTF-8');
            self::noCache();
        }
        $titles = [400 => 'Requete invalide', 403 => 'Acces refuse', 404 => 'Page introuvable', 405 => 'Methode non autorisee',
            414 => 'Adresse trop longue', 419 => 'Session expiree', 429 => 'Trop de requetes', 500 => 'Erreur interne'];
        $title = $titles[$code] ?? 'Erreur';
        $message = $message ?? $title;
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $code . ' - ' . self::e($title) . '</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f4f7fb;color:#082d5a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}'
            . 'main{text-align:center;padding:2rem}h1{font-size:4rem;margin:0}a{color:#0d8bdc}</style></head><body><main>'
            . '<h1>' . $code . '</h1><p>' . self::e($message) . '</p><p><a href="/">Retour a l\'accueil</a></p></main></body></html>';
        exit;
    }

    /* ------------------------------------------------------------------ */
    /*  Limitation de debit                                                */
    /* ------------------------------------------------------------------ */

    public static function clientIp(): string
    {
        if (Config::get('security.trust_proxy')) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
                if (!empty($_SERVER[$h])) {
                    $ip = trim(explode(',', (string) $_SERVER[$h])[0]);
                    if (filter_var($ip, FILTER_VALIDATE_IP)) {
                        return $ip;
                    }
                }
            }
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /**
     * Compteur a fenetre fixe. Retourne le nombre de hits dans la fenetre courante (apres increment).
     */
    public static function hit(string $bucket, int $window, int $increment = 1): int
    {
        $key = 'minfin:rl:' . $bucket;

        if (function_exists('apcu_enabled') && apcu_enabled()) {
            apcu_add($key, 0, $window);
            $n = apcu_inc($key, $increment);
            return $n === false ? 0 : (int) $n;
        }

        $dir = APP_ROOT . '/storage/ratelimit';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $file = $dir . '/' . hash('sha256', $key);
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return 0;
        }
        flock($fp, LOCK_EX);
        $data = json_decode((string) stream_get_contents($fp), true);
        $now = time();
        if (!is_array($data) || ($data['reset'] ?? 0) <= $now) {
            $data = ['n' => 0, 'reset' => $now + $window];
        }
        $data['n'] += $increment;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);

        // Nettoyage occasionnel des vieux compteurs.
        if (random_int(1, 200) === 1) {
            foreach (glob($dir . '/*') ?: [] as $old) {
                if (@filemtime($old) < $now - 86400) {
                    @unlink($old);
                }
            }
        }
        return (int) $data['n'];
    }

    public static function peek(string $bucket, int $window): int
    {
        return self::hit($bucket, $window, 0);
    }

    public static function resetHits(string $bucket): void
    {
        $key = 'minfin:rl:' . $bucket;
        if (function_exists('apcu_enabled') && apcu_enabled()) {
            apcu_delete($key);
            return;
        }
        @unlink(APP_ROOT . '/storage/ratelimit/' . hash('sha256', $key));
    }

    private static function globalRateLimit(): void
    {
        $limit = (int) Config::get('security.rate_limit_per_minute', 300);
        if ($limit <= 0) {
            return;
        }
        $ip = self::clientIp();
        if (self::hit('global:' . $ip, 60) > $limit) {
            if (!headers_sent()) {
                header('Retry-After: 60');
            }
            self::block(429, 'rate-limit');
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Sessions                                                           */
    /* ------------------------------------------------------------------ */

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) Config::get('security.session_absolute_timeout', 28800));

        session_name(self::isHttps() ? '__Host-MINFINSESS' : 'MINFINSESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        if (empty($_SESSION['_created'])) {
            $_SESSION['_created'] = time();
        }
    }

    private static function fingerprint(): string
    {
        return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    /** Ouvre la session admin apres une connexion reussie. */
    public static function loginAdmin(int $id, string $username): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION = [
            '_created' => time(),
            'admin_id' => $id,
            'admin_username' => $username,
            'admin_login_at' => time(),
            'admin_last_seen' => time(),
            'admin_fp' => self::fingerprint(),
            '_csrf' => bin2hex(random_bytes(32)),
        ];
    }

    public static function logoutAdmin(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000, 'path' => $p['path'], 'domain' => $p['domain'],
                'secure' => $p['secure'], 'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }

    /** Verifie que l'admin est connecte, sinon redirige vers la page de connexion. */
    public static function requireAdmin(): void
    {
        self::adminGate();
        self::startSession();
        self::noCache();

        $now = time();
        $valid = !empty($_SESSION['admin_id'])
            && hash_equals((string) ($_SESSION['admin_fp'] ?? ''), self::fingerprint())
            && ($now - (int) ($_SESSION['admin_last_seen'] ?? 0)) <= (int) Config::get('security.session_idle_timeout', 1800)
            && ($now - (int) ($_SESSION['admin_login_at'] ?? 0)) <= (int) Config::get('security.session_absolute_timeout', 28800);

        if (!$valid) {
            $wasLogged = !empty($_SESSION['admin_id']);
            self::logoutAdmin();
            if ($wasLogged) {
                self::log('session-expired');
            }
            header('Location: /admin/index.php?expired=1');
            exit;
        }

        $_SESSION['admin_last_seen'] = $now;

        // Rotation periodique de l'identifiant de session.
        if ($now - (int) ($_SESSION['_rotated'] ?? $_SESSION['admin_login_at']) > 900) {
            session_regenerate_id(true);
            $_SESSION['_rotated'] = $now;
        }
    }

    /** Filtre optionnel par IP pour toute la zone /admin. */
    public static function adminGate(): void
    {
        $allow = (array) Config::get('security.admin_ip_allowlist', []);
        if ($allow && !in_array(self::clientIp(), $allow, true)) {
            self::block(404, 'admin-ip-denied');
        }
    }

    /* ------------------------------------------------------------------ */
    /*  CSRF                                                               */
    /* ------------------------------------------------------------------ */

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_token" value="' . self::e(self::csrfToken()) . '">';
    }

    /** A appeler sur toute requete qui modifie des donnees. */
    public static function verifyCsrf(): void
    {
        self::startSession();
        $sent = (string) ($_POST['_token'] ?? $_GET['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $expected = (string) ($_SESSION['_csrf'] ?? '');

        if ($expected === '' || $sent === '' || !hash_equals($expected, $sent) || !self::sameOrigin()) {
            self::log('csrf-failed');
            self::abort(419, 'Votre session a expire ou la requete est invalide. Rechargez la page et reessayez.');
        }
    }

    /** Defense en profondeur : l'Origin / Referer doit correspondre a notre domaine. */
    private static function sameOrigin(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $source = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
        if ($source === '' || $source === 'null') {
            return true; // certains navigateurs/proxys ne l'envoient pas : le jeton suffit.
        }
        $parts = parse_url($source);
        $srcHost = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        return $srcHost === $host || strtolower($parts['host'] ?? '') === preg_replace('/:\d+$/', '', $host);
    }

    /* ------------------------------------------------------------------ */
    /*  Anti brute-force connexion                                         */
    /* ------------------------------------------------------------------ */

    public static function loginBlockedFor(string $username): int
    {
        $window = (int) Config::get('security.login_lockout_seconds', 900);
        $max = (int) Config::get('security.login_max_attempts', 5);
        $ip = self::clientIp();
        $user = mb_strtolower($username);

        if (self::peek('login:ip-user:' . $ip . ':' . $user, $window) >= $max
            || self::peek('login:ip:' . $ip, $window) >= $max * 4
            || self::peek('login:user:' . $user, $window) >= $max * 6) {
            return $window;
        }
        return 0;
    }

    public static function registerLoginFailure(string $username): void
    {
        $window = (int) Config::get('security.login_lockout_seconds', 900);
        $ip = self::clientIp();
        $user = mb_strtolower($username);
        self::hit('login:ip-user:' . $ip . ':' . $user, $window);
        self::hit('login:ip:' . $ip, $window);
        self::hit('login:user:' . $user, $window);
        self::log('login-failed', ['user' => mb_substr($username, 0, 60)]);
        usleep(random_int(250000, 600000)); // ralentit les attaques automatisees
    }

    public static function clearLoginFailures(string $username): void
    {
        self::resetHits('login:ip-user:' . self::clientIp() . ':' . mb_strtolower($username));
    }

    /* ------------------------------------------------------------------ */
    /*  Validation / echappement                                           */
    /* ------------------------------------------------------------------ */

    public static function e($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Texte nettoye : sans caracteres de controle, longueur max. */
    public static function text($value, int $max = 255): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        return mb_substr(trim($value), 0, $max);
    }

    public static function int($value, int $min = 0, ?int $max = null): int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT);
        $n = $n === false ? $min : max($min, (int) $n);
        return $max !== null ? min($max, $n) : $n;
    }

    /**
     * URL sure pour href/src : http(s), chemin relatif, ancre ou mailto/tel.
     * Bloque javascript:, data:, vbscript: et autres schemas dangereux.
     */
    public static function safeUrl($value, int $max = 500): string
    {
        $url = self::text($value, $max);
        if ($url === '' || $url === '#') {
            return $url;
        }
        $check = strtolower(preg_replace('/[\s\x00-\x1F]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (preg_match('~^([a-z][a-z0-9+.\-]*):~', $check, $m)) {
            if (!in_array($m[1], ['http', 'https', 'mailto', 'tel'], true)) {
                return '';
            }
            return filter_var($url, FILTER_VALIDATE_URL) || in_array($m[1], ['mailto', 'tel'], true) ? $url : '';
        }
        if (str_starts_with($check, '//')) {
            return ''; // URL "protocol-relative" vers un domaine externe
        }
        return $url;
    }

    /* ------------------------------------------------------------------ */
    /*  Journal                                                            */
    /* ------------------------------------------------------------------ */

    public static function log(string $event, array $context = []): void
    {
        $line = json_encode([
            't' => date('c'),
            'event' => $event,
            'ip' => self::clientIp(),
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'uri' => mb_substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 300),
            'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200),
        ] + $context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $file = APP_ROOT . '/storage/logs/security.log';
        if (is_file($file) && filesize($file) > 5 * 1024 * 1024) {
            @rename($file, $file . '.1');
        }
        @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
