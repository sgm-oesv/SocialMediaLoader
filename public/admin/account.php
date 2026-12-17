<?php
declare(strict_types=1);
// Konto-Seite: Benutzername + Passwort ändern (wird über den Username rechts oben erreicht).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;
use SMF\Csrf;
use SMF\Util;

Auth::requireLogin();
$user = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check($_POST['csrf'] ?? null);
    $newUser = trim((string)($_POST['new_username'] ?? ''));
    $pwOld = (string)($_POST['pw_old'] ?? '');
    $pwNew = (string)($_POST['pw_new'] ?? '');
    $pwNew2 = (string)($_POST['pw_new2'] ?? '');
    $msgs = [];
    if ($newUser !== '' && $newUser !== (string)$user['username']) {
        $res = Auth::changeUsername((int)$user['id'], $newUser);
        $msgs[] = $res === true ? 'Benutzername geändert.' : 'Benutzername nicht geändert: ' . $res;
    }
    if ($pwOld !== '' || $pwNew !== '' || $pwNew2 !== '') {
        if ($pwNew !== $pwNew2) {
            $msgs[] = 'Passwort nicht geändert: neues Passwort stimmt nicht überein.';
        } else {
            $res = Auth::changePassword((int)$user['id'], $pwOld, $pwNew);
            $msgs[] = $res === true ? 'Passwort geändert.' : 'Passwort nicht geändert: ' . $res;
        }
    }
    if (!$msgs) {
        $msgs[] = 'Nichts geändert.';
    }
    $type = str_starts_with($msgs[0], 'Benutzername geändert') || $msgs[0] === 'Passwort geändert.' ? 'ok' : (str_contains($msgs[0], 'nicht') ? 'error' : 'ok');
    AdminPage::flash($type, implode(' ', $msgs));
    header('Location: account.php');
    exit;
}

AdminPage::header('Konto', 'account.php');
?>
<div class="card">
<form method="post">
    <?= Csrf::field() ?>
    <h3>Benutzername</h3>
    <label for="nu">Benutzername (3–32 Zeichen: A–Z, a–z, 0–9, _ . -)</label>
    <input id="nu" type="text" name="new_username" maxlength="32" value="<?= Util::e($user['username']) ?>" required>
    <h3>Passwort ändern</h3>
    <label>Aktuelles Passwort <input type="password" name="pw_old" autocomplete="current-password"></label>
    <label>Neues Passwort (min. 8 Zeichen) <input type="password" name="pw_new" autocomplete="new-password"></label>
    <label>Neues Passwort wiederholen <input type="password" name="pw_new2" autocomplete="new-password"></label>
    <p class="muted">Passwort-Felder leer lassen = Passwort unverändert.</p>
    <button type="submit">Speichern</button>
</form>
</div>
<?php AdminPage::footer(); ?>
