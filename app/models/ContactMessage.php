<?php
require_once __DIR__ . '/../../config/database.php';

/**
 * Messages envoyes depuis le formulaire de la page Contact.
 */
class ContactMessage {
    const SUBJECTS = ["Demande d'information générale", 'Suivi de dossier', 'Réclamation'];

    private $db;

    public function __construct() {
        try {
            $this->db = Database::getInstance()->getConnection();
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS contact_messages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    created_at DATETIME NOT NULL,
                    name VARCHAR(150) NOT NULL,
                    email VARCHAR(190) NOT NULL,
                    subject VARCHAR(150) NOT NULL,
                    message TEXT NOT NULL,
                    is_read TINYINT(1) NOT NULL DEFAULT 0,
                    is_archived TINYINT(1) NOT NULL DEFAULT 0,
                    note VARCHAR(500) DEFAULT NULL,
                    INDEX idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
            $this->db = null;
        }
    }

    public function isAvailable() {
        return $this->db !== null;
    }

    /** @return array [bool ok, string message] */
    public function submit(array $input) {
        if (!$this->db) return [false, "Le service est momentanément indisponible. Merci de réessayer plus tard."];

        // Champ piege anti-robots (invisible pour les visiteurs)
        if (trim((string) ($input['website'] ?? '')) !== '') return [true, 'Merci, votre message a bien été envoyé.'];

        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $subject = trim((string) ($input['subject'] ?? ''));
        $message = trim((string) ($input['message'] ?? ''));

        if (mb_strlen($name) < 2) return [false, 'Merci d\'indiquer votre nom complet.'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, 'Merci d\'indiquer une adresse email valide.'];
        if (mb_strlen($message) < 10) return [false, 'Votre message est trop court (10 caractères minimum).'];
        if (mb_strlen($message) > 5000) return [false, 'Votre message est trop long (5000 caractères maximum).'];
        if (!in_array($subject, self::SUBJECTS, true)) $subject = self::SUBJECTS[0];

        // Limite : 5 messages par heure et par adresse email
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM contact_messages WHERE email = ? AND created_at >= ?");
        $stmt->execute([$email, date('Y-m-d H:i:s', time() - 3600)]);
        if ((int) $stmt->fetchColumn() >= 5) return [false, 'Vous avez déjà envoyé plusieurs messages. Merci de patienter avant d\'en envoyer un autre.'];

        $stmt = $this->db->prepare("INSERT INTO contact_messages (created_at, name, email, subject, message) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([date('Y-m-d H:i:s'), mb_substr($name, 0, 150), mb_substr($email, 0, 190), $subject, $message]);
        return [true, 'Merci, votre message a bien été envoyé. Nos services vous répondront dans les plus brefs délais.'];
    }

    public function unreadCount() {
        if (!$this->db) return 0;
        return (int) $this->db->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0 AND is_archived = 0")->fetchColumn();
    }

    public function listing($box = 'inbox', $search = '') {
        if (!$this->db) return [];
        $where = $box === 'archive' ? 'is_archived = 1' : 'is_archived = 0';
        $params = [];
        if ($search !== '') {
            $where .= ' AND (name LIKE ? OR email LIKE ? OR message LIKE ? OR subject LIKE ?)';
            $like = '%' . $search . '%';
            $params = [$like, $like, $like, $like];
        }
        $stmt = $this->db->prepare("SELECT * FROM contact_messages WHERE $where ORDER BY created_at DESC LIMIT 500");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find($id) {
        if (!$this->db) return null;
        $stmt = $this->db->prepare("SELECT * FROM contact_messages WHERE id = ?");
        $stmt->execute([(int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function update($id, array $fields) {
        if (!$this->db) return;
        $allowed = ['is_read', 'is_archived', 'note'];
        $sets = []; $params = [];
        foreach ($fields as $k => $v) {
            if (in_array($k, $allowed, true)) { $sets[] = "$k = ?"; $params[] = $v; }
        }
        if (!$sets) return;
        $params[] = (int) $id;
        $this->db->prepare("UPDATE contact_messages SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
    }

    public function delete($id) {
        if (!$this->db) return;
        $this->db->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([(int) $id]);
    }

    public function countBy($since) {
        if (!$this->db) return 0;
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM contact_messages WHERE created_at >= ?");
        $stmt->execute([$since]);
        return (int) $stmt->fetchColumn();
    }
}
