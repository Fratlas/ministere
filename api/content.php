<?php
require_once __DIR__ . '/../app/models/ContentItem.php';

header('Content-Type: application/json; charset=utf-8');

$type = $_GET['type'] ?? '';

$allowedTypes = ['article', 'document', 'realisation', 'realisation_dgda', 'realisation_dgrad', 'realisation_autre'];
$isBranchType = false;
if (!in_array($type, $allowedTypes, true) && str_starts_with($type, 'rb_')) {
    require_once __DIR__ . '/../app/models/Branch.php';
    $isBranchType = (new Branch())->findByContentType($type) !== null;
}
if (!in_array($type, $allowedTypes, true) && !$isBranchType) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid content type']);
    exit;
}

$limit = isset($_GET['limit']) ? max(1, (int) $_GET['limit']) : null;

$model = new ContentItem();
$items = $model->getAllByType($type);

if ($limit !== null) {
    $items = array_slice($items, 0, $limit);
}

echo json_encode([
    'type' => $type,
    'items' => $items
], JSON_UNESCAPED_UNICODE);
?>
