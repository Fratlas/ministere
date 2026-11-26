<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../config/database.php';

Security::adminGate();
Security::startSession();
Security::noCache();

// Deconnexion (lien protege par jeton CSRF)
if (isset($_GET['logout'])) {
    if (!empty($_SESSION['admin_id'])) {
        Security::verifyCsrf();
        Security::log('logout', ['user' => (string) ($_SESSION['admin_username'] ?? '')]);
    }
    Security::logoutAdmin();
    header('Location: /admin/index.php');
    exit;
}

if (!empty($_SESSION['admin_id'])) {
    header('Location: /admin/dashboard.php');
    exit;
}

$error = '';
if (isset($_GET['expired'])) {
    $error = 'Votre session a expiré. Merci de vous reconnecter.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::verifyCsrf();

    $username = Security::text($_POST['username'] ?? '', 100);
    $password = is_string($_POST['password'] ?? null) ? substr($_POST['password'], 0, 4096) : '';

    $retryAfter = Security::loginBlockedFor($username);
    if ($retryAfter > 0) {
        Security::log('login-locked', ['user' => mb_substr($username, 0, 60)]);
        http_response_code(429);
        $error = 'Trop de tentatives. Réessayez dans ' . (int) ceil($retryAfter / 60) . ' minutes.';
    } else {
        try {
            $conn = Database::getInstance()->getConnection();
            $stmt = $conn->prepare('SELECT id, password FROM admin_users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Toujours executer password_verify (meme si l'utilisateur n'existe pas)
            // pour ne pas reveler quels comptes existent par le temps de reponse.
            $hash = $user['password'] ?? '$2y$10$G56vgdVHZW2anpJ3IfI6Ne0ZECCVKpLtPt/1EOzN9HGXXjiHDAkxC';
            $valid = password_verify($password, $hash) && $user;

            if ($valid) {
                if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                    $up = $conn->prepare('UPDATE admin_users SET password = ? WHERE id = ?');
                    $up->execute([password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
                }
                Security::clearLoginFailures($username);
                Security::loginAdmin((int) $user['id'], $username);
                Security::log('login-success', ['user' => $username]);
                header('Location: /admin/dashboard.php');
                exit;
            }

            Security::registerLoginFailure($username);
            $error = 'Identifiants invalides';
        } catch (Throwable $e) {
            error_log('[' . date('c') . '] Login: ' . $e->getMessage());
            $error = 'Service momentanément indisponible. Réessayez plus tard.';
        }
    }
}

require_once __DIR__ . '/views/login.php';
