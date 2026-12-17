<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\Db;
use SMF\Settings;
use SMF\Util;

Auth::requireLogin(); // vor jeglicher Ausgabe, damit POST-Redirects (302) funktionieren
$pdo = Db::pdo();
$base = Settings::baseUrl();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check($_POST['csrf'] ?? null);
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $name = trim((string)($_POST['name'] ?? '')) ?: 'Feed';
        $feedsSel = $_POST['feeds'] ?? ['all'];
        if ($feedsSel === ['all'] || in_array('all', (array)$feedsSel, true)) {
            $feedsJson = ['all'];
        } else {
            $feedsJson = array_values(array_map('intval', (array)$feedsSel));
        }
        $layout = in_array($_POST['layout'] ?? '', ['list', 'grid', 'carousel'], true) ? $_POST['layout'] : 'list';
        $theme = in_array($_POST['theme'] ?? '', ['light', 'dark'], true) ? $_POST['theme'] : 'light';
        $limit = max(1, min(50, (int)($_POST['items_per_page'] ?? 10)));
        $maxW = max(0, min(2000, (int)($_POST['max_width'] ?? 1500))); // 0 = unbegrenzt
        $align = in_array($_POST['align'] ?? 'left', ['left', 'center', 'right'], true) ? $_POST['align'] : 'left';
        $showAvatar = isset($_POST['show_avatar']) ? 1 : 0;
        $showImages = isset($_POST['show_images']) ? 1 : 0;
        $showLikes = isset($_POST['show_likes']) ? 1 : 0;
        $showNetwork = isset($_POST['show_network']) ? 1 : 0;
        if ($id) {
            $st = $pdo->prepare('UPDATE widgets SET name=?, feeds_json=?, layout=?, theme=?, items_per_page=?, show_avatar=?, show_images=?, show_likes=?, show_network=? WHERE id=?');
            $st->execute([mb_substr($name,0,128), json_encode($feedsJson), $layout, $theme, $limit, $showAvatar, $showImages, $showLikes, $showNetwork, $id]);
            AdminPage::flash('ok', 'Widget gespeichert.');
        } else {
            $st = $pdo->prepare('INSERT INTO widgets (name, token, feeds_json, layout, theme, items_per_page, show_avatar, show_images, show_likes, show_network, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([mb_substr($name,0,128), bin2hex(random_bytes(32)), json_encode($feedsJson), $layout, $theme, $limit, $showAvatar, $showImages, $showLikes, $showNetwork, date('Y-m-d H:i:s')]);
            $id = (int)$pdo->lastInsertId();
            AdminPage::flash('ok', 'Widget angelegt.');
        }
        Settings::setWidgetOpts($id, $maxW, $align);
    } elseif ($action === 'regen' && $id) {
        $pdo->prepare('UPDATE widgets SET token = ? WHERE id = ?')->execute([bin2hex(random_bytes(32)), $id]);
        AdminPage::flash('ok', 'Neuer Token vergeben — alte Embeds aktualisieren!');
    } elseif ($action === 'delete' && $id) {
        $pdo->prepare('DELETE FROM widgets WHERE id = ?')->execute([$id]);
        AdminPage::flash('ok', 'Widget gelöscht.');
    }
    header('Location: widgets.php');
    exit;
}

AdminPage::header('Widgets', 'widgets.php');
$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM widgets WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$widgets = $pdo->query('SELECT * FROM widgets ORDER BY id')->fetchAll();
$feeds = $pdo->query('SELECT id, network, label, enabled FROM feeds ORDER BY sort_order, id')->fetchAll();
$editFeeds = $edit ? json_decode((string)$edit['feeds_json'], true) : ['all'];
?>
<h2><?= $edit ? 'Widget bearbeiten: ' . Util::e($edit['name']) : 'Widget anlegen' ?></h2>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">
    <label for="name">Name</label>
    <input id="name" type="text" name="name" maxlength="128" value="<?= Util::e($edit['name'] ?? '') ?>" required>
    <label>Feeds</label>
    <label style="font-weight:400"><input type="checkbox" name="feeds[]" value="all" <?= $editFeeds === ['all'] ? 'checked' : '' ?>> alle aktiven Feeds</label>
    <?php foreach ($feeds as $f): ?>
    <label style="font-weight:400"><input type="checkbox" name="feeds[]" value="<?= (int)$f['id'] ?>" <?= in_array((int)$f['id'], (array)$editFeeds, true) ? 'checked' : '' ?>> <?= Util::e($f['label']) ?> <?= (int)$f['enabled'] ? '' : '<span class="muted">(inaktiv)</span>' ?></label>
    <?php endforeach; ?>
    <label for="layout">Layout</label>
    <select id="layout" name="layout">
        <?php foreach (['list' => 'Liste', 'grid' => 'Raster', 'carousel' => 'Karussell'] as $v => $l): ?>
        <option value="<?= $v ?>" <?= ($edit['layout'] ?? 'list') === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
    </select>
    <label for="theme">Theme</label>
    <select id="theme" name="theme">
        <option value="light" <?= ($edit['theme'] ?? 'light') === 'light' ? 'selected' : '' ?>>hell</option>
        <option value="dark" <?= ($edit['theme'] ?? '') === 'dark' ? 'selected' : '' ?>>dunkel</option>
    </select>
    <label for="ipp">Beiträge pro Ausgabe (1–50)</label>
    <?php $initDef = Settings::display()['initial_items']; $wopts = Settings::widgetOpts($edit ? (int)$edit['id'] : 0); ?>
    <input id="ipp" type="number" name="items_per_page" min="1" max="50" value="<?= (int)($edit['items_per_page'] ?? ($initDef > 0 ? $initDef : 10)) ?>">
    <label for="maxw">Maximale Breite (px, 0 = unbegrenzt)</label>
    <input id="maxw" type="number" name="max_width" min="0" max="2000" value="<?= $wopts['max_width'] ?>">
    <label for="align">Ausrichtung</label>
    <select id="align" name="align">
        <?php foreach (['left' => 'Links', 'center' => 'Zentriert', 'right' => 'Rechts'] as $v => $l): ?>
        <option value="<?= $v ?>" <?= $wopts['align'] === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
    </select>
    <label style="font-weight:400"><input type="checkbox" name="show_avatar" <?= ($edit['show_avatar'] ?? 1) ? 'checked' : '' ?>> Avatare anzeigen</label>
    <label style="font-weight:400"><input type="checkbox" name="show_images" <?= ($edit['show_images'] ?? 1) ? 'checked' : '' ?>> Bilder anzeigen</label>
    <label style="font-weight:400"><input type="checkbox" name="show_likes" <?= ($edit['show_likes'] ?? 1) ? 'checked' : '' ?>> Likes anzeigen</label>
    <label style="font-weight:400"><input type="checkbox" name="show_network" <?= ($edit['show_network'] ?? 1) ? 'checked' : '' ?>> Netzwerk-Badge anzeigen</label>
    <button type="submit"><?= $edit ? 'Speichern' : 'Anlegen' ?></button>
    <?php if ($edit): ?><a class="btn ghost" href="widgets.php">abbrechen</a><?php endif; ?>
</form>
</div>

<h2>Vorhandene Widgets</h2>
<?php foreach ($widgets as $w): ?>
<div class="card">
    <?php $wo = Settings::widgetOpts((int)$w['id']); ?>
    <strong><?= Util::e($w['name']) ?></strong> <span class="muted"><?= Util::e($w['layout']) ?>/<?= Util::e($w['theme']) ?> · <?= (int)$w['items_per_page'] ?> Beiträge · max <?= (int)$wo['max_width'] ?> px · <?= Util::e($wo['align']) ?></span>
    <p class="muted">Token: <code><?= Util::e($w['token']) ?></code></p>
    <h2 style="margin-top:.6rem">JavaScript-Einbettung</h2>
    <pre class="snippet">&lt;div id="smf-<?= (int)$w['id'] ?>"&gt;&lt;/div&gt;
&lt;script src="<?= Util::e($base) ?>/widget.js?token=<?= Util::e($w['token']) ?>" data-target="#smf-<?= (int)$w['id'] ?>" data-layout="<?= Util::e($w['layout']) ?>" data-theme="<?= Util::e($w['theme']) ?>" async&gt;&lt;/script&gt;</pre>
    <p class="muted">JSON-Endpunkt: <code><?= Util::e($base) ?>/feed.php?token=<?= Util::e($w['token']) ?></code></p>
    <form class="inline" method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="regen"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn small ghost" type="submit">Token neu vergeben</button></form>
    <a class="btn small ghost" href="widgets.php?edit=<?= (int)$w['id'] ?>">bearbeiten</a>
    <form class="inline" method="post" onsubmit="return confirm('Widget wirklich löschen?')"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn small danger" type="submit">löschen</button></form>
</div>
<?php endforeach; ?>
<?php if (!$widgets): ?><p class="muted">Noch keine Widgets.</p><?php endif; ?>
<?php AdminPage::footer(); ?>
