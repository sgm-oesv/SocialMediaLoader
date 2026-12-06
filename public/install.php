<?php
declare(strict_types=1);
// Einmaliges Setup: legt das Schema an und erstellt das Admin-Konto.
// Danach diese Datei vom Server löschen (siehe README)!
require dirname(__DIR__) . '/src/bootstrap.php';

use SMF\Auth;
use SMF\Csrf;
use SMF\Db;
use SMF\Util;

Auth::start();

$already = Db::tableExists('users')
    && (int)Db::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already) {
    try {
        Csrf::check($_POST['csrf'] ?? null);
    } catch (\Throwable $e) {
        $error = $e->getMessage();
    }
    $user = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');
    if ($error === '') {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $user)) {
            $error = 'Benutzername: 3–64 Zeichen aus A–Z a–z 0–9 _ . -';
        } elseif (strlen($pass) < 8) {
            $error = 'Passwort: mindestens 8 Zeichen.';
        } elseif ($pass !== $pass2) {
            $error = 'Passwörter stimmen nicht überein.';
        } else {
            Db::installSchema();
            $st = Db::pdo()->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)');
            $st->execute([$user, password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
            Auth::attempt($user, $pass);
            header('Location: admin/index.php');
            exit;
        }
    }
}

if ($already) {
    http_response_code(403);
    exit('Bereits installiert — bitte install.php vom Server löschen.');
}
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>SocialMediaLoader — Installation</title>
<style>
body{font-family:system-ui,sans-serif;max-width:26rem;margin:3rem auto;padding:0 1rem;color:#1c2430}
label{display:block;margin:.8rem 0 .2rem;font-weight:600}input{width:100%;padding:.5rem;border:1px solid #c6cedb;border-radius:.4rem;font-size:1rem}
button{margin-top:1rem;padding:.55rem 1.2rem;background:#0b5fff;color:#fff;border:0;border-radius:.4rem;font-size:1rem;cursor:pointer}
.err{background:#fde3e3;color:#b02020;padding:.5rem .8rem;border-radius:.4rem;margin-bottom:1rem}
</style>
</head>
<body>
<h1>SocialMediaLoader — Installation</h1>
<p>Legt das Datenbankschema an und erstellt das Admin-Konto.</p>
<?php if ($error !== ''): ?><div class="err"><?= Util::e($error) ?></div><?php endif; ?>
<form method="post">
    <?= Csrf::field() ?>
    <label for="u">Admin-Benutzername</label>
    <input id="u" name="username" required autocomplete="username" value="<?= Util::e($_POST['username'] ?? 'admin') ?>">
    <label for="p">Passwort (min. 8 Zeichen)</label>
    <input id="p" type="password" name="password" required autocomplete="new-password">
    <label for="p2">Passwort wiederholen</label>
    <input id="p2" type="password" name="password2" required autocomplete="new-password">
    <button type="submit">Installieren</button>
</form>
</body>
</html>
