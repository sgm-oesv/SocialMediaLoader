<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\Db;
use SMF\FeedService;
use SMF\Settings;
use SMF\Util;

Auth::requireLogin();
$pdo = Db::pdo();
$feedCount = (int)$pdo->query('SELECT COUNT(*) FROM feeds')->fetchColumn();
$itemCount = (int)$pdo->query('SELECT COUNT(*) FROM items')->fetchColumn();
$widgetCount = (int)$pdo->query('SELECT COUNT(*) FROM widgets')->fetchColumn();
$feeds = $pdo->query('SELECT * FROM feeds ORDER BY sort_order, id')->fetchAll();
$widgets = $pdo->query('SELECT id, name, token, layout, theme FROM widgets ORDER BY id')->fetchAll();
$base = Settings::baseUrl();
$labels = FeedService::networkLabels();

AdminPage::header('Dashboard', 'index.php');
?>
<div class="stats">
    <div class="stat"><b><?= $feedCount ?></b>Feeds</div>
    <div class="stat"><b><?= $itemCount ?></b>Beiträge (Cache)</div>
    <div class="stat"><b><?= $widgetCount ?></b>Widgets</div>
</div>

<h2>Feeds</h2>
<form class="inline" method="post" action="refresh.php">
    <?= Csrf::field() ?>
    <button type="submit">Alle Feeds jetzt aktualisieren</button>
    <span class="muted">Cache-TTL: <?= Settings::cacheTtl() ?> s · Cron: <code><?= Util::e($base) ?>/cron.php?key=…</code></span>
</form>
<table>
<tr><th>Netzwerk</th><th>Label</th><th>Kennung</th><th>Status</th><th>Zuletzt</th><th>Fehler</th></tr>
<?php foreach ($feeds as $f): ?>
<tr>
    <td class="net-<?= Util::e($f['network']) ?>"><strong><?= Util::e($labels[$f['network']] ?? $f['network']) ?></strong></td>
    <td><?= Util::e($f['label']) ?></td>
    <td><code><?= Util::e($f['identifier']) ?></code></td>
    <td><?= (int)$f['enabled'] ? '<span class="ok-text">aktiv</span>' : '<span class="muted">inaktiv</span>' ?></td>
    <td class="muted"><?= Util::e($f['last_fetch'] ?? '—') ?></td>
    <td class="err-text"><?= $f['last_error'] ? Util::e(Util::truncate((string)$f['last_error'], 120)) : '' ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$feeds): ?><tr><td colspan="6" class="muted">Noch keine Feeds — unter <a href="feeds.php">Feeds</a> anlegen.</td></tr><?php endif; ?>
</table>

<h2>Widgets (Embeds)</h2>
<table>
<tr><th>Name</th><th>Layout</th><th>Token</th><th>Snippet</th></tr>
<?php foreach ($widgets as $w): ?>
<tr>
    <td><?= Util::e($w['name']) ?></td>
    <td><?= Util::e($w['layout']) ?>/<?= Util::e($w['theme']) ?></td>
    <td><code><?= Util::e(substr((string)$w['token'], 0, 12)) ?>…</code></td>
    <td><a class="btn small ghost" href="widgets.php">anzeigen/bearbeiten</a></td>
</tr>
<?php endforeach; ?>
<?php if (!$widgets): ?><tr><td colspan="4" class="muted">Noch keine Widgets — unter <a href="widgets.php">Widgets</a> anlegen.</td></tr><?php endif; ?>
</table>
<?php AdminPage::footer(); ?>
