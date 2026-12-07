<?php
declare(strict_types=1);
/*
 * SocialMediaLoader — Server-Voraussetzungen prüfen.
 * Web:  https://feed.example.com/check.php
 * CLI:  php public/check.php     (Exit-Code: 0 = keine Fehler, 1 = Fehler)
 * Hinweis: nach dem Check löschen oder zugriffschützen (zeigt PHP-/DB-Versionen)!
 */

$ROOT = dirname(__DIR__);
$web = PHP_SAPI !== 'cli';
$rows = []; // [ok|warn|fail|info, label, detail]
$add = static function (string $sev, string $label, string $detail = '') use (&$rows): void {
    $rows[] = [$sev, $label, $detail];
};

// --- 1. PHP-Version -----------------------------------------------------------
$ver = PHP_VERSION;
$add(version_compare($ver, '8.1.0', '>=') ? 'ok' : 'fail', 'PHP-Version', "$ver — benötigt: >= 8.1");

// --- 2. Extensions ------------------------------------------------------------
$required = [
    'curl'     => 'HTTP-Abruf der Feeds (zwingend)',
    'mbstring' => 'UTF-8-Verarbeitung (zwingend)',
    'session'  => 'Admin-Login (zwingend)',
    'json'     => 'JSON-Ausgabe (zwingend)',
    'pdo'      => 'Datenbankzugriff (zwingend)',
    'openssl'  => 'HTTPS-Abrufe (zwingend)',
];
foreach ($required as $ext => $why) {
    $add(extension_loaded($ext) ? 'ok' : 'fail', "Extension: $ext", extension_loaded($ext) ? 'vorhanden' : "FEHLT — $why");
}
$xmlOk = extension_loaded('simplexml') || extension_loaded('dom');
$add($xmlOk ? 'ok' : 'fail', 'Extension: simplexml oder dom', $xmlOk ? 'vorhanden (RSS-Parsing)' : 'FEHLT — RSS-Feeds (YouTube/Vimeo) nicht parsbar');
$pdoDrivers = PDO::getAvailableDrivers();
$add(in_array('mysql', $pdoDrivers, true) ? 'ok' : (in_array('sqlite', $pdoDrivers, true) ? 'warn' : 'fail'),
    'PDO-Treiber', 'verfügbar: ' . implode(', ', $pdoDrivers) . ' — Produktion braucht mysql (sqlite nur zum Testen)');

// --- 3. Dateien ---------------------------------------------------------------
foreach (['src/bootstrap.php', 'sql/schema.mysql.sql', 'sql/schema.sqlite.sql', 'admin/login.php', 'feed.php', 'embed.php', 'widget.js'] as $f) {
    $ok1 = @is_file("$ROOT/public/$f");
    $ok2 = @is_file("$ROOT/$f"); // @ unterdrückt open_basedir-Warnungen
    $add($ok1 || $ok2 ? 'ok' : 'fail', "Datei: $f", $ok1 || $ok2 ? 'gefunden' : 'FEHLT — Upload unvollständig?');
}

// --- 4. config.php ------------------------------------------------------------
$configFile = getenv('SMF_CONFIG') ?: "$ROOT/config.php";
if (!is_file($configFile)) {
    $add('warn', 'config.php', "nicht gefunden ($configFile) — config.sample.php kopieren und anpassen");
} else {
    $cfg = require $configFile;
    $add(is_array($cfg) ? 'ok' : 'fail', 'config.php', is_array($cfg) ? 'lesbar, liefert Array' : 'FEHLER: muss Array zurückgeben');
    if (is_array($cfg)) {
        $add(@is_writable($configFile) ? 'ok' : 'warn', 'config.php beschreibbar', @is_writable($configFile) ? 'ja' : 'nein (nur Info — Datei kann manuell gepflegt werden)');
        // --- 5. Datenbank-Verbindung -------------------------------------------
        $db = $cfg['db'] ?? [];
        $driver = $db['driver'] ?? 'mysql';
        try {
            $dsn = $driver === 'sqlite'
                ? ($db['dsn'] ?? "sqlite:$ROOT/smf.db")
                : ($db['dsn'] ?? sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'] ?? '127.0.0.1', $db['port'] ?? 3306, $db['name'] ?? 'socialmedialoader'));
            $pdo = new PDO($dsn, (string)($db['user'] ?? ''), (string)($db['pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            if ($driver === 'sqlite') {
                $dbFile = (string)($db['dsn'] ?? '');
                $path = str_starts_with($dbFile, 'sqlite:') ? substr($dbFile, 7) : $dbFile;
                $writable = @is_writable(dirname($path));
                $add($writable ? 'ok' : 'warn', 'Datenbank (SQLite)', "verbunden — Datei: $path, Verzeichnis beschreibbar: " . ($writable ? 'ja' : 'NEIN'));
            } else {
                $v = $pdo->query('SELECT VERSION()')->fetchColumn();
                $cs = $pdo->query("SHOW VARIABLES LIKE 'character_set_server'")->fetch();
                $add('ok', 'Datenbank (MySQL)', "verbunden — Server $v, charset_server: " . ($cs['Value'] ?? '?') . ' (utf8mb4 empfohlen)');
            }
        } catch (Throwable $e) {
            $add('fail', 'Datenbank-Verbindung', 'FEHLER: ' . $e->getMessage() . ' — Zugangsdaten/DB in config.php prüfen');
        }
        // --- 5b. Schema vorhanden? (install.php legt es an) ---------------------
        if (isset($pdo) && $pdo instanceof PDO) {
            $missing = [];
            foreach (['users', 'settings', 'feeds', 'items', 'widgets', 'login_throttle'] as $t) {
                if ($driver === 'sqlite') {
                    $q = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
                    $q->execute([$t]);
                    $exists = (bool)$q->fetch();
                } else {
                    // MySQL: SHOW TABLES LIKE erlaubt keine Platzhalter (?) — quoten
                    $q = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($t));
                    $exists = (bool)$q->fetch();
                }
                if (!$exists) {
                    $missing[] = $t;
                }
            }
            $add($missing === [] ? 'ok' : 'warn', 'Datenbankschema',
                $missing === [] ? 'alle Tabellen vorhanden' : 'fehlt: ' . implode(', ', $missing) . ' — /install.php aufrufen (legt Schema + Admin-Konto an, Datei danach löschen)');
        }
        $add(($cfg['base_url'] ?? '') !== '' ? 'ok' : 'warn', 'base_url in config.php', ($cfg['base_url'] ?? '') !== '' ? (string)$cfg['base_url'] : 'leer — Embed-Snippets im Admin zeigen falsche URL');
        $ck = (string)($cfg['cron_key'] ?? '');
        $add($ck !== '' && !str_starts_with($ck, 'bitte-aendern') ? 'ok' : 'warn', 'cron_key in config.php', $ck !== '' && !str_starts_with($ck, 'bitte-aendern') ? 'gesetzt' : 'leer/Beispielwert — Cron-Endpunkt wäre ungeschützt bzw. nicht konfiguriert');
    }
}

// --- 6. Schreibrechte ---------------------------------------------------------
$add(@is_writable($ROOT) ? 'ok' : 'warn', 'Repo-Root beschreibbar', @is_writable($ROOT) ? 'ja (config.php kann angelegt werden)' : 'nein — config.php manuell per SFTP anlegen');

// --- 7. Session (echter Test statt is_writable: Debian nutzt 1733 root:root,
//     da meldet is_writable() false, obwohl PHP schreiben darf) -----------------
$sp = session_save_path() ?: sys_get_temp_dir();
$probe = static function (string $dir): bool {
    if ($dir === '' || !@is_dir($dir)) { // @ unterdrückt open_basedir-Warnungen
        return false;
    }
    // tempnam() würde bei fehlendem Schreibrecht heimlich auf /tmp ausweichen — direkt fopen:
    $f = $dir . '/.smf_probe_' . bin2hex(random_bytes(4));
    $fh = @fopen($f, 'w');
    if ($fh === false) {
        return false;
    }
    fclose($fh);
    @unlink($f);
    return true;
};
$sessOk = $probe($sp);
$sessDetail = "$sp — " . ($sessOk ? 'beschreibbar (Datei-Test bestanden)' : 'nicht erreichbar/beschreibbar (z. B. open_basedir)');
if (!$sessOk) {
    // die App fällt automatisch auf das System-Tempverzeichnis zurück — das auch testen:
    $tmp = sys_get_temp_dir();
    if ($tmp !== '' && $tmp !== $sp && $probe($tmp)) {
        $sessOk = true;
        $sessDetail .= "; Fallback $tmp funktioniert (App wechselt automatisch dorthin)";
    } elseif (@session_start()) {
        $_SESSION['smf_check'] = 1;
        session_write_close();
        $sessOk = true;
        $sessDetail .= ' — Session-Test bestanden';
    }
}
$add($sessOk ? 'ok' : 'fail', 'Session-Speicher', $sessDetail
    . ($sessOk ? '' : ' — NICHT beschreibbar (Login geht nicht). Fix: sudo chgrp www-data /var/lib/php/sessions && sudo chmod 1733 /var/lib/php/sessions ODER session.save_path in .user.ini auf ein beschreibbares Verzeichnis setzen'));

// --- 8. Ausgehende HTTPS-Verbindung (Feed-Abruf) ------------------------------
$ch = curl_init('https://www.youtube.com/');
curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => true]);
curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$err = curl_error($ch);
// curl_close() ist seit PHP 8.0 ein No-Op (ab 8.5 deprecated) — Handle wird am Skriptende freigegeben
$add($code > 0 ? 'ok' : 'warn', 'Ausgehende HTTPS-Verbindung', $code > 0 ? "ok (HTTP $code von youtube.com) — Feeds abrufbar" : "FEHLER: $err — Firewall/Proxy? Feeds wären nicht erreichbar");

// --- 9. PHP-Einstellungen -----------------------------------------------------
$ob = (string)ini_get('open_basedir');
$add($ob === '' ? 'ok' : 'warn', 'open_basedir', $ob === '' ? 'nicht gesetzt' : "gesetzt: $ob — Session-Pfad und DB-Socket müssen innerhalb liegen");
$add(ini_get('display_errors') ? 'warn' : 'ok', 'display_errors', ini_get('display_errors') ? 'AN — in Produktion ausschalten!' : 'aus');
$ml = ini_get('memory_limit');
$mlBytes = (int)$ml * (str_ends_with($ml, 'G') ? 1024 ** 3 : (str_ends_with($ml, 'M') ? 1024 ** 2 : 1));
$add($mlBytes >= 128 * 1024 ** 2 || $ml === '-1' ? 'ok' : 'warn', 'memory_limit', "$ml (128M+ empfohlen)");
$add($web && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'ok' : ($web ? 'warn' : 'info'), 'HTTPS', $web ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'aktiv' : 'NICHT aktiv — Subdomain nur per HTTPS betreiben!') : 'CLI');

// --- 10. DocumentRoot ---------------------------------------------------------
if ($web) {
    $script = (string)realpath($_SERVER['SCRIPT_FILENAME']);
    $add(str_starts_with($script, (string)realpath("$ROOT/public")) ? 'ok' : 'warn', 'DocumentRoot',
        str_starts_with($script, (string)realpath("$ROOT/public")) ? 'zeigt auf public/ — korrekt' : 'zeigt NICHT auf public/ — in den Server-Einstellungen korrigieren (oder Root-.htaccess nutzen)');
}

// --- Ausgabe -------------------------------------------------------------------
$fails = count(array_filter($rows, static fn($r) => $r[0] === 'fail'));
$warns = count(array_filter($rows, static fn($r) => $r[0] === 'warn'));
$title = $fails === 0 ? 'Keine Fehler' . ($warns ? " ($warns Hinweise)" : '') : "$fails FEHLER";

if ($web) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>SocialMediaLoader — Server-Check</title><style>'
        . 'body{font-family:system-ui,sans-serif;max-width:52rem;margin:2rem auto;padding:0 1rem;color:#1c2430}'
        . 'table{width:100%;border-collapse:collapse}td,th{padding:.45rem .6rem;border-bottom:1px solid #e7ecf2;text-align:left;font-size:.92rem;vertical-align:top}'
        . 'th{background:#eef1f5}.ok{color:#1d6b2a;font-weight:700}.warn{color:#9a6a00;font-weight:700}.fail{color:#b02020;font-weight:700}.info{color:#5b6675;font-weight:700}'
        . 'h1{font-size:1.3rem}.sum{padding:.7rem 1rem;border-radius:.5rem;margin:1rem 0;font-weight:600}'
        . '.sum.ok{background:#e0f5e5;color:#1d6b2a}.sum.warn{background:#fdf3d7;color:#9a6a00}.sum.fail{background:#fde3e3;color:#b02020}'
        . 'code{background:#eef1f5;padding:.05rem .3rem;border-radius:.25rem}small{color:#5b6675}</style></head><body>'
        . '<h1>SocialMediaLoader — Server-Check</h1>'
        . '<div class="sum ' . ($fails ? 'fail' : ($warns ? 'warn' : 'ok')) . '">' . htmlspecialchars($title) . '</div>'
        . '<table><tr><th>Status</th><th>Prüfung</th><th>Detail</th></tr>';
    foreach ($rows as [$sev, $label, $detail]) {
        $s = strtoupper($sev);
        echo '<tr><td class="' . $sev . '">' . $s . '</td><td><strong>' . htmlspecialchars($label) . '</strong></td><td>' . htmlspecialchars($detail) . '</td></tr>';
    }
    echo '</table><p><small>PHP ' . htmlspecialchars(PHP_VERSION) . ' · ' . htmlspecialchars(PHP_SAPI) . ' · ' . date('Y-m-d H:i:s') . ' — diese Datei nach dem Check löschen!</small></p></body></html>';
} else {
    echo "SocialMediaLoader — Server-Check (" . date('Y-m-d H:i:s') . ")\n";
    foreach ($rows as [$sev, $label, $detail]) {
        printf("[%s] %s%s\n", strtoupper($sev), $label, $detail !== '' ? " — $detail" : '');
    }
    echo "\n$title\n";
}
exit($fails === 0 ? 0 : 1);
