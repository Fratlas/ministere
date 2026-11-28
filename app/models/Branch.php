<?php
require_once __DIR__ . '/../../config/database.php';

/**
 * Branches (regies / directions) dont les realisations sont gerees depuis l'admin.
 * Les branches integrees (DGI, DGDA, DGRAD, Autres) ont leurs pages historiques ;
 * les branches ajoutees depuis l'admin obtiennent automatiquement :
 *   - une section dans admin/content.php   (content.php?section=branche_<slug>)
 *   - une page publique                    (/realisations/<slug>)
 *   - une entree dans le menu et le footer
 *   - des pages detail                     (/detail.php?type=rb_<slug>&id=...)
 */
class Branch {
    const TYPE_PREFIX = 'rb_';
    const SLUG_MAX = 20;
    const RESERVED = ['dgi', 'dgda', 'dgrad', 'autres', 'autre', 'index', 'filter'];

    const BUILTIN = [
        ['code' => 'DGI', 'name' => 'Direction Générale des Impôts', 'url' => '/realisations#dgi', 'section' => 'realisations'],
        ['code' => 'DGDA', 'name' => 'Direction Générale des Douanes et Accises', 'url' => '/realisations-dgda', 'section' => 'realisations_dgda'],
        ['code' => 'DGRAD', 'name' => 'Direction Générale des Recettes Administratives, Domaniales et de Participations', 'url' => '/realisations-dgrad', 'section' => 'realisations_dgrad'],
        ['code' => 'Autres', 'name' => 'Autres réalisations', 'url' => '/realisations#autres', 'section' => 'realisations_autres'],
    ];

    private $db;
    private static $cache = null;

    public function __construct() {
        try {
            $this->db = Database::getInstance()->getConnection();
            $this->ensureTable();
        } catch (Throwable $e) {
            $this->db = null;
        }
    }

    private function ensureTable() {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS branches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(40) NOT NULL UNIQUE,
                code VARCHAR(40) NOT NULL,
                name VARCHAR(255) NOT NULL,
                description TEXT DEFAULT NULL,
                color VARCHAR(20) NOT NULL DEFAULT '#0d8ddd',
                display_order INT NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    public function isAvailable() {
        return $this->db !== null;
    }

    public function all($activeOnly = true) {
        if (!$this->db) return [];
        if ($activeOnly && self::$cache !== null) return self::$cache;
        try {
            $sql = "SELECT * FROM branches" . ($activeOnly ? " WHERE is_active = 1" : "") . " ORDER BY display_order ASC, code ASC";
            $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $rows = [];
        }
        if ($activeOnly) self::$cache = $rows;
        return $rows;
    }

    public function findBySlug($slug, $activeOnly = true) {
        if (!$this->db) return null;
        $stmt = $this->db->prepare("SELECT * FROM branches WHERE slug = ?" . ($activeOnly ? " AND is_active = 1" : ""));
        $stmt->execute([(string) $slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findById($id) {
        if (!$this->db) return null;
        $stmt = $this->db->prepare("SELECT * FROM branches WHERE id = ?");
        $stmt->execute([(int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByContentType($type, $activeOnly = true) {
        $slug = self::slugFromType($type);
        return $slug === null ? null : $this->findBySlug($slug, $activeOnly);
    }

    public static function contentType($slug) {
        return self::TYPE_PREFIX . $slug;
    }

    public static function slugFromType($type) {
        $type = (string) $type;
        return str_starts_with($type, self::TYPE_PREFIX) ? substr($type, strlen(self::TYPE_PREFIX)) : null;
    }

    public static function isBranchType($type) {
        return self::slugFromType($type) !== null;
    }

    public static function publicUrl($branch) {
        return '/realisations/' . rawurlencode($branch['slug']);
    }

    public static function slugify($value) {
        $value = trim((string) $value);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if ($converted !== false) $value = $converted;
        }
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value);
        $value = trim($value, '-');
        return substr($value, 0, self::SLUG_MAX);
    }

    public static function normalizeColor($color) {
        $color = trim((string) $color);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '#0d8ddd';
    }

    /**
     * @return array [bool ok, string message, int|null id]
     */
    public function save(array $data, $id = null) {
        if (!$this->db) return [false, 'Base de donnees indisponible.', null];

        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        if ($code === '' || $name === '') {
            return [false, 'Le sigle et le nom complet sont obligatoires.', null];
        }

        $payload = [
            'code' => mb_substr($code, 0, 40),
            'name' => mb_substr($name, 0, 255),
            'description' => trim((string) ($data['description'] ?? '')),
            'color' => self::normalizeColor($data['color'] ?? ''),
            'display_order' => (int) ($data['display_order'] ?? 0),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];

        if ($id) {
            $stmt = $this->db->prepare("UPDATE branches SET code = ?, name = ?, description = ?, color = ?, display_order = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$payload['code'], $payload['name'], $payload['description'], $payload['color'], $payload['display_order'], $payload['is_active'], (int) $id]);
            self::$cache = null;
            return [true, 'Branche mise a jour.', (int) $id];
        }

        $slug = self::slugify(($data['slug'] ?? '') !== '' ? $data['slug'] : $code);
        if ($slug === '') {
            return [false, 'Le sigle doit contenir des lettres ou des chiffres.', null];
        }
        if (in_array($slug, self::RESERVED, true)) {
            return [false, 'Le code "' . $slug . '" est deja utilise par une branche integree.', null];
        }
        if ($this->findBySlug($slug, false)) {
            return [false, 'Une branche avec le code "' . $slug . '" existe deja.', null];
        }

        $stmt = $this->db->prepare("INSERT INTO branches (slug, code, name, description, color, display_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$slug, $payload['code'], $payload['name'], $payload['description'], $payload['color'], $payload['display_order'], $payload['is_active']]);
        self::$cache = null;
        return [true, 'Branche creee.', (int) $this->db->lastInsertId()];
    }

    public function countItems($slug) {
        if (!$this->db) return 0;
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM content_items WHERE content_type = ?");
        $stmt->execute([self::contentType($slug)]);
        return (int) $stmt->fetchColumn();
    }

    public function countBuiltinItems($section) {
        $map = ['realisations' => 'realisation', 'realisations_dgda' => 'realisation_dgda', 'realisations_dgrad' => 'realisation_dgrad', 'realisations_autres' => 'realisation_autre'];
        if (!$this->db || !isset($map[$section])) return 0;
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM content_items WHERE content_type = ?");
        $stmt->execute([$map[$section]]);
        return (int) $stmt->fetchColumn();
    }

    public function delete($id) {
        if (!$this->db) return false;
        $branch = $this->findById($id);
        if (!$branch) return false;
        $this->db->prepare("DELETE FROM content_items WHERE content_type = ?")->execute([self::contentType($branch['slug'])]);
        $this->db->prepare("DELETE FROM branches WHERE id = ?")->execute([(int) $id]);
        self::$cache = null;
        return true;
    }
}
