<?php
require_once __DIR__ . '/_layout.php';

$log = new AdminLog();
$filter = (string) ($_GET['action'] ?? '');
$perPage = 50;
$pageNo = max(1, (int) ($_GET['p'] ?? 1));
$total = $log->count($filter);
$entries = $log->latest($perPage, ($pageNo - 1) * $perPage, $filter);
$pages = max(1, (int) ceil($total / $perPage));

$labels = [
    'connexion' => ['Connexion', 'text-bg-secondary'],
    'echec_connexion' => ['Echec de connexion', 'text-bg-danger'],
    'ajout' => ['Ajout', 'text-bg-success'],
    'modification' => ['Modification', 'text-bg-primary'],
    'suppression' => ['Suppression', 'text-bg-danger'],
    'branche' => ['Branche', 'text-bg-info'],
    'message' => ['Message', 'text-bg-warning'],
    'compte' => ['Compte', 'text-bg-dark'],
    'export' => ['Export', 'text-bg-light'],
];

admin_page_start('Journal d\'activite', 'journal', 'Historique des actions effectuees dans l\'administration (qui, quoi, quand).');
?>
<div class="d-flex flex-wrap gap-1 mb-3">
    <a class="btn btn-sm <?php echo $filter === '' ? 'btn-primary' : 'btn-outline-primary'; ?>" href="journal.php">Tout</a>
    <?php foreach ($log->actions() as $a): ?>
        <a class="btn btn-sm <?php echo $filter === $a ? 'btn-primary' : 'btn-outline-primary'; ?>" href="journal.php?action=<?php echo urlencode($a); ?>"><?php echo ah($labels[$a][0] ?? $a); ?></a>
    <?php endforeach; ?>
</div>
<div class="panel-card p-4">
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Date</th><th>Administrateur</th><th>Action</th><th>Element</th><th>Details</th></tr></thead>
        <tbody>
        <?php if (!$entries): ?><tr><td colspan="5" class="text-muted">Aucune action enregistree pour l'instant.</td></tr><?php endif; ?>
        <?php foreach ($entries as $e): [$label, $cls] = $labels[$e['action']] ?? [$e['action'], 'text-bg-light']; ?>
            <tr>
                <td class="small text-nowrap"><?php echo ah(admin_date($e['created_at'])); ?></td>
                <td class="small fw-bold"><?php echo ah($e['username'] ?: '-'); ?></td>
                <td><span class="badge <?php echo $cls; ?>"><?php echo ah($label); ?></span></td>
                <td class="small"><?php echo ah($e['target'] ?: '-'); ?></td>
                <td class="small text-muted"><?php echo ah($e['details'] ?: ''); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if ($pages > 1): ?>
        <nav class="mt-3"><ul class="pagination pagination-sm mb-0 flex-wrap">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <li class="page-item <?php echo $i === $pageNo ? 'active' : ''; ?>"><a class="page-link" href="?action=<?php echo urlencode($filter); ?>&p=<?php echo $i; ?>"><?php echo $i; ?></a></li>
            <?php endfor; ?>
        </ul></nav>
    <?php endif; ?>
</div>
<?php admin_page_end();
