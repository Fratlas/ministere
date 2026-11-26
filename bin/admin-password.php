<?php
/**
 * Cree un compte admin ou change son mot de passe.
 *
 *   php bin/admin-password.php <utilisateur> [email]
 *
 * Le mot de passe est demande au clavier (il n'apparait ni a l'ecran ni dans l'historique).
 * Utilisable uniquement en ligne de commande (SSH Hostinger, terminal local).
 */
require_once __DIR__ . '/../app/bootstrap.php';
cli_only();
require_once APP_ROOT . '/config/database.php';

$username = trim((string) ($argv[1] ?? ''));
$email = trim((string) ($argv[2] ?? ''));

if ($username === '' || !preg_match('/^[a-zA-Z0-9._\-]{3,100}$/', $username)) {
    fwrite(STDERR, "Usage : php bin/admin-password.php <utilisateur> [email]\n");
    fwrite(STDERR, "Nom d'utilisateur : 3 a 100 caracteres (lettres, chiffres, . _ -)\n");
    exit(1);
}

function ask_hidden(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    $isTty = function_exists('posix_isatty') ? posix_isatty(STDIN) : true;
    if ($isTty && DIRECTORY_SEPARATOR === '/') {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($isTty && DIRECTORY_SEPARATOR === '/') {
        shell_exec('stty echo');
    }
    fwrite(STDOUT, PHP_EOL);
    return $value;
}

$password = ask_hidden('Nouveau mot de passe : ');
$confirm = ask_hidden('Confirmer le mot de passe : ');

if ($password !== $confirm) {
    fwrite(STDERR, "Les mots de passe ne correspondent pas.\n");
    exit(1);
}

$problems = [];
if (strlen($password) < 12) {
    $problems[] = 'au moins 12 caracteres';
}
if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)) {
    $problems[] = 'des minuscules et des majuscules';
}
if (!preg_match('/\d/', $password)) {
    $problems[] = 'au moins un chiffre';
}
if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
    $problems[] = 'au moins un caractere special';
}
if (in_array(strtolower($password), ['admin123', 'password', 'motdepasse', strtolower($username)], true)) {
    $problems[] = 'un mot de passe non trivial';
}
if ($problems) {
    fwrite(STDERR, 'Mot de passe trop faible. Il faut : ' . implode(', ', $problems) . ".\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare('SELECT id FROM admin_users WHERE username = ?');
$stmt->execute([$username]);
$id = $stmt->fetchColumn();

if ($id) {
    $pdo->prepare('UPDATE admin_users SET password = ?' . ($email !== '' ? ', email = ?' : '') . ' WHERE id = ?')
        ->execute($email !== '' ? [$hash, $email, $id] : [$hash, $id]);
    echo "Mot de passe mis a jour pour '$username'.\n";
} else {
    $pdo->prepare('INSERT INTO admin_users (username, password, email) VALUES (?, ?, ?)')
        ->execute([$username, $hash, $email !== '' ? $email : null]);
    echo "Compte admin '$username' cree.\n";
}

Security::log('admin-password-set', ['user' => $username]);
