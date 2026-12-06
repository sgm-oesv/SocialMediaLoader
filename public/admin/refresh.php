<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\FeedService;

Auth::requireLogin(); // vor jeglicher Ausgabe, damit der Redirect (302) funktioniert
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check($_POST['csrf'] ?? null);
    $results = FeedService::refreshAll();
    $ok = count(array_filter($results, static fn($r) => $r['ok']));
    AdminPage::flash('ok', "Aktualisiert: $ok/" . count($results) . ' Feeds ohne Fehler.');
    header('Location: index.php');
    exit;
}
header('Location: index.php');
exit;
