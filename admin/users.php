<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

require_admin();

$conn = Database::getInstance()->getConnection();
$currentId = (int) $_SESSION['admin_id'];
$message = '';
$error = '';

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

const MIN_PASSWORD_LENGTH = 8;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_check()) {
        $error = 'Session expiree, veuillez reessayer.';
    } elseif ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['password_confirm'] ?? '';

        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $error = "Nom d'utilisateur invalide (3 a 50 caracteres : lettres, chiffres, . _ -).";
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse email invalide.';
        } elseif (strlen($password) < MIN_PASSWORD_LENGTH) {
            $error = 'Le mot de passe doit contenir au moins ' . MIN_PASSWORD_LENGTH . ' caracteres.';
        } elseif ($password !== $confirm) {
            $error = 'Les mots de passe ne correspondent pas.';
        } else {
            $stmt = $conn->prepare('SELECT COUNT(*) FROM admin_users WHERE username = ?');
            $stmt->execute([$username]);
            if ($stmt->fetchColumn() > 0) {
                $error = "Ce nom d'utilisateur existe deja.";
            } else {
                $stmt = $conn->prepare('INSERT INTO admin_users (username, password, email) VALUES (?, ?, ?)');
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $email !== '' ? $email : null]);
                $message = "Administrateur \"$username\" cree avec succes.";
            }
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['new_password_confirm'] ?? '';

        $stmt = $conn->prepare('SELECT password FROM admin_users WHERE id = ?');
        $stmt->execute([$currentId]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($current, $hash)) {
            $error = 'Mot de passe actuel incorrect.';
        } elseif (strlen($new) < MIN_PASSWORD_LENGTH) {
            $error = 'Le nouveau mot de passe doit contenir au moins ' . MIN_PASSWORD_LENGTH . ' caracteres.';
        } elseif ($new !== $confirm) {
            $error = 'Les nouveaux mots de passe ne correspondent pas.';
        } else {
            $conn->prepare('UPDATE admin_users SET password = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $currentId]);
            session_regenerate_id(true);
            $message = 'Votre mot de passe a ete modifie.';
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $total = (int) $conn->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();

        if ($id === $currentId) {
            $error = 'Vous ne pouvez pas supprimer votre propre compte.';
        } elseif ($total <= 1) {
            $error = 'Impossible de supprimer le dernier administrateur.';
        } else {
            $stmt = $conn->prepare('DELETE FROM admin_users WHERE id = ?');
            $stmt->execute([$id]);
            $message = $stmt->rowCount() ? 'Administrateur supprime.' : 'Administrateur introuvable.';
        }
    }
}

$admins = $conn->query('SELECT id, username, email, created_at FROM admin_users ORDER BY created_at ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);

// Avertir si le mot de passe par defaut est toujours utilise
$usingDefaultPassword = false;
$stmt = $conn->prepare('SELECT password FROM admin_users WHERE id = ?');
$stmt->execute([$currentId]);
if (($hash = $stmt->fetchColumn()) && password_verify('admin123', $hash)) {
    $usingDefaultPassword = true;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrateurs - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background: #f4f7fb; font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif; }
        .sidebar { min-height: 100vh; background: linear-gradient(180deg, #003a76 0%, #00254d 100%); color: #fff; }
        .sidebar a { color: rgba(255,255,255,0.9); text-decoration: none; display: block; padding: 10px 0; }
        .sidebar a.active, .sidebar a:hover { color: #fff; font-weight: 700; }
        .content-shell { padding: 32px; }
        .card-panel { background: #fff; border-radius: 18px; border: 1px solid #e3e9f2; box-shadow: 0 10px 30px rgba(8,45,90,0.06); padding: 24px; }
        @media (max-width: 991.98px) { .sidebar { min-height: auto; } .content-shell { padding: 18px; } }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <div class="col-lg-3 col-xl-2 sidebar p-4">
            <h4 class="mb-4">Admin</h4>
            <a href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="content.php?section=articles"><i class="bi bi-file-earmark-text"></i> Contenus</a>
            <a href="content.php?section=documents"><i class="bi bi-file-earmark-pdf"></i> Documents</a>
            <a class="active" href="users.php"><i class="bi bi-people"></i> Administrateurs</a>
            <hr class="border-light opacity-25">
            <a href="logout.php"><i class="bi bi-box-arrow-right"></i> Deconnexion</a>
        </div>

        <div class="col-lg-9 col-xl-10 content-shell">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
                <div>
                    <h2 class="mb-1">Administrateurs</h2>
                    <p class="text-muted mb-0">Creer de nouveaux comptes admin et gerer votre mot de passe.</p>
                </div>
                <div class="text-end">
                    <div class="small text-muted">Connecte en tant que</div>
                    <div class="fw-bold"><?php echo h($_SESSION['admin_username']); ?></div>
                </div>
            </div>

            <?php if ($usingDefaultPassword): ?>
                <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
                    Vous utilisez encore le mot de passe par defaut <code>admin123</code>. Changez-le ci-dessous.</div>
            <?php endif; ?>
            <?php if ($message): ?><div class="alert alert-success"><?php echo h($message); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

            <div class="row g-4">
                <div class="col-xl-7">
                    <div class="card-panel">
                        <h5 class="mb-3"><i class="bi bi-people"></i> Comptes existants (<?php echo count($admins); ?>)</h5>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Utilisateur</th><th>Email</th><th>Cree le</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($admins as $a): ?>
                                    <tr>
                                        <td class="fw-semibold">
                                            <?php echo h($a['username']); ?>
                                            <?php if ((int) $a['id'] === $currentId): ?><span class="badge bg-primary ms-1">Vous</span><?php endif; ?>
                                        </td>
                                        <td><?php echo h($a['email'] ?? ''); ?></td>
                                        <td class="text-muted small"><?php echo h($a['created_at']); ?></td>
                                        <td class="text-end">
                                            <?php if ((int) $a['id'] !== $currentId && count($admins) > 1): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer cet administrateur ?');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card-panel mt-4">
                        <h5 class="mb-3"><i class="bi bi-key"></i> Changer mon mot de passe</h5>
                        <form method="POST" autocomplete="off">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="change_password">
                            <div class="mb-3">
                                <label class="form-label">Mot de passe actuel</label>
                                <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Nouveau mot de passe</label>
                                    <input type="password" name="new_password" class="form-control" required minlength="<?php echo MIN_PASSWORD_LENGTH; ?>" autocomplete="new-password">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Confirmer</label>
                                    <input type="password" name="new_password_confirm" class="form-control" required minlength="<?php echo MIN_PASSWORD_LENGTH; ?>" autocomplete="new-password">
                                </div>
                            </div>
                            <button class="btn btn-outline-primary mt-3">Mettre a jour</button>
                        </form>
                    </div>
                </div>

                <div class="col-xl-5">
                    <div class="card-panel">
                        <h5 class="mb-3"><i class="bi bi-person-plus"></i> Nouvel administrateur</h5>
                        <form method="POST" autocomplete="off">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="create">
                            <div class="mb-3">
                                <label class="form-label">Nom d'utilisateur</label>
                                <input type="text" name="username" class="form-control" required pattern="[A-Za-z0-9._\-]{3,50}" autocomplete="off">
                                <div class="form-text">3 a 50 caracteres : lettres, chiffres, . _ -</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email (optionnel)</label>
                                <input type="email" name="email" class="form-control" autocomplete="off">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Mot de passe</label>
                                <input type="password" name="password" class="form-control" required minlength="<?php echo MIN_PASSWORD_LENGTH; ?>" autocomplete="new-password">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Confirmer le mot de passe</label>
                                <input type="password" name="password_confirm" class="form-control" required minlength="<?php echo MIN_PASSWORD_LENGTH; ?>" autocomplete="new-password">
                            </div>
                            <button class="btn btn-primary w-100"><i class="bi bi-person-plus"></i> Creer l'administrateur</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
