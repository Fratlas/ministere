<?php
/**
 * Mise en page commune des pages d'administration ajoutees
 * (statistiques, messages, journal, compte).
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/models/ContactMessage.php';
require_once __DIR__ . '/../app/models/AdminLog.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: /admin/index.php');
    exit;
}

if (!function_exists('ah')) {
    function ah($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}

function admin_csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function admin_csrf_field() {
    return '<input type="hidden" name="csrf" value="' . ah(admin_csrf_token()) . '">';
}

function admin_csrf_check() {
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(admin_csrf_token(), $sent)) {
        http_response_code(400);
        exit('Requete invalide (jeton expire). Rechargez la page.');
    }
}

function admin_duration($seconds) {
    $seconds = (int) $seconds;
    if ($seconds < 60) return $seconds . ' s';
    $m = intdiv($seconds, 60); $s = $seconds % 60;
    if ($m < 60) return $m . ' min ' . str_pad((string) $s, 2, '0', STR_PAD_LEFT) . ' s';
    return intdiv($m, 60) . ' h ' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) . ' min';
}

function admin_date($datetime, $withTime = true) {
    $t = strtotime((string) $datetime);
    if (!$t) return '';
    return date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $t);
}

function admin_page_start($title, $active = '', $subtitle = '') {
    $unread = (new ContactMessage())->unreadCount();
    $links = [
        ['dashboard', '/admin/dashboard.php', 'bi-speedometer2', 'Vue generale'],
        ['stats', '/admin/statistiques.php', 'bi-graph-up-arrow', 'Statistiques'],
        ['messages', '/admin/messages.php', 'bi-envelope', 'Messages'],
        ['activites', '/admin/dashboard.php?action=list', 'bi-list-ul', 'Activites'],
        ['articles', '/admin/content.php?section=articles', 'bi-file-earmark-text', 'Articles'],
        ['documents', '/admin/content.php?section=documents', 'bi-file-earmark-pdf', 'Documents'],
        ['realisations', '/admin/content.php?section=realisations', 'bi-stars', 'Realisations'],
        ['branches', '/admin/branches.php', 'bi-diagram-3', 'Branches'],
        ['sep'],
        ['journal', '/admin/journal.php', 'bi-clock-history', 'Journal'],
        ['compte', '/admin/compte.php', 'bi-person-gear', 'Mon compte'],
        ['diagnostic', '/admin/diagnostic.php', 'bi-activity', 'Diagnostic'],
        ['site', '/', 'bi-box-arrow-up-right', 'Voir le site'],
        ['logout', '/admin/index.php?logout', 'bi-box-arrow-right', 'Deconnexion'],
    ];
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo ah($title); ?> - Administration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { font-family: Arial, sans-serif; background: #f4f7fb; color: #15202b; }
        .admin-side { min-height: 100vh; background: linear-gradient(180deg, #003a76 0%, #00254d 100%); color: #fff; }
        .admin-side a { color: rgba(255,255,255,0.9); text-decoration: none; display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 10px; }
        .admin-side a.active, .admin-side a:hover { background: rgba(255,255,255,0.12); color: #fff; font-weight: 700; }
        .admin-main { padding: 28px; }
        .panel-card { background: #fff; border-radius: 14px; box-shadow: 0 10px 30px rgba(0,0,0,0.06); }
        .kpi { background: #fff; border-radius: 14px; box-shadow: 0 10px 30px rgba(0,0,0,0.06); padding: 18px 20px; height: 100%; }
        .kpi .label { color: #6c757d; font-size: .82rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 700; }
        .kpi .value { font-size: 1.9rem; font-weight: 800; line-height: 1.2; }
        .kpi .hint { color: #6c757d; font-size: .82rem; }
        .bar { height: 8px; background: #e9eef5; border-radius: 4px; overflow: hidden; }
        .bar > span { display: block; height: 100%; background: #0d6efd; border-radius: 4px; }
        .table thead th { font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: #6c757d; }
        .live-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #20c997; box-shadow: 0 0 0 4px rgba(32,201,151,.2); }
        @media (max-width: 991px) { .admin-side { min-height: auto; } }
    </style>
</head>
<body>
<div class="container-fluid">
<div class="row">
    <nav class="col-lg-3 col-xl-2 admin-side p-3">
        <div class="fw-bold fs-5 mb-3 px-2"><i class="bi bi-shield-lock"></i> Admin</div>
        <?php foreach ($links as $l): ?>
            <?php if ($l[0] === 'sep'): ?>
                <hr class="border-light opacity-25">
            <?php else: ?>
                <a class="<?php echo $l[0] === $active ? 'active' : ''; ?>" href="<?php echo ah($l[1]); ?>" <?php echo $l[0] === 'site' ? 'target="_blank"' : ''; ?>>
                    <i class="bi <?php echo ah($l[2]); ?>"></i> <span><?php echo ah($l[3]); ?></span>
                    <?php if ($l[0] === 'messages' && $unread > 0): ?><span class="badge text-bg-danger ms-auto"><?php echo $unread; ?></span><?php endif; ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="small text-white-50 mt-3 px-2">Connecte : <?php echo ah($_SESSION['admin_username'] ?? ''); ?></div>
    </nav>
    <main class="col-lg-9 col-xl-10 admin-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
            <div>
                <h2 class="mb-1"><?php echo ah($title); ?></h2>
                <?php if ($subtitle): ?><p class="text-muted mb-0"><?php echo ah($subtitle); ?></p><?php endif; ?>
            </div>
            <?php if (!empty($GLOBALS['adminHeaderActions'])) echo $GLOBALS['adminHeaderActions']; ?>
        </div>
    <?php
}

function admin_page_end($scripts = '') {
    ?>
    </main>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php echo $scripts; ?>
</body>
</html>
    <?php
}

/**
 * Liens a ajouter dans les barres laterales des pages existantes.
 */
function admin_extra_nav_links() {
    $unread = (new ContactMessage())->unreadCount();
    $badge = $unread > 0 ? ' <span class="badge text-bg-danger">' . $unread . '</span>' : '';
    return '<a href="/admin/statistiques.php"><i class="bi bi-graph-up-arrow"></i> Statistiques</a>'
        . '<a href="/admin/messages.php"><i class="bi bi-envelope"></i> Messages' . $badge . '</a>'
        . '<a href="/admin/journal.php"><i class="bi bi-clock-history"></i> Journal</a>'
        . '<a href="/admin/compte.php"><i class="bi bi-person-gear"></i> Mon compte</a>';
}
