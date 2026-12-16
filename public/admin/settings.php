<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\FeedService;
use SMF\Settings;
use SMF\Util;

Auth::requireLogin(); // vor jeglicher Ausgabe, damit POST-Redirects (302) funktionieren

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check($_POST['csrf'] ?? null);
    $form = (string)($_POST['smf_form'] ?? ''); // 'general' oder 'networks' — verhindert gegenseitiges Überschreiben
    if ($form === '' || $form === 'general') {
        Settings::set('cache_ttl', max(0, (int)($_POST['cache_ttl'] ?? 900)));
        Settings::set('base_url', trim((string)($_POST['base_url'] ?? '')));
        if (trim((string)($_POST['cron_key'] ?? '')) !== '') {
            Settings::set('cron_key', trim((string)$_POST['cron_key']));
        }
        // Button-Farbe: nur valides Hex speichern, sonst Default (#00aada)
        $bc = strtolower(trim((string)($_POST['button_color'] ?? '')));
        if (preg_match('/^#[0-9a-f]{6}$/', $bc)) {
            Settings::set('button_color', $bc);
        }
        // Newsletter-Einbindung im Widget
        Settings::set('newsletter_enabled', !empty($_POST['newsletter_enabled']));
        $na = trim((string)($_POST['newsletter_action'] ?? ''));
        Settings::set('newsletter_action', preg_match('#^https?://#i', $na) ? $na : '');
        $nt = trim((string)($_POST['newsletter_title'] ?? ''));
        Settings::set('newsletter_title', $nt !== '' ? $nt : 'Newsletteranmeldung');
        $ne = (string)($_POST['newsletter_email_name'] ?? 'email');
        Settings::set('newsletter_email_name', preg_match('/^[A-Za-z0-9_\[\]-]+$/', $ne) ? $ne : 'email');
        Settings::set('newsletter_hidden', (string)($_POST['newsletter_hidden'] ?? ''));
        // Positionen komma-separiert (z. B. "1,5"); nur Ziffern/Trennzeichen zulassen
        Settings::set('newsletter_positions', preg_replace('/[^0-9,;]/', '', (string)($_POST['newsletter_positions'] ?? '')));
        Settings::set('newsletter_success_text', trim((string)($_POST['newsletter_success_text'] ?? ''))); // leer = Default-Text
        // Widget-Anzeige (global): max. Spalten, Stagger, initial, Load-more-Batch
        Settings::set('max_columns', max(0, min(6, (int)($_POST['max_columns'] ?? 0))));
        Settings::set('stagger', !empty($_POST['stagger']));
        Settings::set('initial_items', max(0, min(50, (int)($_POST['initial_items'] ?? 0)))); // 0 = pro Widget
        Settings::set('load_more_batch', max(1, min(50, (int)($_POST['load_more_batch'] ?? 10))));
        // Passwort-Wechsel (alle Felder leer = unverändert)
        $pwOld = (string)($_POST['pw_old'] ?? '');
        $pwNew = (string)($_POST['pw_new'] ?? '');
        $pwNew2 = (string)($_POST['pw_new2'] ?? '');
        if ($pwOld !== '' || $pwNew !== '' || $pwNew2 !== '') {
            if ($pwNew !== $pwNew2) {
                $flash = ['error', 'Passwort nicht geändert: neues Passwort stimmt nicht überein.'];
            } else {
                $u = Auth::user();
                $res = $u ? Auth::changePassword((int)$u['id'], $pwOld, $pwNew) : 'Nicht eingeloggt.';
                $flash = $res === true ? ['ok', 'Einstellungen gespeichert. Passwort geändert.'] : ['error', 'Passwort nicht geändert: ' . $res];
            }
        }
    }
    if ($form === '' || $form === 'networks') {
        // Kanal-Gewichtung (% pro Netzwerk, 0-100; alle 0 = gleichmäßige Verteilung)
        $weights = [];
        foreach (FeedService::networks() as $n) {
            $weights[$n] = max(0, min(100, (int)($_POST["weight_$n"] ?? 0)));
        }
        Settings::set('network_weights', $weights);
        // Netzwerk-Zugangsdaten: leere Felder behalten den bisherigen Wert.
        foreach (FeedService::networks() as $n) {
            $cfg = FeedService::networkConfig($n);
            foreach (['api_key', 'bearer', 'access_token'] as $field) {
                $val = trim((string)($_POST["net_{$n}_{$field}"] ?? ''));
                if ($val !== '') {
                    $cfg[$field] = $val;
                }
            }
            // Social-Media-Link pro Kanal (für „Folge uns …“-Karte im Widget); leer = entfernt
            $soc = trim((string)($_POST["net_{$n}_social"] ?? ''));
            if ($soc === '') {
                unset($cfg['social_url']);
            } elseif (preg_match('#^https?://#i', $soc)) {
                $cfg['social_url'] = $soc;
            }
            Settings::set('network.' . $n, $cfg);
        }
    }
    if (!isset($flash)) {
        $flash = ['ok', 'Einstellungen gespeichert.'];
    }
    AdminPage::flash($flash[0], $flash[1]);
    header('Location: settings.php');
    exit;
}

AdminPage::header('Einstellungen', 'settings.php');

function masked(?string $v): string
{
    $v = (string)$v;
    return $v === '' ? '' : '••••' . substr($v, -4);
}

$cacheTtl = Settings::cacheTtl();
$baseUrl = Settings::baseUrl();
$cronKey = Settings::cronKey();
$labels = FeedService::networkLabels();
?>
<h2>Allgemein</h2>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <input type="hidden" name="smf_form" value="general">
    <label for="cache_ttl">Cache-TTL (Sekunden) — wie lange Feed-Daten gültig bleiben</label>
    <input id="cache_ttl" type="number" name="cache_ttl" min="0" value="<?= $cacheTtl ?>">
    <label for="base_url">Öffentliche Basis-URL dieser Installation (für die Embed-Snippets)</label>
    <input id="base_url" type="text" name="base_url" placeholder="https://feed.example.com" value="<?= Util::e($baseUrl) ?>">
    <label for="cron_key">Cron-Key (leer lassen = unverändert: <?= Util::e(masked($cronKey)) ?>)</label>
    <input id="cron_key" type="password" name="cron_key" placeholder="unverändert" autocomplete="off">
    <label for="button_color">Button-Farbe (Default <code>#00aada</code>) — gilt für „Beitrag ansehen“-Buttons und Links im Widget</label>
    <input id="button_color" type="color" name="button_color" value="<?= Util::e(Settings::buttonColor()) ?>">
    <span class="muted"><?= Util::e(Settings::buttonColor()) ?></span>

    <h3>Newsletter im Widget</h3>
    <?php $nl = Settings::newsletter(); ?>
    <label><input type="checkbox" name="newsletter_enabled" value="1" <?= $nl['enabled'] ? 'checked' : '' ?>>
        Newsletter-Formular im Widget anzeigen</label>
    <label>Positionen der Karte (komma-separiert, z. B. „1, 5“; 1 = erste Stelle, 0/leer = nur letzte Stelle)
        <input type="text" name="newsletter_positions" style="width:8rem" placeholder="1, 5"
            value="<?= Util::e((string)Settings::get('newsletter_positions', '')) ?>"></label>
    <label>Erfolgstext (statt Formular, wenn die Seite nach der Anmeldung erkannt wird — URL enthält „registerForNewsletter“ oder „#newsletterRegistration“)
        <input type="text" name="newsletter_success_text" style="width:100%" value="<?= Util::e($nl['success_text']) ?>"></label>
    <label>Formular-Action (POST-URL, z. B. Mailchimp/TYPO3-Endpoint)
        <input type="url" name="newsletter_action" placeholder="https://…" value="<?= Util::e($nl['action']) ?>"></label>
    <label>Titel <input type="text" name="newsletter_title" value="<?= Util::e($nl['title']) ?>"></label>
    <label>E-Mail-Feldname <input type="text" name="newsletter_email_name" value="<?= Util::e($nl['email_name']) ?>" placeholder="email"></label>
    <label>Zusätzliche versteckte Felder (HTML, z. B. cHash/__referrer — Admin-Input, wird 1:1 ins Formular übernommen)
        <textarea name="newsletter_hidden" rows="4" style="width:100%"><?= Util::e($nl['hidden']) ?></textarea></label>

    <h3>Widget-Anzeige</h3>
    <?php $disp = Settings::display(); ?>
    <label>Maximale Spaltenanzahl im Raster (0 = automatisch)
        <input type="number" name="max_columns" min="0" max="6" style="width:5rem" value="<?= $disp['max_columns'] ?>"></label>
    <label style="font-weight:400"><input type="checkbox" name="stagger" value="1" <?= $disp['stagger'] ? 'checked' : '' ?>>
        Posts mit zufälligen Sprüngen beginnen lassen (aus = gerade Oberkante)</label>
    <label>Initial angezeigte Posts — global für alle Widgets (0 = pro Widget unter „Beiträge pro Ausgabe“, 1–50)
        <input type="number" name="initial_items" min="0" max="50" style="width:5rem" value="<?= $disp['initial_items'] ?>"></label>
    <label>Posts pro Klick auf „Weitere laden …“ (1–50)
        <input type="number" name="load_more_batch" min="1" max="50" style="width:5rem" value="<?= $disp['load_more'] ?>"></label>

    <h3>Passwort ändern</h3>
    <label>Aktuelles Passwort <input type="password" name="pw_old" autocomplete="current-password"></label>
    <label>Neues Passwort (min. 8 Zeichen) <input type="password" name="pw_new" autocomplete="new-password"></label>
    <label>Neues Passwort wiederholen <input type="password" name="pw_new2" autocomplete="new-password"></label>
    <p class="muted">Leer lassen = Passwort unverändert.</p>
    <button type="submit">Speichern</button>
</form>
</div>

<h2>Netzwerk-Zugangsdaten</h2>
<p class="muted">Werden in der Datenbank gespeichert (config.php bleibt ohne Secrets). Leer lassen = bisheriger Wert bleibt. YouTube/Vimeo brauchen keine Zugangsdaten (öffentlicher RSS).</p>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <input type="hidden" name="smf_form" value="networks">
    <table>
    <tr><th>Netzwerk</th><th>Feld</th><th>Wert (leer = unverändert)</th></tr>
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
    <tr><td colspan="3" class="muted"><strong>Social-Media-Links</strong> &mdash; für die „Folge uns …“-Karte im Widget; nur Kanäle mit hinterlegtem Link werden als Icon angezeigt (leer = entfernt)</td></tr>
    <?php foreach (FeedService::networks() as $n): $soc = (string)(FeedService::networkConfig($n)['social_url'] ?? ''); ?>
    <tr>
        <td class="net-<?= Util::e($n) ?>"><strong><?= Util::e($labels[$n]) ?></strong></td>
        <td class="muted">Profil-/Kanal-Seite</td>
        <td><input type="url" name="net_<?= Util::e($n) ?>_social" placeholder="https://…" value="<?= Util::e($soc) ?>"></td>
    </tr>
    <?php endforeach; ?>
    </table>
    <h3>Kanal-Gewichtung (%)</h3>
    <p class="muted">Aufteilung der Posts im Widget nach Kanal: Anteil in % (0&ndash;100). Jeder Kanal mit Beitr&auml;gen bekommt <strong>mindestens 1 Post</strong>, der Rest wird nach % verteilt; alle 0 = gleichm&auml;&szlig;ig. Kanal ganz ausblenden: Feed deaktivieren. Beispiel: LinkedIn zu dominant &rarr; YouTube 40, Instagram 30, LinkedIn 10.</p>
    <table>
    <tr><th>Kanal</th><th>Anteil (%)</th></tr>
    <?php $wAll = Settings::get('network_weights', []); if (!is_array($wAll)) { $wAll = []; } foreach (FeedService::networks() as $n): ?>
    <tr>
        <td class="net-<?= Util::e($n) ?>"><strong><?= Util::e($labels[$n]) ?></strong></td>
        <td><input type="number" name="weight_<?= Util::e($n) ?>" min="0" max="100" style="width:5rem" value="<?= (int)($wAll[$n] ?? 0) ?>"> %</td>
    </tr>
    <?php endforeach; ?>
    </table>
    <button type="submit">Speichern</button>
</form>
</div>
<?php AdminPage::footer(); ?>
