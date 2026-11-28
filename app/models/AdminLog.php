<?php
require_once __DIR__ . '/../../config/database.php';

/**
 * Journal des actions effectuees dans l'administration.
 */
class AdminLog {
    private $db;

    public function __construct() {
        try {
            $this->db = Database::getInstance()->getConnection();
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS admin_log (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    created_at DATETIME NOT NULL,
                    username VARCHAR(100) DEFAULT NULL,
                    action VARCHAR(40) NOT NULL,
                    target VARCHAR(255) DEFAULT NULL,
                    details VARCHAR(500) DEFAULT NULL,
                    INDEX idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
            $this->db = null;
        }
    }

    public static function record($action, $target = null, $details = null) {
        try {
            (new self())->add($action, $target, $details);
        } catch (Throwable $e) {
        }
    }

    public function add($action, $target = null, $details = null) {
        if (!$this->db) return;
        $stmt = $this->db->prepare("INSERT INTO admin_log (created_at, username, action, target, details) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            date('Y-m-d H:i:s'),
            $_SESSION['admin_username'] ?? null,
            mb_substr((string) $action, 0, 40),
            $target !== null ? mb_substr((string) $target, 0, 255) : null,
            $details !== null ? mb_substr((string) $details, 0, 500) : null,
        ]);
    }

    public function latest($limit = 100, $offset = 0, $filter = '') {
        if (!$this->db) return [];
        $limit = (int) $limit; $offset = (int) $offset;
        if ($filter !== '') {
            $stmt = $this->db->prepare("SELECT * FROM admin_log WHERE action = ? ORDER BY id DESC LIMIT $limit OFFSET $offset");
            $stmt->execute([$filter]);
        } else {
            $stmt = $this->db->query("SELECT * FROM admin_log ORDER BY id DESC LIMIT $limit OFFSET $offset");
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count($filter = '') {
        if (!$this->db) return 0;
        if ($filter !== '') {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM admin_log WHERE action = ?");
            $stmt->execute([$filter]);
            return (int) $stmt->fetchColumn();
        }
        return (int) $this->db->query("SELECT COUNT(*) FROM admin_log")->fetchColumn();
    }

    public function actions() {
        if (!$this->db) return [];
        return $this->db->query("SELECT DISTINCT action FROM admin_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
    }
}
