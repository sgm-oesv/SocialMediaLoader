<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\Auth;
use SMF\Csrf;
use SMF\Db;
use SMF\Util;

Auth::start();
$error = '';

if (Db::tableExists('users') && (int)Db::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    header('Location: ../install.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Csrf::check($_POST['csrf'] ?? null);
        $ok = Auth::attempt(trim((string)($_POST['username'] ?? '')), (string)($_POST['password'] ?? ''));
        if ($ok) {
            header('Location: index.php');
            exit;
        }
        $error = 'Benutzername oder Passwort falsch (ggf. ist die IP nach 5 Fehlversuchen 15 Min. gesperrt).';
    } catch (\Throwable $e) {
        $error = $e->getMessage();
    }
}
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login · SocialMediaLoader</title>
<link rel="stylesheet" href="assets/admin.css">
<style>body{display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
.login{width:22rem;background:#fff;border:1px solid #dde3ea;border-radius:.7rem;padding:1.5rem 1.75rem}</style>
</head>
<body>
<form class="login" method="post">
    <h1>SocialMediaLoader</h1>
    <?php if ($error !== ''): ?><div class="flash err"><?= Util::e($error) ?></div><?php endif; ?>
    <?= Csrf::field() ?>
    <label for="u">Benutzername</label>
    <input id="u" type="text" name="username" required autocomplete="username" autofocus>
    <label for="p">Passwort</label>
    <input id="p" type="password" name="password" required autocomplete="current-password">
    <button type="submit">Anmelden</button>
</form>
</body>
</html>
