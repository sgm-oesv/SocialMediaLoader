<?php
declare(strict_types=1);
// Cron-Endpunkt: aktualisiert alle Feeds, deren Cache abgelaufen ist.
// Web:  curl "https://feed.example.com/cron.php?key=DEIN_KEY"   (z. B. alle 15 Min. per Server-Cron)
// CLI:  php public/cron.php   (Key kommt dann aus config.php / DB-Einstellungen)
require dirname(__DIR__) . '/src/bootstrap.php';

use SMF\Db;
use SMF\FeedService;
use SMF\Settings;

$key = PHP_SAPI === 'cli'
    ? (string)(smf_config()['cron_key'] ?? '')
    : (string)($_GET['key'] ?? '');

$expected = Settings::cronKey();
if ($expected === '' || !hash_equals($expected, $key)) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"unauthorized"}';
    exit;
}

header('Content-Type: application/json; charset=utf-8');
if (!Db::tableExists('feeds')) {
    echo '{"ok":false,"error":"not installed"}';
    exit;
}
echo json_encode(['ok' => true] + FeedService::refreshStale(), JSON_UNESCAPED_UNICODE);
