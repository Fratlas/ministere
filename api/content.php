<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/models/ContentItem.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Limite dediee a l'API (en plus de la limite globale).
if (Security::hit('api:' . Security::clientIp(), 60) > 60) {
    http_response_code(429);
    header('Retry-After: 60');
    echo json_encode(['error' => 'Too many requests']);
    exit;
}

$type = (string) ($_GET['type'] ?? '');

$allowedTypes = ['article', 'document', 'realisation', 'realisation_dgda', 'realisation_dgrad', 'realisation_autre'];
if (!in_array($type, $allowedTypes, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid content type']);
    exit;
}

$limit = isset($_GET['limit']) ? Security::int($_GET['limit'], 1, 50) : 50;

$model = new ContentItem();
$items = array_slice($model->getAllByType($type), 0, $limit);

// Champs publics uniquement.
$public = ['id', 'content_type', 'section_key', 'badge_text', 'title', 'description', 'image_url',
    'link_url', 'meta_text', 'icon_class', 'file_url', 'display_order', 'created_at', 'updated_at'];
$items = array_map(static function ($item) use ($public) {
    return array_intersect_key($item, array_flip($public));
}, $items);

$body = json_encode(['type' => $type, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$etag = '"' . hash('xxh3', $body) . '"';

header('Cache-Control: public, max-age=60, stale-while-revalidate=300');
header('ETag: ' . $etag);

if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

echo $body;
