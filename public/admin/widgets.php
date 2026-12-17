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
        // Layout/Theme werden nicht mehr in den Widget-Einstellungen gepflegt (steuern die data-*-Attribute
        // im Embed-Snippet); beim Bearbeiten bleiben die gespeicherten Werte erhalten.
        $layout = 'list';
        $theme = 'light';
        if ($id) {
            $cur = $pdo->prepare('SELECT layout, theme FROM widgets WHERE id = ?');
            $cur->execute([$id]);
            $c = $cur->fetch() ?: [];
            $layout = in_array($c['layout'] ?? '', ['list', 'grid', 'carousel'], true) ? $c['layout'] : 'list';
            $theme = in_array($c['theme'] ?? '', ['light', 'dark'], true) ? $c['theme'] : 'light';
        }
        if (in_array($_POST['layout'] ?? '', ['list', 'grid', 'carousel'], true)) { $layout = $_POST['layout']; }
        if (in_array($_POST['theme'] ?? '', ['light', 'dark'], true)) { $theme = $_POST['theme']; }
        $limit = max(1, min(50, (int)($_POST['items_per_page'] ?? 10)));
        $showAvatar = isset($_POST['show_avatar']) ? 1 : 0;
        $showImages = isset($_POST['show_images']) ? 1 : 0;
        $showLikes = isset($_POST['show_likes']) ? 1 : 0;
        $showNetwork = isset($_POST['show_network']) ? 1 : 0;

        // Widget-Einstellungen (Gestaltung / Kanalgewichtung / Newsletter), gruppiert gespeichert
        $bc = strtolower(trim((string)($_POST['button_color'] ?? '')));
        $weights = [];
        $socials = [];
        foreach (FeedService::networks() as $n) {
            $weights[$n] = max(0, min(100, (int)($_POST["weight_$n"] ?? 0)));
            $soc = trim((string)($_POST["soc_$n"] ?? ''));
            if (preg_match('#^https?://#i', $soc)) {
                $socials[$n] = $soc;
            }
        }
        $nlAction = trim((string)($_POST['nl_action'] ?? ''));
        $nlEmail = (string)($_POST['nl_email_name'] ?? 'email');
        $opts = [
            'max_width'    => max(0, min(2000, (int)($_POST['max_width'] ?? 1500))),
            'align'        => in_array($_POST['align'] ?? 'left', ['left', 'center', 'right'], true) ? $_POST['align'] : 'left',
            'button_color' => preg_match('/^#[0-9a-f]{6}$/', $bc) ? $bc : '#00aada',
            'max_columns'  => max(0, min(6, (int)($_POST['max_columns'] ?? 0))),
            'stagger'      => !empty($_POST['stagger']),
            'load_more_batch' => max(1, min(50, (int)($_POST['load_more_batch'] ?? 10))),
            'initial_items' => max(0, min(50, (int)($_POST['initial_items'] ?? 0))), // 0 = „Beiträge pro Ausgabe“
            'social_positions' => preg_replace('/[^0-9,;]/', '', (string)($_POST['social_positions'] ?? '')),
            'weights'      => $weights,
            'socials'      => $socials,
            'newsletter'   => [
                'enabled'      => !empty($_POST['nl_enabled']),
                'action'       => preg_match('#^https?://#i', $nlAction) ? $nlAction : '',
                'title'        => trim((string)($_POST['nl_title'] ?? '')) ?: 'Newsletteranmeldung',
                'email_name'   => preg_match('/^[A-Za-z0-9_\[\]-]+$/', $nlEmail) ? $nlEmail : 'email',
                'hidden'       => (string)($_POST['nl_hidden'] ?? ''),
                'positions'    => preg_replace('/[^0-9,;]/', '', (string)($_POST['nl_positions'] ?? '')),
                'success_text' => trim((string)($_POST['nl_success_text'] ?? '')),
            ],
        ];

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
        Settings::setWidgetOpts($id, $opts);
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
$labels = FeedService::networkLabels();
$o = $edit ? Settings::widgetOpts((int)$edit['id']) : Settings::widgetOpts(0);
$nl = $o['newsletter'];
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

    <h3>Gestaltung</h3>
    <p class="muted">Layout &amp; Theme steuerst du über die data-Attribute im Embed-Snippet (data-layout / data-theme) — hier nicht mehr einstellbar.</p>
    <label for="ipp">Beiträge pro Ausgabe (1–50)</label>
    <input id="ipp" type="number" name="items_per_page" min="1" max="50" value="<?= (int)($edit['items_per_page'] ?? 10) ?>">
    <label for="init">Initial angezeigte Posts (0 = wie „Beiträge pro Ausgabe“, 1–50)</label>
    <input id="init" type="number" name="initial_items" min="0" max="50" value="<?= (int)$o['initial_items'] ?>">
    <label for="maxw">Maximale Breite (px, 0 = unbegrenzt)</label>
    <input id="maxw" type="number" name="max_width" min="0" max="2000" value="<?= $o['max_width'] ?>">
    <label for="align">Ausrichtung</label>
    <select id="align" name="align">
        <?php foreach (['left' => 'Links', 'center' => 'Zentriert', 'right' => 'Rechts'] as $v => $l): ?>
        <option value="<?= $v ?>" <?= $o['align'] === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
    </select>
    <label>Maximale Spaltenanzahl im Raster (0 = automatisch)
        <input type="number" name="max_columns" min="0" max="6" style="width:5rem" value="<?= $o['max_columns'] ?>"></label>
    <label style="font-weight:400"><input type="checkbox" name="stagger" value="1" <?= $o['stagger'] ? 'checked' : '' ?>>
        Posts mit zufälligen Sprüngen beginnen lassen (aus = gerade Oberkante)</label>
    <label>Posts pro Klick auf „X weitere laden“ (1–50)
        <input type="number" name="load_more_batch" min="1" max="50" style="width:5rem" value="<?= $o['load_more'] ?>"></label>
    <label>Button-/Akzentfarbe (Hex)
        <input type="text" name="button_color" maxlength="7" style="width:7rem" value="<?= Util::e($o['button_color']) ?>" placeholder="#00aada"></label>
    <label style="font-weight:400"><input type="checkbox" name="show_avatar" <?= ($edit['show_avatar'] ?? 1) ? 'checked' : '' ?>> Avatare anzeigen</label>
    <label style="font-weight:400"><input type="checkbox" name="show_images" <?= ($edit['show_images'] ?? 1) ? 'checked' : '' ?>> Bilder anzeigen</label>
    <label style="font-weight:400"><input type="checkbox" name="show_likes" <?= ($edit['show_likes'] ?? 1) ? 'checked' : '' ?>> Likes anzeigen</label>
    <label style="font-weight:400"><input type="checkbox" name="show_network" <?= ($edit['show_network'] ?? 1) ? 'checked' : '' ?>> Netzwerk-Badge anzeigen</label>

    <h3>Kanalgewichtung &amp; Social-Links</h3>
    <p class="muted">Gewicht in % (0–100) pro Kanal — jeder Kanal mit Beiträgen bekommt mind. 1 Post, Rest nach %. Social-Media-Link pro Kanal (für „Folge uns …“-Karte und Kanal-Icon in den Karten; leer = entfernt).</p>
    <label>Positionen der „Folge uns …“-Karte (komma-separiert, z. B. „2, 5“; 1 = erste Stelle, 0 = letzte Stelle; leer = 2. Stelle + vor-vorletzte Stelle)
        <input type="text" name="social_positions" style="width:8rem" placeholder="2, 5"
            value="<?= Util::e(implode(',', $o['social_positions'])) ?>"></label>
    <table>
    <tr><th>Kanal</th><th>Gewicht (%)</th><th>Social-Media-Link</th></tr>
    <?php foreach (FeedService::networks() as $n): ?>
    <tr>
        <td class="net-<?= Util::e($n) ?>"><strong><?= Util::e($labels[$n]) ?></strong></td>
        <td><input type="number" name="weight_<?= Util::e($n) ?>" min="0" max="100" style="width:5rem" value="<?= (int)($o['weights'][$n] ?? 0) ?>"></td>
        <td><input type="url" name="soc_<?= Util::e($n) ?>" placeholder="https://…" style="width:16rem" value="<?= Util::e((string)array_column($o['socials'], 'url', 'network')[$n] ?? '') ?>"></td>
    </tr>
    <?php endforeach; ?>
    </table>

    <h3>Newsletter im Widget</h3>
    <label style="font-weight:400"><input type="checkbox" name="nl_enabled" value="1" <?= $nl['enabled'] ? 'checked' : '' ?>>
        Newsletter-Formular im Widget anzeigen</label>
    <label>Formular-Action (POST-URL, z. B. Mailchimp/TYPO3-Endpoint)
        <input type="url" name="nl_action" placeholder="https://…" value="<?= Util::e($nl['action']) ?>"></label>
    <label>Titel <input type="text" name="nl_title" value="<?= Util::e($nl['title']) ?>"></label>
    <label>E-Mail-Feldname <input type="text" name="nl_email_name" value="<?= Util::e($nl['email_name']) ?>" placeholder="email"></label>
    <label>Positionen der Karte (komma-separiert, z. B. „1, 5“; 0/leer = nur letzte Stelle)
        <input type="text" name="nl_positions" style="width:8rem" placeholder="1, 5"
            value="<?= Util::e(implode(',', $nl['positions'])) ?>"></label>
    <label>Erfolgstext (statt Formular auf der Ergebnisseite — URL enthält „registerForNewsletter“ oder „#newsletterRegistration“)
        <input type="text" name="nl_success_text" style="width:100%" value="<?= Util::e($nl['success_text']) ?>"></label>
    <label>Zusätzliche versteckte Felder (HTML, z. B. cHash/__referrer — Admin-Input, wird 1:1 ins Formular übernommen)
        <textarea name="nl_hidden" rows="4" style="width:100%"><?= Util::e($nl['hidden']) ?></textarea></label>

    <button type="submit"><?= $edit ? 'Speichern' : 'Anlegen' ?></button>
    <?php if ($edit): ?><a class="btn ghost" href="widgets.php">abbrechen</a><?php endif; ?>
</form>
</div>

<h2>Vorhandene Widgets</h2>
<?php foreach ($widgets as $w): $wo = Settings::widgetOpts((int)$w['id']); ?>
<div class="card">
    <strong><?= Util::e($w['name']) ?></strong> <span class="muted"><?= Util::e($w['layout']) ?>/<?= Util::e($w['theme']) ?> · <?= (int)$w['items_per_page'] ?> Beiträge · max <?= (int)$wo['max_width'] ?> px · <?= Util::e($wo['align']) ?> · Farbe <?= Util::e($wo['button_color']) ?></span>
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
