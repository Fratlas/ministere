<?php
require_once __DIR__ . '/_layout.php';

$model = new ContactMessage();
$box = ($_GET['box'] ?? 'inbox') === 'archive' ? 'archive' : 'inbox';
$search = trim((string) ($_GET['q'] ?? ''));
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $msg = $model->find($id);
    $action = (string) ($_POST['action'] ?? '');
    if ($msg) {
        switch ($action) {
            case 'unread':  $model->update($id, ['is_read' => 0]); $flash = 'Message marque comme non lu.'; break;
            case 'read':    $model->update($id, ['is_read' => 1]); $flash = 'Message marque comme lu.'; break;
            case 'archive': $model->update($id, ['is_archived' => 1, 'is_read' => 1]); $flash = 'Message archive.'; AdminLog::record('message', $msg['email'], 'Archive'); break;
            case 'restore': $model->update($id, ['is_archived' => 0]); $flash = 'Message restaure.'; break;
            case 'note':    $model->update($id, ['note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500)]); $flash = 'Note enregistree.'; break;
            case 'delete':  $model->delete($id); $flash = 'Message supprime.'; AdminLog::record('message', $msg['email'], 'Suppression'); break;
        }
    }
    $redirect = 'messages.php?box=' . $box . ($search !== '' ? '&q=' . urlencode($search) : '');
    if ($action !== 'delete' && $action !== 'archive' && $action !== 'restore' && $msg) $redirect .= '&id=' . $id;
    $_SESSION['messages_flash'] = $flash;
    header('Location: ' . $redirect);
    exit;
}

$flash = $_SESSION['messages_flash'] ?? '';
unset($_SESSION['messages_flash']);

$current = isset($_GET['id']) ? $model->find((int) $_GET['id']) : null;
if ($current && (int) $current['is_read'] === 0) {
    $model->update((int) $current['id'], ['is_read' => 1]);
    $current['is_read'] = 1;
}
$messages = $model->listing($box, $search);

admin_page_start('Messages', 'messages', 'Messages envoyes par les visiteurs depuis la page Contact.');
?>
<?php if ($flash): ?><div class="alert alert-success py-2"><?php echo ah($flash); ?></div><?php endif; ?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <a class="btn btn-sm <?php echo $box === 'inbox' ? 'btn-primary' : 'btn-outline-primary'; ?>" href="messages.php">Boite de reception</a>
    <a class="btn btn-sm <?php echo $box === 'archive' ? 'btn-primary' : 'btn-outline-primary'; ?>" href="messages.php?box=archive">Archives</a>
    <form class="ms-auto d-flex gap-2" method="get">
        <input type="hidden" name="box" value="<?php echo ah($box); ?>">
        <input class="form-control form-control-sm" type="search" name="q" value="<?php echo ah($search); ?>" placeholder="Rechercher un nom, email, mot...">
        <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
    </form>
</div>

<div class="row g-4">
    <div class="col-xl-5">
        <div class="panel-card">
            <div class="list-group list-group-flush" style="border-radius:14px;overflow:hidden">
                <?php if (!$messages): ?>
                    <div class="p-4 text-muted">Aucun message<?php echo $search !== '' ? ' pour cette recherche' : ''; ?>.</div>
                <?php endif; ?>
                <?php foreach ($messages as $m): ?>
                    <a class="list-group-item list-group-item-action <?php echo $current && (int) $current['id'] === (int) $m['id'] ? 'active' : ''; ?>" href="messages.php?box=<?php echo ah($box); ?>&id=<?php echo (int) $m['id']; ?><?php echo $search !== '' ? '&q=' . urlencode($search) : ''; ?>">
                        <div class="d-flex justify-content-between">
                            <span class="<?php echo (int) $m['is_read'] === 0 ? 'fw-bold' : ''; ?>"><?php if ((int) $m['is_read'] === 0): ?><i class="bi bi-circle-fill text-danger me-1" style="font-size:.5rem;vertical-align:middle"></i><?php endif; ?><?php echo ah($m['name']); ?></span>
                            <small><?php echo ah(admin_date($m['created_at'])); ?></small>
                        </div>
                        <div class="small fw-semibold"><?php echo ah($m['subject']); ?></div>
                        <div class="small opacity-75 text-truncate"><?php echo ah(mb_substr($m['message'], 0, 120)); ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        <?php if (!$current): ?>
            <div class="panel-card p-5 text-center text-muted"><i class="bi bi-envelope-open fs-1 d-block mb-2"></i>Selectionnez un message pour le lire.</div>
        <?php else: ?>
            <div class="panel-card p-4">
                <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <h4 class="mb-1"><?php echo ah($current['subject']); ?></h4>
                        <div class="small text-muted">De <strong><?php echo ah($current['name']); ?></strong> &lt;<?php echo ah($current['email']); ?>&gt; · <?php echo ah(admin_date($current['created_at'])); ?></div>
                    </div>
                    <a class="btn btn-primary btn-sm align-self-start" href="mailto:<?php echo ah($current['email']); ?>?subject=<?php echo rawurlencode('Re: ' . $current['subject']); ?>&body=<?php echo rawurlencode("Bonjour " . $current['name'] . ",\n\n\n\n---\nVotre message du " . admin_date($current['created_at']) . " :\n" . $current['message']); ?>"><i class="bi bi-reply"></i> Repondre par email</a>
                </div>
                <div class="border rounded p-3 bg-light mb-3" style="white-space:pre-wrap"><?php echo ah($current['message']); ?></div>

                <form method="post" class="mb-3">
                    <?php echo admin_csrf_field(); ?>
                    <input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>">
                    <input type="hidden" name="action" value="note">
                    <label class="form-label small fw-bold">Note interne (suivi, personne en charge...)</label>
                    <div class="d-flex gap-2">
                        <input class="form-control form-control-sm" name="note" maxlength="500" value="<?php echo ah($current['note'] ?? ''); ?>" placeholder="Ex : transmis au secretariat le 28/11">
                        <button class="btn btn-sm btn-outline-primary" type="submit">Enregistrer</button>
                    </div>
                </form>

                <div class="d-flex flex-wrap gap-2">
                    <?php foreach (
                        ((int) $current['is_archived'] === 1
                            ? [['restore', 'Restaurer', 'btn-outline-secondary', 'bi-inbox']]
                            : [['unread', 'Marquer non lu', 'btn-outline-secondary', 'bi-envelope'], ['archive', 'Archiver', 'btn-outline-secondary', 'bi-archive']])
                        as [$act, $label, $cls, $icon]): ?>
                        <form method="post"><?php echo admin_csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>"><input type="hidden" name="action" value="<?php echo $act; ?>"><button class="btn btn-sm <?php echo $cls; ?>"><i class="bi <?php echo $icon; ?>"></i> <?php echo $label; ?></button></form>
                    <?php endforeach; ?>
                    <form method="post" class="ms-auto" onsubmit="return confirm('Supprimer definitivement ce message ?')"><?php echo admin_csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Supprimer</button></form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php admin_page_end();
