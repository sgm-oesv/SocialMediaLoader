<?php
declare(strict_types=1);
/*
 * Smoke-Test: startet Fixture-Server + App-Server (php -S), installiert das Schema
 * (SQLite), testet Login, Feed-Anlage, Refresh, JSON/JSONP, iframe-HTML (XSS-Escape), Cron.
 * Aufruf: php tests/smoke.php
 */
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/smf-smoke-' . getmypid();
mkdir($tmp, 0777, true);
$fixturePort = 8123;
$appPort = 8124;
$app = "http://127.0.0.1:$appPort";
$fix = "http://127.0.0.1:$fixturePort";

$config = [
    'db' => ['driver' => 'sqlite', 'dsn' => "sqlite:$tmp/smf.db"],
    'session_name' => 'SMFSMOKE',
    'cache_ttl' => 0,
    'base_url' => $app,
    'cron_key' => 'testkey',
    'networks' => [
        'youtube'   => ['base' => "$fix/youtube.xml", 'api_key' => ''],
        'vimeo'     => ['base' => "$fix/vimeo"],
        'twitter'   => ['api' => "$fix/tw", 'bearer' => 'TEST'],
        'facebook'  => ['graph' => "$fix/fb", 'access_token' => 'TEST'],
        'instagram' => ['graph' => "$fix/ig", 'access_token' => 'TEST'],
        'linkedin'  => ['api' => "$fix/li", 'access_token' => 'TEST'],
    ],
];
$configFile = "$tmp/config.php";
file_put_contents($configFile, '<?php return ' . var_export($config, true) . ';');
putenv("SMF_CONFIG=$configFile");

$env = ['SMF_CONFIG' => $configFile, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin'];
// SMF_PHP erlaubt eine externe Binary, z. B. SMF_PHP="/tmp/frankenphp php-cli"
$phpCmd = preg_split('/\s+/', trim(getenv('SMF_PHP') ?: PHP_BINARY));
$fixtureSrv = proc_open([...$phpCmd, '-S', "127.0.0.1:$fixturePort", "$root/tests/fixtures/router.php"], [0 => ['pipe', 'r'], 1 => ['file', "$tmp/fix.log", 'a'], 2 => ['file', "$tmp/fix.err", 'a']], $fp, null, $env);
$appSrv = proc_open([...$phpCmd, '-S', "127.0.0.1:$appPort", '-t', "$root/public"], [0 => ['pipe', 'r'], 1 => ['file', "$tmp/app.log", 'a'], 2 => ['file', "$tmp/app.err", 'a']], $ap, null, $env);

function waitPort(int $port): bool
{
    for ($i = 0; $i < 50; $i++) {
        $s = @fsockopen('127.0.0.1', $port, $e, $m, 0.2);
        if ($s) { fclose($s); return true; }
        usleep(100000);
    }
    return false;
}

$results = [];
function check(string $name, bool $cond): void
{
    global $results;
    $results[] = [$name, $cond];
    echo ($cond ? 'PASS' : 'FAIL') . "  $name\n";
}

/** @return array{0:int,1:string,2:string} status, body, headers */
function http(string $method, string $url, ?array $post = null, ?string $jar = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    if ($jar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
    }
    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    return [$status, substr((string)$resp, $hs), $ctype . '|' . substr((string)$resp, 0, $hs)];
}

function csrfFrom(string $html): string
{
    if (!preg_match('/name="csrf" value="([0-9a-f]+)"/', $html, $m)) {
        throw new RuntimeException('kein CSRF-Token gefunden');
    }
    return $m[1];
}

// Widget-Optionen (widget_opts JSON) patchen; 'newsletter' wird flach gemergt.
function wpatch(int $wid, array $patch): void
{
    $all = SMF\Settings::get('widget_opts', []);
    if (!is_array($all)) { $all = []; }
    $cur = (isset($all[$wid]) && is_array($all[$wid])) ? $all[$wid] : [];
    foreach ($patch as $k => $v) {
        if ($k === 'newsletter' && is_array($v) && isset($cur['newsletter']) && is_array($cur['newsletter'])) {
            $cur['newsletter'] = array_merge($cur['newsletter'], $v);
        } else {
            $cur[$k] = $v;
        }
    }
    $all[$wid] = $cur;
    SMF\Settings::set('widget_opts', $all);
}

try {
    check('Fixture-Server läuft', waitPort($fixturePort));
    check('App-Server läuft', waitPort($appPort));

    require "$root/src/bootstrap.php";
    SMF\Db::installSchema();
    SMF\Db::pdo()->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?,?,?)')
        ->execute(['admin', password_hash('geheim123', PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    check('Schema + Admin-User angelegt (SQLite)', SMF\Db::tableExists('items'));

    $jar = "$tmp/cookies.txt";

    [$s, $b] = http('GET', "$app/index.php");
    check('index.php 200', $s === 200 && str_contains($b, 'SocialMediaLoader'));

    [$s] = http('GET', "$app/admin/index.php", null, $jar);
    check('admin ohne Login -> Redirect auf login.php', $s === 302);

    [$s, $b] = http('GET', "$app/admin/login.php", null, $jar);
    $csrf = csrfFrom($b);
    [$s, $b] = http('POST', "$app/admin/login.php", ['csrf' => $csrf, 'username' => 'admin', 'password' => 'falsch'], $jar);
    check('Login mit falschem Passwort schlägt fehl', $s === 200 && str_contains($b, 'falsch'));

    [$s, $b] = http('POST', "$app/admin/login.php", ['csrf' => $csrf, 'username' => 'admin', 'password' => 'geheim123'], $jar);
    check('Login korrekt -> 302', $s === 302);

    [$s, $b] = http('GET', "$app/admin/index.php", null, $jar);
    check('Dashboard nach Login erreichbar', $s === 200 && str_contains($b, 'Dashboard'));

    [$s] = http('POST', "$app/admin/feeds.php", ['action' => 'add', 'network' => 'youtube', 'identifier' => 'UCx'], $jar);
    check('POST ohne CSRF -> 403', $s === 403);

    [$s, $b] = http('GET', "$app/admin/feeds.php", null, $jar);
    $csrf = csrfFrom($b);
    $feedsToAdd = [
        ['youtube', 'UCsmokechannel1234567890', 'YT Smoke'],
        ['vimeo', 'smokevimeo', 'Vimeo Smoke'],
        ['twitter', '@smoketester', 'TW Smoke'],
        ['facebook', 'smokepage', 'FB Smoke'],
        ['instagram', '12345', 'IG Smoke'],
        ['linkedin', '42', 'LI Smoke'],
    ];
    foreach ($feedsToAdd as [$net, $idf, $label]) {
        [$s] = http('POST', "$app/admin/feeds.php", ['csrf' => $csrf, 'action' => 'add', 'network' => $net, 'identifier' => $idf, 'label' => $label], $jar);
        check("Feed $net anlegen -> 302", $s === 302);
    }
    check('6 Feeds in DB', (int)SMF\Db::pdo()->query('SELECT COUNT(*) FROM feeds')->fetchColumn() === 6);

    [$s, $b] = http('GET', "$app/admin/refresh.php", null, $jar); // GET -> redirect
    [$s, $b] = http('POST', "$app/admin/refresh.php", ['csrf' => $csrf], $jar);
    check('Refresh-All -> 302', $s === 302);
    $itemCount = (int)SMF\Db::pdo()->query('SELECT COUNT(*) FROM items')->fetchColumn();
    check("Refresh holt Items aus allen 6 Fixtures (>=6, waren $itemCount)", $itemCount >= 6);
    $errs = SMF\Db::pdo()->query('SELECT network, last_error FROM feeds WHERE last_error IS NOT NULL')->fetchAll();
    check('keine Feed-Fehler: ' . json_encode($errs), $errs === []);

    // LinkedIn-Fallback: /organizations liefert 403 ACCESS_DENIED -> ugcPosts trotzdem laden, Name = Fallback
    $liItems = (new SMF\Feeds\LinkedIn())->fetch('42', ['api' => "http://127.0.0.1:$fixturePort/liorg403", 'access_token' => 'TEST']);
    check('LinkedIn: 403 bei /organizations wird toleriert, ugcPosts geladen, Fallback-Name',
        count($liItems) >= 1 && str_contains((string)$liItems[0]['author_name'], 'LinkedIn 42'));
    check('LinkedIn: Bild aus media[].originalUrl übernommen',
        count($liItems) >= 1 && str_contains((string)$liItems[0]['image_url'], 'media.licdn.com'));

    // LinkedIn: ugcPosts 403 UND shares 403 -> verständliche Fehlermeldung mit Rechte-Hinweis
    try {
        (new SMF\Feeds\LinkedIn())->fetch('42', ['api' => "http://127.0.0.1:$fixturePort/li403", 'access_token' => 'TEST']);
        // li403 liefert bei ugcPosts 403 -> Fallback shares -> 404 -> Exception erwartet; ohne Exception = fail
        check('LinkedIn: 403 ugcPosts -> Fehler mit Rechte-Hinweis', false);
    } catch (Throwable $e) {
        check('LinkedIn: 403 ugcPosts -> Fehler mit Rechte-Hinweis', str_contains($e->getMessage(), 'r_organization_social'));
    }
    // LinkedIn: ugcPosts 403, aber /shares klappt -> Fallback liefert Items
    $shares = (new SMF\Feeds\LinkedIn())->fetch('42', ['api' => "http://127.0.0.1:$fixturePort/lishares", 'access_token' => 'TEST']);
    check('LinkedIn: Fallback auf /shares liefert Items', count($shares) >= 1 && str_contains((string)$shares[0]['content'], 'Share Fallback'));
    check('LinkedIn: Bild via thumbnails[].image (Legacy-Share-Format)', count($shares) >= 1 && str_contains((string)$shares[0]['image_url'], 'media.licdn.com'));

    // Facebook: archivierte App (code 200/5258004) -> handlungsleitender Hinweis
    try {
        (new SMF\Feeds\Facebook())->fetch('smokepage', ['graph' => "http://127.0.0.1:$fixturePort/fberr", 'access_token' => 'TEST']);
        check('Facebook: archivierte App -> Hinweis mit Unarchive', false);
    } catch (Throwable $e) {
        check('Facebook: archivierte App -> Hinweis mit Unarchive', str_contains($e->getMessage(), 'unarchive'));
    }
    // Facebook: fehlende Permission (#100 pages_read_engagement / Page Public Content Access) -> Hinweis mit App Review
    try {
        (new SMF\Feeds\Facebook())->fetch('smokepage', ['graph' => "http://127.0.0.1:$fixturePort/fbperm", 'access_token' => 'TEST']);
        check('Facebook: #100 fehlende Permission -> Hinweis App Review', false);
    } catch (Throwable $e) {
        check('Facebook: #100 fehlende Permission -> Hinweis App Review', str_contains($e->getMessage(), 'App Review'));
    }

    // LinkedIn: Personen-Kennung urn:li:person:... wird durchgereicht
    $person = (new SMF\Feeds\LinkedIn())->fetch('urn:li:person:abc123', ['api' => "http://127.0.0.1:$fixturePort/li", 'access_token' => 'TEST']);
    check('LinkedIn: Personen-URN (urn:li:person:...) unterstützt', count($person) >= 1);

    // Widget anlegen
    [$s, $b] = http('GET', "$app/admin/widgets.php", null, $jar);
    $csrf = csrfFrom($b);
    [$s] = http('POST', "$app/admin/widgets.php", [
        'csrf' => $csrf, 'action' => 'save', 'id' => 0, 'name' => 'Smoke Widget',
        'feeds' => ['all'], 'layout' => 'grid', 'theme' => 'dark', 'items_per_page' => 10,
        'show_avatar' => '1', 'show_images' => '1', 'show_likes' => '1', 'show_network' => '1',
    ], $jar);
    check('Widget anlegen -> 302', $s === 302);
    $token = (string)SMF\Db::pdo()->query('SELECT token FROM widgets')->fetchColumn();
    $wid = (int)SMF\Db::pdo()->query('SELECT id FROM widgets LIMIT 1')->fetchColumn();
    check('Widget-Token ist 64-hex', (bool)preg_match('/^[a-f0-9]{64}$/', $token));

    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $data = json_decode($b, true);
    check('feed.php JSON 200 + Items', $s === 200 && is_array($data) && count($data['items'] ?? []) >= 6);
    $all = json_encode($data);
    check('JSON enthält YouTube-Fixture', str_contains($all, 'Smoke Test Video'));
    check('JSON enthält Likes (FB 42)', str_contains($all, '"likes":42'));
    check('feed.php: button_color Default #00aada', ($data['widget']['button_color'] ?? '') === '#00aada');

    // Button-Farbe pro Widget ändern (widget_opts) + invalid verwerfen
    wpatch($wid, ['button_color' => '#ff0000']);
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d2 = json_decode($b, true);
    check('settings: #ff0000 gespeichert und im feed.php-Payload', ($d2['widget']['button_color'] ?? '') === '#ff0000');
    wpatch($wid, ['button_color' => 'evil<script>']);
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d3 = json_decode($b, true);
    check('Widget-Opts: ungültige Farbe wird verworfen (Default #00aada)', ($d3['widget']['button_color'] ?? '') === '#00aada');
    wpatch($wid, ['button_color' => '#ff0000']);

    [$s, $b] = http('GET', "$app/feed.php?token=$token&callback=smfCb");
    check('feed.php JSONP', $s === 200 && str_starts_with($b, 'smfCb('));

    [$s] = http('GET', "$app/feed.php?token=deadbeef");
    check('feed.php mit falschem Token -> 404', $s === 404);

    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php iframe 200', $s === 200 && str_contains($b, 'smf-widget') && str_contains($b, 'smf-layout-grid'));
    check('embed.php escaped XSS aus IG-Caption', str_contains($b, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($b, '<script>alert(1)'));
    check('embed.php escaped FB-HTML', str_contains($b, '&lt;b&gt;FB&lt;/b&gt;'));
    check('embed.php: Button + Bild-Tag gerendert', str_contains($b, 'smf-btn') && str_contains($b, '<img') && str_contains($b, 'ytimg.com'));
    check('embed.php: kein Widget-Name oben (kein smf-head)', !str_contains($b, 'smf-head'));
    check('embed.php: Stagger+Lightbox via widget-extra.js', str_contains($b, 'assets/widget-extra.js'));
    check('embed.php: "mehr >>" inline', str_contains($b, 'mehr &gt;&gt;'));
    check('embed.php: Lightbox-Daten am Button (YouTube data-video)', str_contains($b, 'data-video="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"'));
    check('embed.php: CSP erlaubt Video-Frames', str_contains($b, 'frame-src'));
    check('embed.php: Headline fett (smf-title mit YouTube-Titel)', (bool)preg_match('/<div class="smf-title">Smoke Test Video Eins<\/div>/', $b));
    check('embed.php: Bild-Link öffnet extern in neuem Fenster', (bool)preg_match('/<a class="smf-img" href="[^"]+" target="_blank" rel="noopener noreferrer">/', $b));
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: Button-Farbe als --accent-Override (#ff0000)', str_contains($b, '--accent:#ff0000'));

    [$s, $b, $h] = http('GET', "$app/widget.js");
    check('widget.js wird als JS ausgeliefert', $s === 200 && str_contains($b, 'smf_cb_'));
    check('widget.js lädt widget.css automatisch', str_contains($b, "assets/widget.css"));
    check('widget.js rendert Bilder + Button', str_contains($b, 'smf-img') && str_contains($b, 'smf-btn'));
    check('widget.js: kein Widget-Name-Header mehr', !str_contains($b, 'smf-head'));
    check('widget.js: Spalten-Stagger 20/40/60/80 (widget-extra.js)', str_contains($b, 'widget-extra.js') && str_contains($b, 'staggerColumns'));
    check('widget.js: "mehr >>" inline statt "Mehr anzeigen"', str_contains($b, 'mehr >>') && !str_contains($b, 'Mehr anzeigen'));
    check('widget.js: Lightbox am Button gebunden', str_contains($b, 'bindLightbox'));
    check('widget.js: Headline smf-title + Link target _blank', str_contains($b, 'smf-title') && str_contains($b, "a.target = '_blank'"));
    check('widget.js: bindImageLinks (window.open-Fallback fürs Bild)', str_contains($b, 'bindImageLinks'));
    check('widget-extra.js: window.open _blank fürs Bild', str_contains($bExtra ?? '', 'window.open') || str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), "window.open(href, '_blank'"));
    check('public/.htaccess: no-cache für js/css', str_contains((string)@file_get_contents("$root/public/.htaccess"), 'no-cache'));
    check('widget.js: setzt --accent aus button_color', str_contains($b, "setProperty('--accent'"));
    [$s, $bCss] = http('GET', "$app/assets/widget.css");
    check('widget.css: Masonry-Spalten (column-width) statt gestretchtem Grid', str_contains($bCss, 'column-width:240px'));
    check('widget.css: Lightbox-Styles + Abstand über Quelle/Datum', str_contains($bCss, '.smf-lb') && str_contains($bCss, 'margin-top:.4rem'));
    check('widget.css: smf-title fett', str_contains($bCss, '.smf-title{font-weight:700'));
    $headRule = preg_match('/\.smf-item-head\{[^}]*\}/', $bCss, $mm) ? $mm[0] : '';
    check('widget.css: Headline bold + Abstand darunter halbiert', str_contains($headRule, 'margin-bottom:.225rem') && str_contains($headRule, 'font-weight:700'));
    [$s, $bExtra] = http('GET', "$app/assets/widget-extra.js");
    check('widget-extra.js: zufälliger Spalten-Versatz 20-80 px + Lightbox', $s === 200 && str_contains($bExtra, 'Math.random() * 61') && str_contains($bExtra, 'openLightbox'));
    check('widget-extra.js: Lightbox nur für a.smf-btn (Newsletter-Submit sendet normal)', str_contains($bExtra, "querySelectorAll('a.smf-btn')") && !str_contains($bExtra, "querySelectorAll('.smf-btn')"));
    $ytItem = null;
    foreach (($data['items'] ?? []) as $it) {
        if ($it['network'] === 'youtube') { $ytItem = $it; break; }
    }
    check('YouTube-Item hat Thumbnail (image_url)', $ytItem && str_contains($ytItem['image_url'], 'ytimg.com'));
    check('YouTube-Item hat Permalink', $ytItem && str_contains($ytItem['permalink'], 'youtube.com/watch'));

    // Kanal-Gewichtung: Mindestrepräsentanz — trotz 100% LinkedIn taucht jeder Kanal auf
    wpatch($wid, ['weights' => ['linkedin' => 100]]); // Kanal-Gewichtung pro Widget
    $wRow = SMF\Db::pdo()->query('SELECT * FROM widgets')->fetch();
    $wItems = SMF\FeedService::widgetItems($wRow);
    $nets = array_unique(array_column($wItems, 'network'));
    check('Gewichtung: 100% LinkedIn -> alle 6 Kanäle vertreten (mind. 1 Item)', count($wItems) === 6 && count($nets) === 6 && in_array('linkedin', $nets, true));
    $wItemsL2 = SMF\FeedService::widgetItems($wRow, 2);
    check('Gewichtung: limit 2 < Kanalanzahl -> global Neuestes (2 Items)', count($wItemsL2) === 2);
    wpatch($wid, ['weights' => []]);
    $wItems2 = SMF\FeedService::widgetItems($wRow);
    check('Gewichtung: leer -> gleichmäßig, alle 6 Items', count($wItems2) === 6);

    // Social-Media-Links: youtube + linkedin konfigurieren -> Payload, iframe-Karte an 2. Stelle, JS-Render
    $ytCfg = SMF\FeedService::networkConfig('youtube'); $ytCfg['social_url'] = 'https://youtube.com/@smoke'; SMF\Settings::set('network.youtube', $ytCfg);
    $liCfg = SMF\FeedService::networkConfig('linkedin'); $liCfg['social_url'] = 'https://www.linkedin.com/company/86456647'; SMF\Settings::set('network.linkedin', $liCfg);
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d4 = json_decode($b, true);
    check('feed.php: socials im Payload (2 Kanäle)', count($d4['widget']['socials'] ?? []) === 2);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: „Folge uns …“-Karten mit Icon-Links', str_contains($b, 'Folge uns') && substr_count($b, 'smf-social-link') === 4 && str_contains($b, 'linkedin.com/company/86456647'));
    check('embed.php: Folge-uns-Karte 2× (2. Stelle + vor-vorletzte Stelle)', substr_count($b, 'smf-social-card') === 2);
    $p1 = strpos($b, '<article');
    $pEnd1 = strpos($b, '</article>');
    $pSoc = strpos($b, 'smf-social-card');
    $p2 = strpos($b, '<article', $p1 + 1);
    check('embed.php: Social-Karte an 2. Stelle (nach erster Karte)', $p1 !== false && $pEnd1 !== false && $pSoc !== false && $p2 !== false && $pSoc > $pEnd1 && $pSoc < $p2);
    // Social-Karte-Positionen pro Widget: „1,3" -> 2 Karten an Pos 1 und 3; Payload + widget.js
    wpatch($wid, ['social_positions' => '1,3']);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    preg_match_all('/<article/', $b, $mm2, PREG_OFFSET_CAPTURE);
    $arts2 = array_column($mm2[0], 1);
    check('embed.php: Social-Positionen „1,3“ -> 2 Karten an Pos 1 und 3',
        substr_count($b, 'smf-social-card') === 2 && count($arts2) >= 3
        && str_contains(substr($b, $arts2[0], 60), 'smf-social-card')
        && str_contains(substr($b, $arts2[2], 60), 'smf-social-card'));
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $dSp = json_decode($b, true);
    check('feed.php: social_positions im Payload = [1,3]', ($dSp['widget']['social_positions'] ?? null) === [1, 3]);
    [$s, $bjSp] = http('GET', "$app/widget.js");
    check('widget.js: Social-Positionen aus Payload (social_positions)', str_contains($bjSp, 'social_positions'));
    wpatch($wid, ['social_positions' => '']);
    [$s, $bj] = http('GET', "$app/widget.js");
    check('widget.js: rendert Folge-uns-Karte', str_contains($bj, 'Folge uns') && str_contains($bj, 'smf-social-card'));
    [$s, $bCss2] = http('GET', "$app/assets/widget.css");
    check('widget.css: Social-Karten-Styles', str_contains($bCss2, '.smf-social-card') && str_contains($bCss2, '.smf-social-icons'));

    // Newsletter: aktivieren -> Payload, iframe-Formular (Action + E-Mail-Feldname), JS-Render, CSS
    wpatch($wid, ['newsletter' => ['enabled' => true, 'action' => 'https://example.com/newsletter', 'title' => 'Newsletteranmeldung', 'email_name' => 'tx_oesvwebbase_mailchimp[email]']]);
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d5 = json_decode($b, true);
    check('feed.php: newsletter im Payload (enabled + action)', ($d5['widget']['newsletter']['enabled'] ?? false) === true
        && ($d5['widget']['newsletter']['action'] ?? '') === 'https://example.com/newsletter');
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: Newsletter-Formular mit Action + E-Mail-Feld', str_contains($b, 'smf-newsletter-form')
        && str_contains($b, 'action="https://example.com/newsletter"') && str_contains($b, 'tx_oesvwebbase_mailchimp[email]'));
    [$s, $bj2] = http('GET', "$app/widget.js");
    check('widget.js: rendert Newsletter-Formular', str_contains($bj2, 'smf-newsletter') && str_contains($bj2, 'renderNewsletter'));
    [$s, $bCss3] = http('GET', "$app/assets/widget.css");
    check('widget.css: Newsletter-Styles', str_contains($bCss3, '.smf-newsletter-form'));
    [$s, $bCss4] = http('GET', "$app/assets/widget.css");
    check('widget.css: Mobil-Media-Query mit mehr Randabstand', str_contains($bCss4, '@media (max-width:640px)') && str_contains($bCss4, 'padding:0 .9rem'));
    check('widget.css: Newsletter Input+Button gleich hoch (2.5rem, stretch)', str_contains($bCss4, 'align-items:stretch') && str_contains($bCss4, '.smf-newsletter-form .smf-btn{height:2.5rem') && str_contains($bCss4, 'min-width:0;flex:1 1 9rem'));
    // Newsletter-Positionen komma-separiert: "1" = erste Karte, "0" = letzte, "1,3" = zwei Karten an Pos 1 und 3
    wpatch($wid, ['newsletter' => ['positions' => '1']]);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    $firstArt = strpos($b, '<article');
    check('embed.php: Newsletter an Position 1 = erste Karte', $firstArt !== false && str_contains(substr($b, $firstArt, 60), 'smf-newsletter'));
    wpatch($wid, ['newsletter' => ['positions' => '0']]);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    $lastArt = strrpos($b, '<article');
    check('embed.php: Newsletter Position 0 = letzte Karte', $lastArt !== false && str_contains(substr($b, $lastArt, 60), 'smf-newsletter'));
    wpatch($wid, ['newsletter' => ['positions' => '1,3']]);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    preg_match_all('/<article/', $b, $mm, PREG_OFFSET_CAPTURE);
    $arts = array_column($mm[0], 1);
    check('embed.php: Newsletter „1,3" -> 2 Karten an Pos 1 und 3',
        substr_count($b, 'smf-newsletter"') === 2 && count($arts) >= 3
        && str_contains(substr($b, $arts[0], 60), 'smf-newsletter')
        && str_contains(substr($b, $arts[2], 60), 'smf-newsletter'));
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d6 = json_decode($b, true);
    check('feed.php: newsletter.positions im Payload = [1,3]', ($d6['widget']['newsletter']['positions'] ?? null) === [1, 3]);
    [$s, $bj3] = http('GET', "$app/widget.js");
    check('widget.js: mehrere Positionen (insertBefore + nl.positions)', str_contains($bj3, 'insertBefore') && str_contains($bj3, 'nl.positions'));
    // Newsletter-Erfolgsseite: Referer mit registerForNewsletter -> Erfolgstext statt Formular (iframe/serverseitig)
    wpatch($wid, ['newsletter' => ['enabled' => true, 'action' => 'https://example.com/newsletter']]);
    $_SERVER['HTTP_REFERER'] = 'https://www.alleswind.at/alleswind/?tx_oesvwebbase_mailchimp%5Baction%5D=registerForNewsletter&cHash=abc#newsletterRegistration';
    $docOk = SMF\Widget::renderDoc($wRow, 'grid', 'light');
    check('Newsletter: Erfolgs-URL (Referer) -> Erfolgstext statt Formular, Karte grün (smf-newsletter-ok)', str_contains($docOk, 'Anmeldung erfolgreich') && !str_contains($docOk, 'smf-newsletter-form') && str_contains($docOk, 'smf-newsletter-ok'));
    unset($_SERVER['HTTP_REFERER']);
    $docNo = SMF\Widget::renderDoc($wRow, 'grid', 'light');
    check('Newsletter: normale Seite -> Formular, kein Erfolgstext', str_contains($docNo, 'smf-newsletter-form') && !str_contains($docNo, 'Anmeldung erfolgreich'));
    [$s, $bj4] = http('GET', "$app/widget.js");
    check('widget.js: Erfolgsseiten-Erkennung (registerfornewsletter + #newsletterregistration)', str_contains($bj4, 'registerfornewsletter') && str_contains($bj4, '#newsletterregistration'));
    wpatch($wid, ['newsletter' => ['enabled' => false, 'positions' => '']]);

    // --- Anzeige-Settings, Load-more, Passwort-Wechsel, iframe-Ausbau ---
    [$s, $b] = http('GET', "$app/admin/settings.php", null, $jar);
    $csrf3 = csrfFrom($b);
    http('POST', "$app/admin/settings.php", ['csrf' => $csrf3, 'smf_form' => 'general', 'cache_ttl' => '0', 'base_url' => $app, 'cron_key' => ''], $jar);
    wpatch($wid, ['max_columns' => 3, 'stagger' => false, 'load_more_batch' => 2]); // Anzeige-Settings pro Widget
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d7 = json_decode($b, true);
    check('Payload: max_columns=3, stagger=false (nicht gesetzt), load_more_batch=2',
        ($d7['widget']['max_columns'] ?? null) === 3 && ($d7['widget']['stagger'] ?? null) === false && ($d7['widget']['load_more_batch'] ?? null) === 2);
    [$s, $b] = http('GET', "$app/feed.php?token=$token&start=4&limit=2");
    $d8 = json_decode($b, true);
    check('feed.php: start=4&limit=2 -> 2 Items ab Offset, items_html mit Social-Karte',
        count($d8['items'] ?? []) === 2 && ($d8['widget']['start'] ?? -1) === 4 && !empty($d8['items_html'])
        && str_contains((string)$d8['items_html'], 'smf-social-card') && str_contains((string)$d8['items_html'], 'linkedin.com/company/86456647'));
    SMF\Db::pdo()->exec('UPDATE widgets SET items_per_page = 3');
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d9 = json_decode($b, true);
    check('feed.php: has_more=true bei 3 von 6 Items', ($d9['widget']['has_more'] ?? false) === true && count($d9['items']) === 3);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: „X weitere laden“-Button (data-start=3, Label mit Batch=2) + column-count:3',
        str_contains($b, 'smf-more-btn') && str_contains($b, 'data-start="3"') && str_contains($b, '>2 weitere laden</button>') && str_contains($b, 'column-count:3'));
    check('embed.php: stagger=false -> Stagger im Inline-Script deaktiviert', str_contains($b, 'if(false && document.querySelector(".smf-layout-grid"))'));
    SMF\Db::pdo()->exec('UPDATE widgets SET items_per_page = 10');
    // initial: items_per_page=2 -> 2 Items, total=6, has_more=true im Payload
    SMF\Db::pdo()->exec('UPDATE widgets SET items_per_page = 2');
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d10 = json_decode($b, true);
    check('items_per_page=2: 2 Items, total=6, has_more=true',
        count($d10['items']) === 2 && ($d10['widget']['total'] ?? -1) === 6 && ($d10['widget']['has_more'] ?? false) === true);
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: bei has_more -> „Weitere laden …“-Button sichtbar', str_contains($b, 'smf-more-btn'));
    SMF\Db::pdo()->exec('UPDATE widgets SET items_per_page = 10');
    // initial_items (pro Widget) gewinnt über items_per_page: 2 -> 2 Items, total=6, has_more=true
    wpatch($wid, ['initial_items' => 2]);
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d10b = json_decode($b, true);
    check('initial_items=2 überschreibt Widget-ipp=10: 2 Items, total=6, has_more=true, initial_items im Payload',
        count($d10b['items']) === 2 && ($d10b['widget']['total'] ?? -1) === 6 && ($d10b['widget']['has_more'] ?? false) === true
        && ($d10b['widget']['initial_items'] ?? -1) === 2);
    wpatch($wid, ['initial_items' => 0]);
    [$s, $bj5] = http('GET', "$app/widget.js");
    check('widget.js: smf-more-btn + max_columns + stagger aus Payload', str_contains($bj5, 'smf-more-btn') && str_contains($bj5, 'max_columns') && str_contains($bj5, 'stagger'));
    check('widget-extra.js: bindLoadMore vorhanden', str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'bindLoadMore'));
    check('widget-extra.js: bindLoadMore liest has_more aus data.widget (nicht top-level)', str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'w.has_more'));
    $extraIdem = (string)@file_get_contents("$root/public/assets/widget-extra.js");
    check('widget-extra.js: bindLightbox/bindImageLinks/bindLoadMore idempotent (dataset.smfLb/smfImg/smfMore) + openLightbox räumt alte Overlays',
        str_contains($extraIdem, 'dataset.smfLb') && str_contains($extraIdem, 'dataset.smfImg') && str_contains($extraIdem, 'dataset.smfMore')
        && str_contains($extraIdem, "querySelectorAll('.smf-lb')"));
    check('widget-extra.js: Scrollbar-Kompensation beim Lightbox-Öffnen (paddingRight = innerWidth - clientWidth)',
        str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'window.innerWidth - document.documentElement.clientWidth')
        && str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'paddingRight'));
    check('widget-extra.js: Button-Label „X weitere laden“ + smf-new-Markierung (ab kidsBefore-1, Off-by-one gefixt)', str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), "' weitere laden'") && str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'smf-new') && str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'kidsBefore - 1'));
    check('widget.css: grüner Rand für nachgeladene Karten (.smf-new)', str_contains((string)@file_get_contents("$root/public/assets/widget.css"), '.smf-item.smf-new'));
    check('widget.css: .smf-more-btn Styles', str_contains((string)@file_get_contents("$root/public/assets/widget.css"), '.smf-more-btn'));
    [$s, $b] = http('GET', "$app/admin/widgets.php", null, $jar);
    check('widgets.php: iframe nicht mehr angeboten, nur JS-Snippet', !str_contains($b, 'embed.php?token=') && str_contains($b, 'widget.js?token='));
    // Konto-Seite account.php: Username im Header verlinkt, Passwort + Benutzername änderbar
    [$s, $b] = http('GET', "$app/admin/index.php", null, $jar);
    check('Header: Username verlinkt auf account.php', str_contains($b, 'href="account.php"'));
    check('Header: „Über“-Link vor dem Usernamen', (bool)preg_match('/<a href="about\.php">Über<\/a> · <a href="account\.php"/', $b));
    [$s, $ab2] = http('GET', "$app/admin/about.php", null, $jar);
    check('about.php: 200 + Kurzbeschreibung + KI-Projekt/OeSV-Hinweis', $s === 200 && str_contains($ab2, 'SocialMediaLoader') && str_contains($ab2, 'KI-Programmierprojekte') && str_contains($ab2, 'OeSV'));
    [$s, $b] = http('GET', "$app/admin/account.php", null, $jar);
    check('account.php erreichbar + Username-Feld', $s === 200 && str_contains($b, 'name="new_username"'));
    [$s, $b] = http('GET', "$app/admin/settings.php", null, $jar);
    check('settings.php: kein Passwort-Feld mehr', !str_contains($b, 'pw_old'));
    // Passwort wechseln über account.php
    [$s, $ab] = http('GET', "$app/admin/account.php", null, $jar);
    $csrfA = csrfFrom($ab);
    http('POST', "$app/admin/account.php", ['csrf' => $csrfA, 'new_username' => 'admin', 'pw_old' => 'geheim123', 'pw_new' => 'neu12345', 'pw_new2' => 'neu12345'], $jar);
    [$s, $lb] = http('GET', "$app/admin/login.php", null, []);
    [$s2] = http('POST', "$app/admin/login.php", ['csrf' => csrfFrom($lb), 'username' => 'admin', 'password' => 'neu12345'], []);
    check('Passwort-Wechsel (account.php): neues Passwort loggt ein (302)', $s2 === 302);
    [$s, $lb] = http('GET', "$app/admin/login.php", null, []);
    [$s3] = http('POST', "$app/admin/login.php", ['csrf' => csrfFrom($lb), 'username' => 'admin', 'password' => 'geheim123'], []);
    check('Passwort-Wechsel (account.php): altes Passwort abgelehnt (kein 302)', $s3 !== 302);
    // Benutzername wechseln über account.php
    [$s, $ab] = http('GET', "$app/admin/account.php", null, $jar);
    $csrfA = csrfFrom($ab);
    http('POST', "$app/admin/account.php", ['csrf' => $csrfA, 'new_username' => 'admin2', 'pw_old' => '', 'pw_new' => '', 'pw_new2' => ''], $jar);
    [$s, $lb] = http('GET', "$app/admin/login.php", null, []);
    [$s4] = http('POST', "$app/admin/login.php", ['csrf' => csrfFrom($lb), 'username' => 'admin2', 'password' => 'neu12345'], []);
    check('Benutzername geändert (account.php): Login mit admin2 klappt (302)', $s4 === 302);
    [$s, $lb] = http('GET', "$app/admin/login.php", null, []);
    [$s5] = http('POST', "$app/admin/login.php", ['csrf' => csrfFrom($lb), 'username' => 'admin', 'password' => 'neu12345'], []);
    check('Benutzername geändert: alter Name abgelehnt (kein 302)', $s5 !== 302);

    // Widget-Einstellungen: max_width + align pro Widget
    $wid = (int)SMF\Db::pdo()->query('SELECT id FROM widgets LIMIT 1')->fetchColumn();
    [$s, $b] = http('GET', "$app/admin/widgets.php?edit=$wid", null, $jar);
    $csrfW = csrfFrom($b);
    http('POST', "$app/admin/widgets.php", ['csrf' => $csrfW, 'action' => 'save', 'id' => $wid, 'name' => 'Smoke Widget', 'feeds' => ['all'], 'layout' => 'grid', 'theme' => 'dark', 'items_per_page' => 10, 'show_avatar' => '1', 'show_images' => '1', 'show_likes' => '1', 'show_network' => '1', 'max_width' => '1200', 'align' => 'right'], $jar);
    [$s, $b] = http('GET', "$app/feed.php?token=$token");
    $d11 = json_decode($b, true);
    check('Widget-Opts: max_width=1200 + align=right im Payload', ($d11['widget']['max_width'] ?? null) === 1200 && ($d11['widget']['align'] ?? '') === 'right');
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: max-width:1200px + margin-left:auto (rechts) inline', str_contains($b, 'max-width:1200px') && str_contains($b, 'margin-left:auto'));
    [$s, $bj6] = http('GET', "$app/widget.js");
    check('widget.js: maxWidth + marginLeft/Right + w0.align aus Payload', str_contains($bj6, 'maxWidth') && str_contains($bj6, 'marginLeft') && str_contains($bj6, 'w0.align'));

    // Kanal-Social-Icon in jeder Post-Karte (Links aus den Einstellungen: youtube + linkedin gesetzt)
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: Post-Karten mit Kanal-Social-Icon (smf-soc + Links)', substr_count($b, 'smf-soc') >= 2 && str_contains($b, 'youtube.com/@smoke') && str_contains($b, 'linkedin.com/company/86456647'));
    [$s, $b] = http('GET', "$app/feed.php?token=$token&start=4&limit=2");
    $d12 = json_decode($b, true);
    check('feed.php: items_html enthält smf-soc in den Karten', str_contains((string)($d12['items_html'] ?? ''), 'smf-soc'));
    [$s, $bj7] = http('GET', "$app/widget.js");
    check('widget.js: Kanal-Icon in renderItem (SOC-Map + smf-soc)', str_contains($bj7, 'SOC[it.network]') && str_contains($bj7, 'smf-soc'));
    check('widget.css: .smf-soc Styles', str_contains((string)@file_get_contents("$root/public/assets/widget.css"), '.smf-soc'));

    // Badge + Kanal-Icon verschmolzen zu EINEM Link (smf-badge-link) in Karte + Lightbox (data-soc)
    [$s, $b] = http('GET', "$app/embed.php?token=$token");
    check('embed.php: Badge+Icon als ein Link (smf-badge-link) + data-soc am Button', str_contains($b, 'smf-badge-link') && str_contains($b, 'data-soc="https://youtube.com/@smoke"'));
    [$s, $b] = http('GET', "$app/feed.php?token=$token&start=4&limit=2");
    $d15 = json_decode($b, true);
    check('feed.php: items_html mit smf-badge-link + data-soc', str_contains((string)$d15['items_html'], 'smf-badge-link') && str_contains((string)$d15['items_html'], 'data-soc'));
    [$s, $bj8] = http('GET', "$app/widget.js");
    check('widget.js: Badge+Icon als ein Link (smf-badge-link) + dataset.soc fürs Lightbox', str_contains($bj8, 'smf-badge-link') && str_contains($bj8, 'dataset.soc'));
    $extraX = (string)@file_get_contents("$root/public/assets/widget-extra.js");
    check('widget-extra.js: Lightbox mit verlinktem Badge+Icon (smf-badge-link + iconSvg + data-soc)', str_contains($extraX, 'smf-badge-link') && str_contains($extraX, 'iconSvg') && str_contains($extraX, 'data-soc'));
    $cssX = (string)@file_get_contents("$root/public/assets/widget.css");
    check('widget.css: Lightbox-Datum vor Close-Button (padding-right:2.4rem) + .smf-badge-link', str_contains($cssX, 'padding-right:2.4rem') && str_contains($cssX, '.smf-badge-link'));
    // Icon innerhalb der Badge-Fläche vor dem Text + Hover dunkler
    check('embed.php: Icon sitzt im Badge vor dem Text', (bool)preg_match('/<span class="smf-badge"><span class="smf-soc"><svg/', $b));
    check('widget.css: Badge inline-flex + Icon-Größe + Hover dunkler (brightness(.85), nicht heller)', str_contains($cssX, '.smf-badge{display:inline-flex') && str_contains($cssX, '.smf-badge .smf-soc svg{width:13px') && str_contains($cssX, 'brightness(.85)') && !str_contains($cssX, 'brightness(1.08)'));
    check('widget.js: Icon vor Badge-Text (appendChild(ic) vor TextNode)', str_contains($bj8, 'badge.appendChild(ic)'));

    // Load-more: pro Klick abwechselnd Social-Karte (ungerader Batch) / Newsletter-Karte (gerader Batch)
    wpatch($wid, ['newsletter' => ['enabled' => true, 'action' => 'https://example.com/newsletter']]);
    [$s, $b] = http('GET', "$app/feed.php?token=$token&start=4&limit=2&batch=1");
    $d13 = json_decode($b, true);
    check('Batch 1 (ungerade): items_html mit Social-Karte, ohne Newsletter', str_contains((string)$d13['items_html'], 'smf-social-card') && !str_contains((string)$d13['items_html'], 'smf-newsletter'));
    [$s, $b] = http('GET', "$app/feed.php?token=$token&start=4&limit=2&batch=2");
    $d14 = json_decode($b, true);
    check('Batch 2 (gerade): items_html mit Newsletter-Karte, ohne Social-Karte', str_contains((string)$d14['items_html'], 'smf-newsletter') && !str_contains((string)$d14['items_html'], 'smf-social-card'));
    wpatch($wid, ['newsletter' => ['enabled' => false]]);
    check('widget-extra.js: batch wird pro Klick erhöht (data-batch)', str_contains((string)@file_get_contents("$root/public/assets/widget-extra.js"), 'data-batch'));
    check('widget.js: Button startet mit data-batch=1', str_contains((string)@file_get_contents("$root/public/widget.js"), "data-batch', '1'"));

    [$s] = http('GET', "$app/cron.php?key=falsch");
    check('cron mit falschem Key -> 401', $s === 401);
    [$s, $b] = http('GET', "$app/cron.php?key=testkey");
    check('cron mit richtigem Key -> ok', $s === 200 && str_contains($b, '"ok":true'));

    [$s] = http('GET', "$app/install.php");
    check('install.php nach Installation -> 403', $s === 403);
} catch (Throwable $e) {
    check('Ausnahme: ' . $e->getMessage(), false);
} finally {
    if (isset($fixtureSrv) && is_resource($fixtureSrv)) { proc_terminate($fixtureSrv); proc_close($fixtureSrv); }
    if (isset($appSrv) && is_resource($appSrv)) { proc_terminate($appSrv); proc_close($appSrv); }
}

$fail = count(array_filter($results, static fn($r) => !$r[1]));
echo "\n" . ($fail === 0 ? 'ALLE TESTS BESTANDEN' : "$fail TEST(S) FEHLGESCHLAGEN") . ' (' . count($results) . " gesamt)\n";
exit($fail === 0 ? 0 : 1);
