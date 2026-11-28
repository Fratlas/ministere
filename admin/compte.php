<?php
require_once __DIR__ . '/_layout.php';

$conn = Database::getInstance()->getConnection();
$me = (int) $_SESSION['admin_id'];
$flash = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'password') {
        $stmt = $conn->prepare('SELECT password FROM admin_users WHERE id = ?');
        $stmt->execute([$me]);
        $hash = (string) $stmt->fetchColumn();
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $hash)) {
            $error = 'Mot de passe actuel incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'Le nouveau mot de passe doit contenir au moins 8 caracteres.';
        } elseif ($new !== (string) ($_POST['confirm_password'] ?? '')) {
            $error = 'La confirmation ne correspond pas au nouveau mot de passe.';
        } elseif (in_array(strtolower($new), ['admin123', 'password', '12345678', 'motdepasse'], true)) {
            $error = 'Ce mot de passe est trop courant. Choisissez-en un autre.';
        } else {
            $conn->prepare('UPDATE admin_users SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $me]);
            AdminLog::record('compte', $_SESSION['admin_username'], 'Mot de passe modifie');
            $flash = 'Mot de passe modifie.';
        }
    } elseif ($action === 'email') {
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse email invalide.';
        } else {
            $conn->prepare('UPDATE admin_users SET email = ? WHERE id = ?')->execute([$email, $me]);
            $flash = 'Email mis a jour.';
        }
    } elseif ($action === 'add') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $error = 'Identifiant invalide (3 a 50 caracteres : lettres, chiffres, point, tiret).';
        } elseif (strlen($password) < 8) {
            $error = 'Le mot de passe doit contenir au moins 8 caracteres.';
        } else {
            $exists = $conn->prepare('SELECT COUNT(*) FROM admin_users WHERE username = ?');
            $exists->execute([$username]);
            if ((int) $exists->fetchColumn() > 0) {
                $error = 'Cet identifiant existe deja.';
            } else {
                $conn->prepare('INSERT INTO admin_users (username, password, email) VALUES (?, ?, ?)')
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), trim((string) ($_POST['email'] ?? '')) ?: null]);
                AdminLog::record('compte', $username, 'Administrateur ajoute');
                $flash = 'Administrateur "' . $username . '" ajoute.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === $me) {
            $error = 'Vous ne pouvez pas supprimer votre propre compte.';
        } else {
            $stmt = $conn->prepare('SELECT username FROM admin_users WHERE id = ?');
            $stmt->execute([$id]);
            $name = $stmt->fetchColumn();
            if ($name !== false) {
                $conn->prepare('DELETE FROM admin_users WHERE id = ?')->execute([$id]);
                AdminLog::record('compte', $name, 'Administrateur supprime');
                $flash = 'Administrateur "' . $name . '" supprime.';
            }
        }
    }
}

$stmt = $conn->prepare('SELECT * FROM admin_users WHERE id = ?');
$stmt->execute([$me]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);
$weak = $account && password_verify('admin123', $account['password']);
$admins = $conn->query('SELECT id, username, email, created_at FROM admin_users ORDER BY username')->fetchAll(PDO::FETCH_ASSOC);
$logins = (new AdminLog())->latest(8, 0, 'connexion');

admin_page_start('Mon compte', 'compte', 'Mot de passe, adresse email et comptes administrateurs.');
?>
<?php if ($flash): ?><div class="alert alert-success"><?php echo ah($flash); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo ah($error); ?></div><?php endif; ?>
<?php if ($weak): ?><div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> Vous utilisez encore le mot de passe par defaut <code>admin123</code>, qui est public. Changez-le maintenant.</div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="panel-card p-4 mb-4">
            <h5 class="mb-3">Changer mon mot de passe</h5>
            <form method="post">
                <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="password">
                <div class="mb-2"><label class="form-label small fw-bold">Mot de passe actuel</label><input class="form-control" type="password" name="current_password" required autocomplete="current-password"></div>
                <div class="mb-2"><label class="form-label small fw-bold">Nouveau mot de passe (8 caracteres minimum)</label><input class="form-control" type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
                <div class="mb-3"><label class="form-label small fw-bold">Confirmer</label><input class="form-control" type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
                <button class="btn btn-primary">Modifier le mot de passe</button>
            </form>
        </div>
        <div class="panel-card p-4">
            <h5 class="mb-3">Mon adresse email</h5>
            <form method="post" class="d-flex gap-2">
                <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="email">
                <input class="form-control" type="email" name="email" value="<?php echo ah($account['email'] ?? ''); ?>">
                <button class="btn btn-outline-primary">Enregistrer</button>
            </form>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="panel-card p-4 mb-4">
            <h5 class="mb-3">Administrateurs</h5>
            <table class="table align-middle">
                <thead><tr><th>Identifiant</th><th>Email</th><th>Cree le</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($admins as $a): ?>
                    <tr>
                        <td class="fw-bold"><?php echo ah($a['username']); ?><?php echo (int) $a['id'] === $me ? ' <span class="badge text-bg-secondary">vous</span>' : ''; ?></td>
                        <td class="small"><?php echo ah($a['email'] ?: '-'); ?></td>
                        <td class="small"><?php echo ah(admin_date($a['created_at'], false)); ?></td>
                        <td><?php if ((int) $a['id'] !== $me): ?>
                            <form method="post" onsubmit="return confirm('Supprimer cet administrateur ?')"><?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                        <?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <h6 class="mt-4">Ajouter un administrateur</h6>
            <form method="post" class="row g-2">
                <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="add">
                <div class="col-md-4"><input class="form-control form-control-sm" name="username" placeholder="Identifiant" required></div>
                <div class="col-md-4"><input class="form-control form-control-sm" type="password" name="password" placeholder="Mot de passe" required minlength="8" autocomplete="new-password"></div>
                <div class="col-md-4"><input class="form-control form-control-sm" type="email" name="email" placeholder="Email (optionnel)"></div>
                <div class="col-12"><button class="btn btn-sm btn-primary">Ajouter</button></div>
            </form>
        </div>
        <div class="panel-card p-4">
            <h5 class="mb-3">Dernieres connexions</h5>
            <?php if (!$logins): ?><p class="small text-muted mb-0">Aucune connexion enregistree pour l'instant.</p><?php endif; ?>
            <ul class="list-unstyled small mb-0">
                <?php foreach ($logins as $l): ?><li class="mb-1"><i class="bi bi-person-check"></i> <strong><?php echo ah($l['username']); ?></strong> · <?php echo ah(admin_date($l['created_at'])); ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?php admin_page_end();
