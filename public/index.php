<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

use SMF\Auth;
use SMF\Db;
use SMF\Settings;
use SMF\Util;

$installed = Db::tableExists('users');
$base = Util::e(Settings::baseUrl());
$user = Auth::user();
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SocialMediaLoader</title>
<style>
body{font-family:system-ui,sans-serif;max-width:44rem;margin:3rem auto;padding:0 1rem;color:#1c2430;line-height:1.5}
a{color:#0b5fff}code{background:#eef1f5;padding:.1rem .35rem;border-radius:.25rem}
.box{border:1px solid #dde3ea;border-radius:.6rem;padding:1rem 1.25rem;margin:1rem 0}
</style>
</head>
<body>
<h1>SocialMediaLoader</h1>
<p>lädt Social-Media-Feeds (YouTube, Vimeo, X/Twitter, Facebook, Instagram, LinkedIn),
cached sie in MySQL und gibt sie per <strong>JavaScript-Widget</strong> oder <strong>iframe</strong> auf anderen Seiten aus.</p>
<div class="box">
<?php if (!$installed): ?>
    <strong>Noch nicht installiert.</strong>
    <a href="install.php">Jetzt einrichten</a> (legt Schema an und erstellt das Admin-Konto).
<?php else: ?>
    <?php if ($user): ?>
        <a href="admin/index.php">Zum Admin-Bereich</a>
    <?php else: ?>
        <a href="admin/login.php">Admin-Login</a>
    <?php endif; ?>
    <p>Basis-URL für Embeds: <code><?= $base !== '' ? $base : '(in den Einstellungen hinterlegen)' ?></code></p>
<?php endif; ?>
</div>
<p><small>Endpunkte: <code>feed.php?token=…</code> (JSON/JSONP), <code>embed.php?token=…</code> (iframe),
<code>widget.js?token=…</code> (JS-Embed), <code>cron.php?key=…</code> (Refresh). Doku: README.md</small></p>
</body>
</html>
