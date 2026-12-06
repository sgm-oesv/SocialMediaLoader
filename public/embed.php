<?php
declare(strict_types=1);
// iframe-Ausgabe: komplettes HTML-Dokument, server-gerendert, alles escaped.
require dirname(__DIR__) . '/src/bootstrap.php';

use SMF\Db;
use SMF\FeedService;
use SMF\Widget;

$token = (string)($_GET['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token) || !Db::tableExists('widgets')) {
    http_response_code(404);
    exit('widget not found');
}
$widget = Widget::byToken($token);
if (!$widget) {
    http_response_code(404);
    exit('widget not found');
}

FeedService::refreshStale();

$layout = (string)($_GET['layout'] ?? $widget['layout']);
$theme  = (string)($_GET['theme'] ?? $widget['theme']);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=60');
echo Widget::renderDoc($widget, $layout, $theme);
