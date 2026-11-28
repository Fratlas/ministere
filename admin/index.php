<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/models/AdminLog.php';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    setcookie('mf_admin', '', ['expires' => time() - 3600, 'path' => '/']);
    header('Location: /admin/index.php');
    exit;
}

if (isset($_SESSION['admin_id'])) {
    header('Location: /admin/dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    try {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        $stmt = $conn->prepare('SELECT id, password FROM admin_users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $user['id'];
            $_SESSION['admin_username'] = $username;
            // Les visites de l'administrateur ne sont pas comptees dans les statistiques
            AdminLog::record('connexion', $username);
            setcookie('mf_admin', '1', ['expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
            header('Location: /admin/dashboard.php');
            exit;
        }

        AdminLog::record('echec_connexion', mb_substr($username, 0, 100));
        $error = 'Identifiants invalides';
    } catch (Throwable $e) {
        $error = 'Erreur MySQL: ' . $e->getMessage();
    }
}

require_once __DIR__ . '/views/login.php';
