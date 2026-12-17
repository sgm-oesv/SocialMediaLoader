<?php
declare(strict_types=1);
// Globale Einstellungen: nur noch Cache-TTL, base_url, Cron-Key + Netzwerk-Zugangsdaten (Tokens).
// Alle Widget-Einstellungen (Gestaltung, Kanalgewichtung, Newsletter, Social-Links) liegen beim Widget (widgets.php).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\FeedService;
use SMF\Settings;
use SMF\Util;

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check($_POST['csrf'] ?? null);
    $form = (string)($_POST['smf_form'] ?? ''); // 'general' oder 'networks' — verhindert gegenseitiges Überschreiben
    if ($form === '' || $form === 'general') {
        Settings::set('cache_ttl', max(0, (int)($_POST['cache_ttl'] ?? 900)));
        Settings::set('base_url', trim((string)($_POST['base_url'] ?? '')));
        if (trim((string)($_POST['cron_key'] ?? '')) !== '') {
            Settings::set('cron_key', trim((string)$_POST['cron_key']));
        }
    }
    if ($form === '' || $form === 'networks') {
        // Netzwerk-Zugangsdaten: leere Felder behalten den bisherigen Wert.
        foreach (FeedService::networks() as $n) {
            $cfg = FeedService::networkConfig($n);
            foreach (['api_key', 'bearer', 'access_token'] as $field) {
                $val = trim((string)($_POST["net_{$n}_{$field}"] ?? ''));
                if ($val !== '') {
                    $cfg[$field] = $val;
                }
            }
            Settings::set('network.' . $n, $cfg);
        }
    }
    AdminPage::flash('ok', 'Einstellungen gespeichert.');
    header('Location: settings.php');
    exit;
}

AdminPage::header('Einstellungen', 'settings.php');
$labels = FeedService::networkLabels();

function masked(string $v): string
{
    if ($v === '') {
        return '—';
    }
    return mb_substr($v, 0, 6) . '…' . mb_substr($v, -4);
}
?>
<h2>Globale Einstellungen</h2>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <input type="hidden" name="smf_form" value="general">
    <label for="cache_ttl">Cache-TTL (Sekunden) — wie lange Feed-Daten gültig bleiben</label>
    <input id="cache_ttl" type="number" name="cache_ttl" min="0" value="<?= (int)Settings::cacheTtl() ?>">
    <label for="base_url">Basis-URL dieser Installation (für Embed-Snippets)</label>
    <input id="base_url" type="url" name="base_url" value="<?= Util::e(Settings::baseUrl()) ?>" placeholder="https://…">
    <label for="cron_key">Cron-Key (für cron.php?key=…; leer = nicht ändern)</label>
    <input id="cron_key" type="password" name="cron_key" autocomplete="off" placeholder="unverändert">
    <button type="submit">Speichern</button>
</form>
</div>

<h2>Netzwerk-Zugangsdaten</h2>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <input type="hidden" name="smf_form" value="networks">
    <table>
    <tr><th>Netzwerk</th><th>Zugriff</th><th>neu setzen</th></tr>
    <?php
    $fields = [
        'youtube'   => ['api_key' => 'API-Key (nur für @handles nötig)'],
        'vimeo'     => [],
        'twitter'   => ['bearer' => 'Bearer Token (API v2)'],
        'facebook'  => ['access_token' => 'Page Access Token (Graph API)'],
        'instagram' => ['access_token' => 'Access Token (IG Business/Creator)'],
        'linkedin'  => ['access_token' => 'OAuth2 Access Token (r_organization_social)'],
    ];
    foreach (FeedService::networks() as $n):
        $cfg = FeedService::networkConfig($n);
        if (!$fields[$n]): ?>
        <tr><td class="net-<?= Util::e($n) ?>"><strong><?= Util::e($labels[$n]) ?></strong></td><td colspan="2" class="muted">öffentlicher RSS — kein Token nötig</td></tr>
        <?php continue; endif; ?>
        <?php foreach ($fields[$n] as $field => $desc): ?>
        <tr>
            <td class="net-<?= Util::e($n) ?>"><strong><?= Util::e($labels[$n]) ?></strong></td>
            <td><?= Util::e($desc) ?><br><span class="muted">aktuell: <?= Util::e(masked($cfg[$field] ?? '')) ?></span></td>
            <td><input type="password" name="net_<?= Util::e($n) ?>_<?= Util::e($field) ?>" placeholder="neu setzen" autocomplete="off"></td>
        </tr>
        <?php endforeach; ?>
    <?php endforeach; ?>
    </table>
    <p class="muted">Widget-Einstellungen (Gestaltung, Kanalgewichtung, Newsletter, Social-Links) liegen jetzt direkt beim Widget: <a href="widgets.php">Widgets</a>.</p>
    <button type="submit">Speichern</button>
</form>
</div>
<?php AdminPage::footer(); ?>
