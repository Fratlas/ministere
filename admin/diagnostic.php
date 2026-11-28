<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/models/ContentItem.php';
require_once __DIR__ . '/file_upload_handler.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

function dh($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

$handler = new FileUploadHandler();
$root = dirname(__DIR__);
$checks = [];

$limit = FileUploadHandler::serverLimitBytes();
$checks[] = ['Limite upload_max_filesize', ini_get('upload_max_filesize'), FileUploadHandler::iniToBytes(ini_get('upload_max_filesize')) >= 10 * 1024 * 1024];
$checks[] = ['Limite post_max_size', ini_get('post_max_size'), FileUploadHandler::iniToBytes(ini_get('post_max_size')) >= 10 * 1024 * 1024];
$checks[] = ['Taille maximale acceptee par l\'admin', FileUploadHandler::formatFileSize($handler->maxBytes()), $handler->maxBytes() >= 10 * 1024 * 1024];
$checks[] = ['Uploads actives (file_uploads)', ini_get('file_uploads') ? 'Oui' : 'Non', (bool) ini_get('file_uploads')];
$checks[] = ['Dossier temporaire PHP', sys_get_temp_dir(), is_writable(sys_get_temp_dir())];
$checks[] = ['Dossier documents (public/documents/uploads)', $handler->getUploadDir(), $handler->uploadDirIsWritable()];
$checks[] = ['Extension fileinfo', function_exists('finfo_open') ? 'Presente' : 'Absente (controle par signature utilise)', true];
$checks[] = ['Version PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>=')];

$dbOk = true;
try {
    Database::getInstance()->getConnection()->query('SELECT 1');
} catch (Throwable $e) {
    $dbOk = false;
}
$checks[] = ['Connexion MySQL', $dbOk ? 'OK' : 'Echec', $dbOk];

// Test d'ecriture reel
$probe = $handler->getUploadDir() . '/.write-test-' . bin2hex(random_bytes(4));
$writeOk = @file_put_contents($probe, 'ok') !== false;
if ($writeOk) @unlink($probe);
$checks[] = ['Test d\'ecriture dans le dossier documents', $writeOk ? 'OK' : 'Impossible d\'ecrire', $writeOk];

// Documents en base et presence du fichier sur le disque
$docs = (new ContentItem())->getAllByType('document', false);
$rows = [];
foreach ($docs as $doc) {
    $url = (string) ($doc['file_url'] ?? '');
    $path = $url !== '' ? $root . parse_url($url, PHP_URL_PATH) : '';
    $state = $url === '' ? 'Aucun fichier' : (is_file($path) ? 'Present (' . FileUploadHandler::formatFileSize(filesize($path)) . ')' : 'MANQUANT sur le serveur');
    $rows[] = [$doc, $url, $state, $url !== '' && is_file($path)];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnostic - Administration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Diagnostic du serveur</h2>
        <a class="btn btn-outline-primary btn-sm" href="content.php?section=documents">Retour aux documents</a>
    </div>

    <div class="card mb-4"><div class="card-body">
        <table class="table mb-0">
            <thead><tr><th>Verification</th><th>Valeur</th><th>Etat</th></tr></thead>
            <tbody>
            <?php foreach ($checks as [$label, $value, $ok]): ?>
                <tr>
                    <td><?php echo dh($label); ?></td>
                    <td><code><?php echo dh($value); ?></code></td>
                    <td><?php echo $ok ? '<span class="badge text-bg-success">OK</span>' : '<span class="badge text-bg-danger">A corriger</span>'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>

    <h4>Documents enregistres</h4>
    <div class="card"><div class="card-body">
        <table class="table table-sm mb-0">
            <thead><tr><th>#</th><th>Titre</th><th>Publie</th><th>Fichier</th><th>Etat</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$doc, $url, $state, $ok]): ?>
                <tr>
                    <td><?php echo (int) $doc['id']; ?></td>
                    <td><?php echo dh($doc['title']); ?></td>
                    <td><?php echo (int) $doc['is_active'] === 1 ? 'Oui' : 'Non'; ?></td>
                    <td><?php echo $url ? '<a href="' . dh($url) . '" target="_blank">' . dh(basename($url)) . '</a>' : '-'; ?></td>
                    <td><?php echo $ok ? '<span class="badge text-bg-success">' . dh($state) . '</span>' : '<span class="badge text-bg-warning">' . dh($state) . '</span>'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</div>
</body>
</html>
