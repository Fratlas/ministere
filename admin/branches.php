<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/models/Branch.php';
require_once __DIR__ . '/_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

function bh($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

$branchModel = new Branch();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['form_mode'] ?? 'create';

    if ($mode === 'delete') {
        $target = $branchModel->findById((int) ($_POST['id'] ?? 0));
        if ($target && ($_POST['confirm_code'] ?? '') === $target['slug']) {
            $branchModel->delete((int) $target['id']);
            AdminLog::record('branche', $target['code'], 'Suppression de la branche et de ses realisations');
            $message = 'Branche "' . $target['code'] . '" et ses realisations supprimees.';
        } else {
            $error = 'Suppression annulee : recopiez exactement le code de la branche pour confirmer.';
        }
    } else {
        $id = $mode === 'edit' ? (int) ($_POST['id'] ?? 0) : null;
        [$ok, $msg, $savedId] = $branchModel->save($_POST, $id);
        if ($ok) {
            AdminLog::record('branche', trim((string) ($_POST['code'] ?? '')), $id ? 'Modification' : 'Creation');
            $message = $msg;
            if (!$id && $savedId) {
                $created = $branchModel->findById($savedId);
                $message .= ' Ajoutez maintenant ses realisations dans la section "Realisations ' . $created['code'] . '".';
            }
        } else {
            $error = $msg;
        }
    }
}

$branches = $branchModel->all(false);
$editBranch = isset($_GET['edit']) ? $branchModel->findById((int) $_GET['edit']) : null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Branches - Administration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { font-family: Arial, sans-serif; background: #f4f7fb; }
        .sidebar { min-height: 100vh; background: linear-gradient(180deg, #003a76 0%, #00254d 100%); color: #fff; }
        .sidebar a { color: rgba(255,255,255,0.9); text-decoration: none; display: block; padding: 10px 0; }
        .sidebar a.active, .sidebar a:hover { color: #fff; font-weight: 700; }
        .content-shell { padding: 28px; }
        .panel-card { background: #fff; border-radius: 14px; box-shadow: 0 10px 30px rgba(0,0,0,0.06); }
        .color-dot { display: inline-block; width: 16px; height: 16px; border-radius: 50%; vertical-align: middle; border: 1px solid rgba(0,0,0,.1); }
        .form-label { font-weight: 700; }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <div class="col-lg-3 col-xl-2 sidebar p-4">
            <h4 class="mb-4">Admin</h4>
            <a href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="content.php?section=articles"><i class="bi bi-file-earmark-text"></i> Articles</a>
            <a href="content.php?section=documents"><i class="bi bi-file-earmark-pdf"></i> Documents</a>
            <a class="active" href="branches.php"><i class="bi bi-diagram-3"></i> Branches</a>
            <?php echo admin_extra_nav_links(); ?>
            <a href="diagnostic.php"><i class="bi bi-activity"></i> Diagnostic</a>
            <hr class="border-light opacity-25">
            <a href="index.php?logout"><i class="bi bi-box-arrow-right"></i> Deconnexion</a>
        </div>

        <div class="col-lg-9 col-xl-10 content-shell">
            <h2 class="mb-1">Branches (regies et directions)</h2>
            <p class="text-muted">Chaque branche a sa page publique de realisations, son lien dans le menu « Réalisations » et le pied de page, et sa section dans l'administration.</p>

            <?php if ($message): ?><div class="alert alert-success"><?php echo bh($message); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger"><?php echo bh($error); ?></div><?php endif; ?>
            <?php if (!$branchModel->isAvailable()): ?><div class="alert alert-danger">Base de donnees indisponible.</div><?php endif; ?>

            <div class="row g-4">
                <div class="col-12 col-xl-7">
                    <div class="panel-card p-4 mb-4">
                        <h4 class="mb-3">Branches integrees</h4>
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th>Sigle</th><th>Nom</th><th>Realisations</th><th>Actions</th></tr></thead>
                            <tbody>
                            <?php foreach (Branch::BUILTIN as $b): ?>
                                <tr>
                                    <td class="fw-bold"><?php echo bh($b['code']); ?></td>
                                    <td class="small"><?php echo bh($b['name']); ?></td>
                                    <td><?php echo $branchModel->countBuiltinItems($b['section']); ?></td>
                                    <td class="text-nowrap">
                                        <a class="btn btn-sm btn-primary" href="content.php?section=<?php echo bh($b['section']); ?>" title="Gerer les realisations"><i class="bi bi-list-ul"></i></a>
                                        <a class="btn btn-sm btn-info" href="<?php echo bh($b['url']); ?>" target="_blank" title="Voir la page publique"><i class="bi bi-box-arrow-up-right"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="panel-card p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4 class="mb-0">Branches ajoutees</h4>
                            <span class="badge text-bg-primary"><?php echo count($branches); ?></span>
                        </div>
                        <?php if (!$branches): ?>
                            <p class="text-muted mb-0">Aucune branche ajoutee. Utilisez le formulaire pour en creer une (ex : DGTCP, BCC, DGPPB...).</p>
                        <?php else: ?>
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th>Sigle</th><th>Nom</th><th>Statut</th><th>Realisations</th><th>Actions</th></tr></thead>
                            <tbody>
                            <?php foreach ($branches as $b): ?>
                                <tr>
                                    <td class="fw-bold"><span class="color-dot me-1" style="background: <?php echo bh($b['color']); ?>"></span><?php echo bh($b['code']); ?></td>
                                    <td class="small"><?php echo bh($b['name']); ?></td>
                                    <td><?php echo (int) $b['is_active'] === 1 ? '<span class="badge text-bg-success">Publiee</span>' : '<span class="badge text-bg-secondary">Masquee</span>'; ?></td>
                                    <td><?php echo $branchModel->countItems($b['slug']); ?></td>
                                    <td class="text-nowrap">
                                        <a class="btn btn-sm btn-primary" href="content.php?section=branche_<?php echo bh($b['slug']); ?>" title="Gerer les realisations"><i class="bi bi-list-ul"></i></a>
                                        <a class="btn btn-sm btn-info" href="<?php echo bh(Branch::publicUrl($b)); ?>" target="_blank" title="Voir la page publique"><i class="bi bi-box-arrow-up-right"></i></a>
                                        <a class="btn btn-sm btn-warning" href="branches.php?edit=<?php echo (int) $b['id']; ?>" title="Modifier"><i class="bi bi-pencil"></i></a>
                                        <a class="btn btn-sm btn-danger" href="branches.php?delete=<?php echo (int) $b['id']; ?>#delete" title="Supprimer"><i class="bi bi-trash"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <?php $deleteBranch = isset($_GET['delete']) ? $branchModel->findById((int) $_GET['delete']) : null; ?>
                    <?php if ($deleteBranch): ?>
                        <div class="panel-card p-4 mt-4 border border-danger" id="delete">
                            <h5 class="text-danger">Supprimer la branche <?php echo bh($deleteBranch['code']); ?></h5>
                            <p class="small mb-2">Cette action supprime aussi ses <strong><?php echo $branchModel->countItems($deleteBranch['slug']); ?> realisation(s)</strong> et sa page publique. Elle est definitive.</p>
                            <form method="POST" class="d-flex gap-2 flex-wrap align-items-end">
                                <input type="hidden" name="form_mode" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $deleteBranch['id']; ?>">
                                <div>
                                    <label class="form-label small">Recopiez <code><?php echo bh($deleteBranch['slug']); ?></code> pour confirmer</label>
                                    <input type="text" name="confirm_code" class="form-control form-control-sm" autocomplete="off" required>
                                </div>
                                <button class="btn btn-danger btn-sm" type="submit">Supprimer definitivement</button>
                                <a class="btn btn-secondary btn-sm" href="branches.php">Annuler</a>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-xl-5">
                    <div class="panel-card p-4">
                        <h4 class="mb-3"><?php echo $editBranch ? 'Modifier la branche' : 'Ajouter une branche'; ?></h4>
                        <form method="POST">
                            <input type="hidden" name="form_mode" value="<?php echo $editBranch ? 'edit' : 'create'; ?>">
                            <input type="hidden" name="id" value="<?php echo (int) ($editBranch['id'] ?? 0); ?>">

                            <div class="mb-3">
                                <label class="form-label">Sigle</label>
                                <input type="text" name="code" class="form-control" required maxlength="40" value="<?php echo bh($editBranch['code'] ?? ''); ?>" placeholder="Ex : DGTCP">
                                <?php if ($editBranch): ?>
                                    <small class="text-muted">Adresse de la page : <code><?php echo bh(Branch::publicUrl($editBranch)); ?></code> (ne change pas)</small>
                                <?php else: ?>
                                    <small class="text-muted">La page publique sera <code>/realisations/&lt;sigle&gt;</code>.</small>
                                <?php endif; ?>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Nom complet</label>
                                <input type="text" name="name" class="form-control" required maxlength="255" value="<?php echo bh($editBranch['name'] ?? ''); ?>" placeholder="Ex : Direction Générale du Trésor et de la Comptabilité Publique">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Texte d'introduction (optionnel)</label>
                                <textarea name="description" class="form-control" rows="3"><?php echo bh($editBranch['description'] ?? ''); ?></textarea>
                            </div>

                            <div class="row">
                                <div class="col-6 mb-3">
                                    <label class="form-label">Couleur des cartes</label>
                                    <input type="color" name="color" class="form-control form-control-color w-100" value="<?php echo bh($editBranch['color'] ?? '#0d8ddd'); ?>">
                                </div>
                                <div class="col-6 mb-3">
                                    <label class="form-label">Ordre</label>
                                    <input type="number" name="display_order" class="form-control" value="<?php echo (int) ($editBranch['display_order'] ?? 0); ?>">
                                </div>
                            </div>

                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="is_active" id="branch_active" <?php echo (!$editBranch || (int) $editBranch['is_active'] === 1) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="branch_active">Publier (visible dans le menu et sur le site)</label>
                            </div>

                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary"><?php echo $editBranch ? 'Mettre a jour' : 'Creer la branche'; ?></button>
                                <?php if ($editBranch): ?><a class="btn btn-secondary" href="branches.php">Annuler</a><?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
