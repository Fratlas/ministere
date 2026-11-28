<?php
require_once __DIR__ . '/../../config/database.php';

/**
 * Mesure d'audience interne, sans service externe.
 * - Visiteur : identifiant aleatoire dans un cookie (mf_vid, 1 an). Aucune IP stockee.
 * - Session  : cookie mf_sid, renouvele a chaque page, expire apres 30 min d'inactivite.
 * - Exclus   : robots, administrateurs connectes (cookie mf_admin), requetes non-GET.
 */
class Analytics {
    const SESSION_TTL = 1800;      // 30 minutes
    const RETENTION_DAYS = 400;    // ~13 mois
    const ONLINE_WINDOW = 300;     // 5 minutes

    private $db;

    public function __construct() {
        try {
            $this->db = Database::getInstance()->getConnection();
            $this->ensureTables();
        } catch (Throwable $e) {
            $this->db = null;
        }
    }

    public function isAvailable() {
        return $this->db !== null;
    }

    private function ensureTables() {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS site_visits (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                visited_at DATETIME NOT NULL,
                visitor_id CHAR(16) NOT NULL,
                session_id CHAR(16) NOT NULL,
                path VARCHAR(255) NOT NULL,
                page_title VARCHAR(255) DEFAULT NULL,
                referrer_host VARCHAR(120) DEFAULT NULL,
                device VARCHAR(10) NOT NULL DEFAULT 'desktop',
                browser VARCHAR(20) DEFAULT NULL,
                os VARCHAR(20) DEFAULT NULL,
                is_entry TINYINT(1) NOT NULL DEFAULT 0,
                INDEX idx_visited (visited_at),
                INDEX idx_session (session_id),
                INDEX idx_visitor (visitor_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS document_downloads (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                content_id INT NOT NULL,
                downloaded_at DATETIME NOT NULL,
                session_id CHAR(16) DEFAULT NULL,
                INDEX idx_content (content_id),
                INDEX idx_downloaded (downloaded_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /* ------------------------------------------------------------------ */
    /* Collecte                                                             */
    /* ------------------------------------------------------------------ */

    public static function isBot($ua) {
        if ($ua === '') return true;
        return (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python|httpclient|headless|lighthouse|pingdom|uptime|scan/i', $ua);
    }

    private static function randomId() {
        return bin2hex(random_bytes(8));
    }

    private static function validId($value) {
        return is_string($value) && preg_match('/^[a-f0-9]{16}$/', $value);
    }

    private static function setCookieSafe($name, $value, $ttl) {
        if (headers_sent()) return;
        setcookie($name, $value, [
            'expires' => time() + $ttl,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function currentSessionId() {
        $sid = $_COOKIE['mf_sid'] ?? '';
        return self::validId($sid) ? $sid : null;
    }

    public static function parseDevice($ua) {
        if (preg_match('/iPad|Tablet|Nexus 7|Nexus 10|SM-T|Kindle|Silk/i', $ua)) return 'tablette';
        if (preg_match('/Mobile|Android|iPhone|iPod|Opera Mini|IEMobile/i', $ua)) return 'mobile';
        return 'ordinateur';
    }

    public static function parseBrowser($ua) {
        $map = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'];
        foreach ($map as $needle => $name) {
            if (stripos($ua, $needle) !== false) return $name;
        }
        return 'Autre';
    }

    public static function parseOs($ua) {
        $map = ['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Mac OS X' => 'macOS', 'Linux' => 'Linux'];
        foreach ($map as $needle => $name) {
            if (stripos($ua, $needle) !== false) return $name;
        }
        return 'Autre';
    }

    public static function referrerHost() {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref === '') return null;
        $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
        $own = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $own = preg_replace('/:\d+$/', '', $own);
        if ($host === '' || $host === $own) return null;
        return substr(preg_replace('/^www\./', '', $host), 0, 120);
    }

    /**
     * A appeler avant tout affichage HTML d'une page publique.
     */
    public function trackPageView($title = null) {
        if (!$this->db) return;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
        if (!empty($_COOKIE['mf_admin'])) return;
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (self::isBot($ua)) return;

        try {
            $vid = $_COOKIE['mf_vid'] ?? '';
            if (!self::validId($vid)) {
                $vid = self::randomId();
            }
            self::setCookieSafe('mf_vid', $vid, 365 * 86400);

            $sid = self::currentSessionId();
            $isEntry = 0;
            if (!$sid) {
                $sid = self::randomId();
                $isEntry = 1;
            }
            self::setCookieSafe('mf_sid', $sid, self::SESSION_TTL);

            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $query = [];
            parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $query);
            if (str_ends_with($path, 'detail.php') && !empty($query['type'])) {
                $path .= '?type=' . preg_replace('/[^a-z0-9_]/', '', (string) $query['type']) . (isset($query['id']) ? '&id=' . (int) $query['id'] : '');
            }

            $stmt = $this->db->prepare("
                INSERT INTO site_visits (visited_at, visitor_id, session_id, path, page_title, referrer_host, device, browser, os, is_entry)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                date('Y-m-d H:i:s'), $vid, $sid, substr($path, 0, 255),
                $title !== null ? mb_substr(trim(strip_tags((string) $title)), 0, 255) : null,
                $isEntry ? self::referrerHost() : null,
                self::parseDevice($ua), self::parseBrowser($ua), self::parseOs($ua), $isEntry,
            ]);

            if (random_int(1, 200) === 1) {
                $this->purgeOld();
            }
        } catch (Throwable $e) {
            // la mesure d'audience ne doit jamais casser une page
        }
    }

    public function trackDownload($contentId) {
        if (!$this->db) return;
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (self::isBot($ua) || !empty($_COOKIE['mf_admin'])) return;
        try {
            $stmt = $this->db->prepare("INSERT INTO document_downloads (content_id, downloaded_at, session_id) VALUES (?, ?, ?)");
            $stmt->execute([(int) $contentId, date('Y-m-d H:i:s'), self::currentSessionId()]);
        } catch (Throwable $e) {
        }
    }

    public function purgeOld() {
        $limit = date('Y-m-d H:i:s', time() - self::RETENTION_DAYS * 86400);
        $this->db->prepare("DELETE FROM site_visits WHERE visited_at < ?")->execute([$limit]);
        $this->db->prepare("DELETE FROM document_downloads WHERE downloaded_at < ?")->execute([$limit]);
    }

    /* ------------------------------------------------------------------ */
    /* Lecture (admin)                                                     */
    /* ------------------------------------------------------------------ */

    private function scalar($sql, array $params = []) {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    private function rows($sql, array $params = []) {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Debut de periode : 'today' ou nombre de jours */
    public static function periodStart($period) {
        if ($period === 'today') return date('Y-m-d 00:00:00');
        $days = max(1, (int) $period);
        return date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
    }

    public function summary($since) {
        if (!$this->db) return [];
        $p = [$since];
        $pageviews = (int) $this->scalar("SELECT COUNT(*) FROM site_visits WHERE visited_at >= ?", $p);
        $sessions = (int) $this->scalar("SELECT COUNT(DISTINCT session_id) FROM site_visits WHERE visited_at >= ?", $p);
        $visitors = (int) $this->scalar("SELECT COUNT(DISTINCT visitor_id) FROM site_visits WHERE visited_at >= ?", $p);
        $sessionStats = $this->rows("
            SELECT COUNT(*) AS n, SUM(pages = 1) AS bounces, AVG(duration) AS avg_duration
            FROM (
                SELECT session_id, COUNT(*) AS pages, TIMESTAMPDIFF(SECOND, MIN(visited_at), MAX(visited_at)) AS duration
                FROM site_visits WHERE visited_at >= ? GROUP BY session_id
            ) s
        ", $p)[0] ?? [];
        $newVisitors = (int) $this->scalar("
            SELECT COUNT(*) FROM (
                SELECT visitor_id, MIN(visited_at) AS first_seen FROM site_visits GROUP BY visitor_id
            ) v WHERE first_seen >= ?
        ", $p);
        $downloads = (int) $this->scalar("SELECT COUNT(*) FROM document_downloads WHERE downloaded_at >= ?", $p);

        return [
            'pageviews' => $pageviews,
            'sessions' => $sessions,
            'visitors' => $visitors,
            'new_visitors' => $newVisitors,
            'pages_per_session' => $sessions ? round($pageviews / $sessions, 1) : 0,
            'bounce_rate' => !empty($sessionStats['n']) ? round(100 * $sessionStats['bounces'] / $sessionStats['n']) : 0,
            'avg_duration' => (int) round((float) ($sessionStats['avg_duration'] ?? 0)),
            'downloads' => $downloads,
        ];
    }

    public function onlineNow() {
        if (!$this->db) return 0;
        return (int) $this->scalar("SELECT COUNT(DISTINCT session_id) FROM site_visits WHERE visited_at >= ?", [date('Y-m-d H:i:s', time() - self::ONLINE_WINDOW)]);
    }

    public function daily($since) {
        if (!$this->db) return [];
        $rows = $this->rows("
            SELECT DATE(visited_at) AS d, COUNT(*) AS pageviews, COUNT(DISTINCT session_id) AS sessions, COUNT(DISTINCT visitor_id) AS visitors
            FROM site_visits WHERE visited_at >= ? GROUP BY DATE(visited_at) ORDER BY d
        ", [$since]);
        $byDay = [];
        foreach ($rows as $r) $byDay[$r['d']] = $r;
        $out = [];
        for ($t = strtotime(substr($since, 0, 10)); $t <= strtotime(date('Y-m-d')); $t += 86400) {
            $d = date('Y-m-d', $t);
            $out[] = ['d' => $d, 'pageviews' => (int) ($byDay[$d]['pageviews'] ?? 0), 'sessions' => (int) ($byDay[$d]['sessions'] ?? 0), 'visitors' => (int) ($byDay[$d]['visitors'] ?? 0)];
        }
        return $out;
    }

    public function hourly($since) {
        if (!$this->db) return array_fill(0, 24, 0);
        $out = array_fill(0, 24, 0);
        foreach ($this->rows("SELECT HOUR(visited_at) AS h, COUNT(*) AS n FROM site_visits WHERE visited_at >= ? GROUP BY HOUR(visited_at)", [$since]) as $r) {
            $out[(int) $r['h']] = (int) $r['n'];
        }
        return $out;
    }

    public function topPages($since, $limit = 10) {
        if (!$this->db) return [];
        $limit = (int) $limit;
        return $this->rows("
            SELECT path, MAX(page_title) AS title, COUNT(*) AS views, COUNT(DISTINCT session_id) AS sessions
            FROM site_visits WHERE visited_at >= ? GROUP BY path ORDER BY views DESC LIMIT $limit
        ", [$since]);
    }

    public function sources($since) {
        if (!$this->db) return [];
        $rows = $this->rows("SELECT referrer_host AS host, COUNT(*) AS sessions FROM site_visits WHERE is_entry = 1 AND visited_at >= ? GROUP BY referrer_host ORDER BY sessions DESC", [$since]);
        $out = [];
        foreach ($rows as $r) {
            $host = (string) $r['host'];
            if ($host === '') $label = 'Accès direct';
            elseif (preg_match('/google|bing|yahoo|duckduckgo|qwant|ecosia|yandex/', $host)) $label = 'Moteurs de recherche';
            elseif (preg_match('/facebook|fb\.|instagram|twitter|t\.co|x\.com|linkedin|lnkd|whatsapp|youtube|tiktok|telegram/', $host)) $label = 'Réseaux sociaux';
            else $label = 'Autres sites';
            $out[$label]['sessions'] = ($out[$label]['sessions'] ?? 0) + (int) $r['sessions'];
            if ($host !== '') $out[$label]['hosts'][$host] = ($out[$label]['hosts'][$host] ?? 0) + (int) $r['sessions'];
        }
        uasort($out, fn($a, $b) => $b['sessions'] <=> $a['sessions']);
        return $out;
    }

    public function breakdown($column, $since) {
        if (!$this->db || !in_array($column, ['device', 'browser', 'os'], true)) return [];
        return $this->rows("SELECT $column AS label, COUNT(DISTINCT session_id) AS sessions FROM site_visits WHERE visited_at >= ? GROUP BY $column ORDER BY sessions DESC", [$since]);
    }

    public function topDownloads($since, $limit = 10) {
        if (!$this->db) return [];
        $limit = (int) $limit;
        return $this->rows("
            SELECT d.content_id, c.title, COUNT(*) AS downloads
            FROM document_downloads d LEFT JOIN content_items c ON c.id = d.content_id
            WHERE d.downloaded_at >= ? GROUP BY d.content_id, c.title ORDER BY downloads DESC LIMIT $limit
        ", [$since]);
    }

    public function downloadCounts() {
        if (!$this->db) return [];
        $out = [];
        foreach ($this->rows("SELECT content_id, COUNT(*) AS n FROM document_downloads GROUP BY content_id") as $r) {
            $out[(int) $r['content_id']] = (int) $r['n'];
        }
        return $out;
    }

    public function recentSessions($since, $limit = 50, $offset = 0) {
        if (!$this->db) return [];
        $limit = (int) $limit; $offset = (int) $offset;
        return $this->rows("
            SELECT session_id, visitor_id, MIN(visited_at) AS started_at, MAX(visited_at) AS last_at,
                   COUNT(*) AS pages,
                   TIMESTAMPDIFF(SECOND, MIN(visited_at), MAX(visited_at)) AS duration,
                   SUBSTRING_INDEX(GROUP_CONCAT(path ORDER BY id ASC SEPARATOR '\n'), '\n', 1) AS entry_path,
                   MAX(referrer_host) AS referrer_host, MAX(device) AS device, MAX(browser) AS browser, MAX(os) AS os
            FROM site_visits WHERE visited_at >= ?
            GROUP BY session_id, visitor_id ORDER BY last_at DESC LIMIT $limit OFFSET $offset
        ", [$since]);
    }

    public function countSessions($since) {
        if (!$this->db) return 0;
        return (int) $this->scalar("SELECT COUNT(DISTINCT session_id) FROM site_visits WHERE visited_at >= ?", [$since]);
    }

    public function sessionDetail($sessionId) {
        if (!$this->db || !self::validId($sessionId)) return [];
        return $this->rows("SELECT visited_at, path, page_title, referrer_host, device, browser, os, visitor_id FROM site_visits WHERE session_id = ? ORDER BY id ASC", [$sessionId]);
    }

    public function visitorSessionCount($visitorId) {
        if (!$this->db || !self::validId($visitorId)) return 0;
        return (int) $this->scalar("SELECT COUNT(DISTINCT session_id) FROM site_visits WHERE visitor_id = ?", [$visitorId]);
    }

    public function exportCsv($since) {
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Date', 'Session', 'Visiteur', 'Page', 'Titre', 'Provenance', 'Appareil', 'Navigateur', 'Systeme'], ';');
        $stmt = $this->db->prepare("SELECT visited_at, session_id, visitor_id, path, page_title, referrer_host, device, browser, os FROM site_visits WHERE visited_at >= ? ORDER BY visited_at DESC");
        $stmt->execute([$since]);
        while ($r = $stmt->fetch(PDO::FETCH_NUM)) {
            fputcsv($out, $r, ';');
        }
        fclose($out);
    }
}
