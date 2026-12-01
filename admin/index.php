<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

// Ancien lien de deconnexion (index.php?logout)
if (isset($_GET['logout'])) {
    admin_logout();
    header('Location: /admin/index.php');
    exit;
}

if (admin_is_logged_in()) {
    header('Location: /admin/dashboard.php');
    exit;
}

$error = '';

// Limitation simple des tentatives (par session)
$attempts = $_SESSION['login_attempts'] ?? 0;
$lockUntil = $_SESSION['login_lock_until'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($lockUntil > time()) {
        $error = 'Trop de tentatives. Reessayez dans ' . ceil(($lockUntil - time()) / 60) . ' minute(s).';
    } else {
        try {
            $conn = Database::getInstance()->getConnection();
            $stmt = $conn->prepare('SELECT id, username, password FROM admin_users WHERE username = ?');
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                    $conn->prepare('UPDATE admin_users SET password = ? WHERE id = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }
                unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
                admin_login((int) $user['id'], $user['username']);
                header('Location: /admin/dashboard.php');
                exit;
            }

            $attempts++;
            $_SESSION['login_attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['login_lock_until'] = time() + 300;
                $_SESSION['login_attempts'] = 0;
                $error = 'Trop de tentatives. Reessayez dans 5 minutes.';
            } else {
                $error = 'Identifiants invalides';
            }
        } catch (Throwable $e) {
            error_log('Admin login: ' . $e->getMessage());
            $error = 'Erreur de connexion a la base de donnees.';
        }
    }
}

require_once __DIR__ . '/views/login.php';
