<?php
declare(strict_types=1);
// JSON/JSONP-Endpunkt für widget.js. Öffentlich, nur über Widget-Token erreichbar.
require dirname(__DIR__) . '/src/bootstrap.php';

use SMF\Db;
use SMF\FeedService;
use SMF\Widget;

header('Access-Control-Allow-Origin: *');

$token = (string)($_GET['token'] ?? '');
$notFound = static function (): void {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"widget not found"}';
    exit;
};

if (!preg_match('/^[a-f0-9]{64}$/', $token) || !Db::tableExists('widgets')) {
    $notFound();
}
$widget = Widget::byToken($token);
if (!$widget) {
    $notFound();
}

FeedService::refreshStale(); // abgelaufene Feeds opportunistisch aktualisieren

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : null;
$start = max(0, (int)($_GET['start'] ?? 0)); // Offset für „Weitere laden …“
$batch = max(0, (int)($_GET['batch'] ?? 0)); // Klick-Nummer: ungerade = Social-Karte, gerade = Newsletter-Karte
$payload = Widget::payload($widget, $limit, $start, $batch);
header('Cache-Control: public, max-age=60');

$cb = (string)($_GET['callback'] ?? '');
if ($cb !== '' && preg_match('/^[A-Za-z_$][A-Za-z0-9_$.]*$/', $cb)) {
    header('Content-Type: application/javascript; charset=utf-8');
    echo $cb . '(' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ');';
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
