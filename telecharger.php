<?php
// Telechargement d'un document publie : compte le telechargement puis redirige vers le fichier
require_once __DIR__ . '/app/models/ContentItem.php';
require_once __DIR__ . '/app/models/Analytics.php';

$id = (int) ($_GET['id'] ?? 0);
$item = $id > 0 ? (new ContentItem())->getById($id) : null;

if (!$item || ($item['content_type'] ?? '') !== 'document' || (int) ($item['is_active'] ?? 0) !== 1 || empty($item['file_url'])) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Document introuvable</title><p style="font-family:sans-serif;text-align:center;margin-top:15vh">Ce document n\'est pas disponible. <a href="/documents">Retour aux documents</a></p>';
    exit;
}

(new Analytics())->trackDownload($id);

$url = (string) $item['file_url'];
if (!preg_match('#^https?://#i', $url)) {
    $url = '/' . ltrim($url, '/');
}
header('Cache-Control: no-store');
header('Location: ' . $url, true, 302);
exit;
