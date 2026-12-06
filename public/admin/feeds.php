<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\Db;
use SMF\FeedService;
use SMF\Util;

Auth::requireLogin(); // vor jeglicher Ausgabe, damit POST-Redirects (302) funktionieren
$pdo = Db::pdo();
$labels = FeedService::networkLabels();
$hints = FeedService::identifierHints();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check($_POST['csrf'] ?? null);
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'add') {
        $network = (string)($_POST['network'] ?? '');
        $label = trim((string)($_POST['label'] ?? ''));
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        if (!in_array($network, FeedService::networks(), true)) {
            AdminPage::flash('err', 'Unbekanntes Netzwerk.');
        } elseif ($identifier === '') {
            AdminPage::flash('err', 'Kennung darf nicht leer sein.');
        } else {
            if ($label === '') {
                $label = ($labels[$network] ?? $network) . ' – ' . $identifier;
            }
            try {
                $st = $pdo->prepare('INSERT INTO feeds (network, label, identifier, enabled, sort_order) VALUES (?, ?, ?, 1, 0)');
                $st->execute([$network, mb_substr($label, 0, 128), mb_substr($identifier, 0, 255)]);
                AdminPage::flash('ok', "Feed „$label“ angelegt — wird beim nächsten Refresh geladen.");
            } catch (\PDOException $e) {
                AdminPage::flash('err', 'Konnte nicht angelegt werden (evtl. schon vorhanden): ' . $e->getMessage());
            }
        }
    } elseif ($action === 'toggle' && $id) {
        $pdo->prepare('UPDATE feeds SET enabled = 1 - enabled WHERE id = ?')->execute([$id]);
        AdminPage::flash('ok', 'Status geändert.');
    } elseif ($action === 'delete' && $id) {
        $pdo->prepare('DELETE FROM feeds WHERE id = ?')->execute([$id]); // items via ON DELETE CASCADE
        AdminPage::flash('ok', 'Feed gelöscht (Beiträge mit entfernt).');
    } elseif ($action === 'refresh' && $id) {
        $r = FeedService::refreshFeed($id);
        AdminPage::flash($r['ok'] ? 'ok' : 'err',
            $r['ok'] ? "Feed aktualisiert: {$r['count']} Beiträge." : 'Fehler: ' . ($r['error'] ?? '?'));
    }
    header('Location: feeds.php');
    exit;
}

AdminPage::header('Feeds', 'feeds.php');
$feeds = $pdo->query('SELECT * FROM feeds ORDER BY sort_order, id')->fetchAll();
?>
<h2>Feed hinzufügen</h2>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="add">
    <label for="network">Netzwerk</label>
    <select id="network" name="network">
        <?php foreach (FeedService::networks() as $n): ?>
        <option value="<?= Util::e($n) ?>"><?= Util::e($labels[$n]) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="identifier">Kennung / Profil <span class="muted" id="hint"></span></label>
    <input id="identifier" type="text" name="identifier" required placeholder="z. B. UC…">
    <label for="label">Label (optional, wird in der Übersicht angezeigt)</label>
    <input id="label" type="text" name="label" maxlength="128">
    <button type="submit">Hinzufügen</button>
</form>
</div>
<script>
var HINTS = <?= json_encode($hints, JSON_UNESCAPED_UNICODE) ?>;
var sel = document.getElementById('network'), hint = document.getElementById('hint');
function upd(){ hint.textContent = '— ' + (HINTS[sel.value] || ''); }
sel.addEventListener('change', upd); upd();
</script>

<h2>Vorhandene Feeds</h2>
<table>
<tr><th>Netzwerk</th><th>Label</th><th>Kennung</th><th>Status</th><th>Letzter Refresh</th><th>Fehler</th><th>Aktionen</th></tr>
<?php foreach ($feeds as $f): ?>
<tr>
    <td class="net-<?= Util::e($f['network']) ?>"><strong><?= Util::e($labels[$f['network']] ?? $f['network']) ?></strong></td>
    <td><?= Util::e($f['label']) ?></td>
    <td><code><?= Util::e($f['identifier']) ?></code></td>
    <td><?= (int)$f['enabled'] ? '<span class="ok-text">aktiv</span>' : '<span class="muted">inaktiv</span>' ?></td>
    <td class="muted"><?= Util::e($f['last_fetch'] ?? '—') ?></td>
    <td class="err-text"><?= $f['last_error'] ? Util::e(Util::truncate((string)$f['last_error'], 100)) : '' ?></td>
    <td>
        <form class="inline" method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="refresh"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn small ghost" type="submit">↻</button></form>
        <form class="inline" method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn small ghost" type="submit"><?= (int)$f['enabled'] ? 'deaktivieren' : 'aktivieren' ?></button></form>
        <form class="inline" method="post" onsubmit="return confirm('Feed wirklich löschen? Beiträge werden mit entfernt.')"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn small danger" type="submit">löschen</button></form>
    </td>
</tr>
<?php endforeach; ?>
<?php if (!$feeds): ?><tr><td colspan="7" class="muted">Noch keine Feeds.</td></tr><?php endif; ?>
</table>
<?php AdminPage::footer(); ?>
