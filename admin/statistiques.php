<?php
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../app/models/Analytics.php';

$analytics = new Analytics();

$periods = ['today' => "Aujourd'hui", '7' => '7 jours', '30' => '30 jours', '90' => '90 jours', '365' => '12 mois'];
$period = (string) ($_GET['period'] ?? '30');
if (!isset($periods[$period])) $period = '30';
$since = Analytics::periodStart($period);

// Export CSV
if (isset($_GET['export'])) {
    AdminLog::record('export', 'Statistiques', $periods[$period]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="visites-' . date('Y-m-d') . '.csv"');
    $analytics->exportCsv($since);
    exit;
}

// Detail d'une session
$sessionId = (string) ($_GET['session'] ?? '');
if ($sessionId !== '') {
    $hits = $analytics->sessionDetail($sessionId);
    admin_page_start('Detail de la session', 'stats', 'Parcours page par page du visiteur.');
    if (!$hits) {
        echo '<div class="alert alert-warning">Session introuvable.</div>';
    } else {
        $first = $hits[0]; $last = end($hits);
        $duration = strtotime($last['visited_at']) - strtotime($first['visited_at']);
        $visits = $analytics->visitorSessionCount($first['visitor_id']);
        ?>
        <a class="btn btn-sm btn-outline-secondary mb-3" href="statistiques.php?period=<?php echo ah($period); ?>#sessions"><i class="bi bi-arrow-left"></i> Retour aux statistiques</a>
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3"><div class="kpi"><div class="label">Debut</div><div class="fs-5 fw-bold"><?php echo ah(admin_date($first['visited_at'])); ?></div></div></div>
            <div class="col-6 col-md-3"><div class="kpi"><div class="label">Pages vues</div><div class="value"><?php echo count($hits); ?></div></div></div>
            <div class="col-6 col-md-3"><div class="kpi"><div class="label">Duree</div><div class="value fs-3"><?php echo ah(admin_duration($duration)); ?></div></div></div>
            <div class="col-6 col-md-3"><div class="kpi"><div class="label">Visiteur</div><div class="fs-6 fw-bold"><?php echo $visits > 1 ? 'De retour (' . $visits . ' visites)' : 'Nouveau visiteur'; ?></div></div></div>
        </div>
        <div class="panel-card p-4 mb-4">
            <div class="d-flex flex-wrap gap-4 small text-muted mb-3">
                <span><i class="bi bi-<?php echo $first['device'] === 'mobile' ? 'phone' : ($first['device'] === 'tablette' ? 'tablet' : 'laptop'); ?>"></i> <?php echo ah(ucfirst($first['device'])); ?></span>
                <span><i class="bi bi-browser-chrome"></i> <?php echo ah($first['browser']); ?> / <?php echo ah($first['os']); ?></span>
                <span><i class="bi bi-signpost"></i> Provenance : <?php echo ah($first['referrer_host'] ?: 'Acces direct'); ?></span>
            </div>
            <ol class="list-group list-group-numbered">
                <?php foreach ($hits as $i => $hit): ?>
                    <?php $next = $hits[$i + 1] ?? null; ?>
                    <li class="list-group-item d-flex justify-content-between align-items-start">
                        <div class="ms-2 me-auto">
                            <div class="fw-bold"><?php echo ah($hit['page_title'] ?: $hit['path']); ?></div>
                            <a class="small" href="<?php echo ah($hit['path']); ?>" target="_blank"><?php echo ah($hit['path']); ?></a>
                        </div>
                        <div class="text-end small text-muted">
                            <?php echo ah(date('H:i:s', strtotime($hit['visited_at']))); ?><br>
                            <?php echo $next ? ah(admin_duration(strtotime($next['visited_at']) - strtotime($hit['visited_at']))) . ' sur la page' : 'Derniere page'; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
        <?php
    }
    admin_page_end();
    exit;
}

$summary = $analytics->summary($since);
$online = $analytics->onlineNow();
$daily = $analytics->daily($since);
$hourly = $analytics->hourly($since);
$pages = $analytics->topPages($since, 12);
$sources = $analytics->sources($since);
$devices = $analytics->breakdown('device', $since);
$browsers = $analytics->breakdown('browser', $since);
$systems = $analytics->breakdown('os', $since);
$downloads = $analytics->topDownloads($since, 10);

$perPage = 25;
$pageNo = max(1, (int) ($_GET['p'] ?? 1));
$totalSessions = $analytics->countSessions($since);
$sessions = $analytics->recentSessions($since, $perPage, ($pageNo - 1) * $perPage);
$pageCount = max(1, (int) ceil($totalSessions / $perPage));

function stats_share_list(array $rows, $total, $labelKey = 'label', $valueKey = 'sessions') {
    if (!$rows) {
        echo '<p class="text-muted small mb-0">Pas encore de donnees.</p>';
        return;
    }
    foreach ($rows as $r) {
        $v = (int) $r[$valueKey];
        $pct = $total > 0 ? round(100 * $v / $total) : 0;
        echo '<div class="mb-2"><div class="d-flex justify-content-between small"><span>' . ah(ucfirst((string) ($r[$labelKey] ?: 'Inconnu'))) . '</span><span class="fw-bold">' . $v . ' <span class="text-muted fw-normal">(' . $pct . '%)</span></span></div><div class="bar"><span style="width:' . $pct . '%"></span></div></div>';
    }
}

$periodLinks = '';
foreach ($periods as $key => $label) {
    $periodLinks .= '<a class="btn btn-sm ' . ($key === $period ? 'btn-primary' : 'btn-outline-primary') . '" href="?period=' . ah($key) . '">' . ah($label) . '</a>';
}
$GLOBALS['adminHeaderActions'] = '<div class="d-flex flex-wrap gap-1 align-items-center">' . $periodLinks
    . '<a class="btn btn-sm btn-outline-secondary ms-2" href="?period=' . ah($period) . '&export=1"><i class="bi bi-download"></i> CSV</a></div>';

admin_page_start('Statistiques de visite', 'stats', 'Sessions, visiteurs et pages consultees sur le site public (visites des administrateurs exclues).');
?>

<?php if (!$analytics->isAvailable()): ?>
    <div class="alert alert-danger">Base de donnees indisponible : les statistiques ne peuvent pas etre affichees.</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi">
        <div class="label">Sessions (visites)</div><div class="value"><?php echo number_format($summary['sessions'] ?? 0, 0, ',', ' '); ?></div>
        <div class="hint"><span class="live-dot me-1"></span><?php echo $online; ?> en ligne maintenant</div>
    </div></div>
    <div class="col-6 col-xl-3"><div class="kpi">
        <div class="label">Visiteurs uniques</div><div class="value"><?php echo number_format($summary['visitors'] ?? 0, 0, ',', ' '); ?></div>
        <div class="hint"><?php echo (int) ($summary['new_visitors'] ?? 0); ?> nouveaux</div>
    </div></div>
    <div class="col-6 col-xl-3"><div class="kpi">
        <div class="label">Pages vues</div><div class="value"><?php echo number_format($summary['pageviews'] ?? 0, 0, ',', ' '); ?></div>
        <div class="hint"><?php echo ah($summary['pages_per_session'] ?? 0); ?> pages par session</div>
    </div></div>
    <div class="col-6 col-xl-3"><div class="kpi">
        <div class="label">Duree moyenne</div><div class="value"><?php echo ah(admin_duration($summary['avg_duration'] ?? 0)); ?></div>
        <div class="hint">Rebond <?php echo (int) ($summary['bounce_rate'] ?? 0); ?>% · <?php echo (int) ($summary['downloads'] ?? 0); ?> telechargements</div>
    </div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-8"><div class="panel-card p-4 h-100">
        <h5 class="mb-3">Evolution <?php echo $period === 'today' ? 'de la journee (par heure)' : 'par jour'; ?></h5>
        <div style="height:300px"><canvas id="trendChart"></canvas></div>
    </div></div>
    <div class="col-xl-4"><div class="panel-card p-4 h-100">
        <h5 class="mb-3">Provenance des visites</h5>
        <?php if (!$sources): ?>
            <p class="text-muted small mb-0">Pas encore de donnees.</p>
        <?php else: $srcTotal = array_sum(array_column($sources, 'sessions')); ?>
            <?php foreach ($sources as $label => $src): $pct = $srcTotal ? round(100 * $src['sessions'] / $srcTotal) : 0; ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between small"><span class="fw-bold"><?php echo ah($label); ?></span><span><?php echo (int) $src['sessions']; ?> (<?php echo $pct; ?>%)</span></div>
                    <div class="bar"><span style="width:<?php echo $pct; ?>%"></span></div>
                    <?php if (!empty($src['hosts'])): arsort($src['hosts']); ?>
                        <div class="small text-muted mt-1"><?php echo ah(implode(', ', array_map(fn($h, $n) => "$h ($n)", array_keys(array_slice($src['hosts'], 0, 4, true)), array_slice($src['hosts'], 0, 4, true)))); ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-8"><div class="panel-card p-4 h-100">
        <h5 class="mb-3">Pages les plus consultees</h5>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Page</th><th class="text-end">Vues</th><th class="text-end">Sessions</th></tr></thead>
            <tbody>
            <?php if (!$pages): ?><tr><td colspan="3" class="text-muted">Pas encore de donnees.</td></tr><?php endif; ?>
            <?php foreach ($pages as $pg): ?>
                <tr>
                    <td><div class="fw-bold small"><?php echo ah($pg['title'] ?: $pg['path']); ?></div><a class="small text-muted" href="<?php echo ah($pg['path']); ?>" target="_blank"><?php echo ah($pg['path']); ?></a></td>
                    <td class="text-end fw-bold"><?php echo (int) $pg['views']; ?></td>
                    <td class="text-end"><?php echo (int) $pg['sessions']; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div></div>
    <div class="col-xl-4"><div class="panel-card p-4 h-100">
        <h5 class="mb-3">Documents telecharges</h5>
        <?php if (!$downloads): ?>
            <p class="text-muted small mb-0">Aucun telechargement sur la periode.</p>
        <?php else: ?>
            <ol class="small ps-3 mb-0">
                <?php foreach ($downloads as $dl): ?>
                    <li class="mb-2"><?php echo ah($dl['title'] ?: 'Document supprime #' . $dl['content_id']); ?> <span class="badge text-bg-primary"><?php echo (int) $dl['downloads']; ?></span></li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div></div>
</div>

<div class="row g-4 mb-4">
    <?php $sessTotal = max(1, (int) ($summary['sessions'] ?? 0)); ?>
    <div class="col-md-4"><div class="panel-card p-4 h-100"><h5 class="mb-3">Appareils</h5><?php stats_share_list($devices, $sessTotal); ?></div></div>
    <div class="col-md-4"><div class="panel-card p-4 h-100"><h5 class="mb-3">Navigateurs</h5><?php stats_share_list($browsers, $sessTotal); ?></div></div>
    <div class="col-md-4"><div class="panel-card p-4 h-100"><h5 class="mb-3">Systemes</h5><?php stats_share_list($systems, $sessTotal); ?></div></div>
</div>

<div class="panel-card p-4 mb-4">
    <h5 class="mb-3">Heures de frequentation</h5>
    <div style="height:180px"><canvas id="hourChart"></canvas></div>
</div>

<div class="panel-card p-4" id="sessions">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">Sessions recentes</h5>
        <span class="badge text-bg-primary"><?php echo $totalSessions; ?> session(s)</span>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Debut</th><th>Page d'entree</th><th class="text-end">Pages</th><th class="text-end">Duree</th><th>Provenance</th><th>Appareil</th><th></th></tr></thead>
        <tbody>
        <?php if (!$sessions): ?><tr><td colspan="7" class="text-muted">Aucune session sur la periode.</td></tr><?php endif; ?>
        <?php foreach ($sessions as $s): ?>
            <tr>
                <td class="small text-nowrap"><?php echo ah(admin_date($s['started_at'])); ?></td>
                <td class="small"><?php echo ah($s['entry_path']); ?></td>
                <td class="text-end fw-bold"><?php echo (int) $s['pages']; ?></td>
                <td class="text-end small text-nowrap"><?php echo ah(admin_duration($s['duration'])); ?></td>
                <td class="small"><?php echo ah($s['referrer_host'] ?: 'Direct'); ?></td>
                <td class="small text-nowrap"><?php echo ah(ucfirst($s['device'])); ?> · <?php echo ah($s['browser']); ?></td>
                <td><a class="btn btn-sm btn-outline-primary" href="?period=<?php echo ah($period); ?>&session=<?php echo ah($s['session_id']); ?>">Parcours</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if ($pageCount > 1): ?>
        <nav class="mt-3"><ul class="pagination pagination-sm mb-0 flex-wrap">
            <?php for ($i = 1; $i <= $pageCount; $i++): ?>
                <li class="page-item <?php echo $i === $pageNo ? 'active' : ''; ?>"><a class="page-link" href="?period=<?php echo ah($period); ?>&p=<?php echo $i; ?>#sessions"><?php echo $i; ?></a></li>
            <?php endfor; ?>
        </ul></nav>
    <?php endif; ?>
</div>

<?php
if ($period === 'today') {
    $labels = array_map(fn($h) => sprintf('%02dh', $h), range(0, 23));
    $series = ['Pages vues' => array_values($hourly)];
} else {
    $labels = array_map(fn($d) => date('d/m', strtotime($d['d'])), $daily);
    $series = [
        'Sessions' => array_column($daily, 'sessions'),
        'Visiteurs' => array_column($daily, 'visitors'),
        'Pages vues' => array_column($daily, 'pageviews'),
    ];
}
$chartData = json_encode(['labels' => $labels, 'series' => $series, 'hours' => array_values($hourly)], JSON_UNESCAPED_UNICODE);

admin_page_end(<<<HTML
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') return;
    const data = {$chartData};
    const colors = ['#0d6efd', '#20c997', '#f4a100'];
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: data.labels,
            datasets: Object.keys(data.series).map((name, i) => ({
                label: name, data: data.series[name], borderColor: colors[i], backgroundColor: colors[i] + '22',
                fill: i === 0, tension: 0.3, pointRadius: data.labels.length > 40 ? 0 : 3
            }))
        },
        options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
    new Chart(document.getElementById('hourChart'), {
        type: 'bar',
        data: { labels: Array.from({length: 24}, (_, h) => String(h).padStart(2, '0') + 'h'), datasets: [{ label: 'Pages vues', data: data.hours, backgroundColor: '#0d6efd99' }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();
</script>
HTML);
