<?php
declare(strict_types=1);

namespace SMF;

/** Gemeinsames Layout + Flash-Messages für die Admin-Seiten (public/admin/*). */
final class AdminPage
{
    public static function header(string $title, string $active = ''): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $nav = [
            'index.php'    => 'Dashboard',
            'feeds.php'    => 'Feeds',
            'widgets.php'  => 'Widgets',
            'settings.php' => 'Einstellungen',
        ];
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . Util::e($title) . ' · SocialMediaLoader</title>'
            . '<link rel="stylesheet" href="assets/admin.css"></head><body>'
            . '<header class="top"><span class="brand">SocialMediaLoader</span><nav>';
        foreach ($nav as $href => $label) {
            $cls = $href === $active ? ' class="active"' : '';
            echo '<a href="' . $href . '"' . $cls . '>' . Util::e($label) . '</a>';
        }
        echo '</nav><span class="who"><a href="about.php">Über</a> · <a href="account.php" class="who-user" title="Konto (Benutzername/Passwort)">' . Util::e($user['username'] ?? '') . '</a> · <a href="logout.php">Logout</a></span></header>'
            . '<main><h1>' . Util::e($title) . '</h1>'
            . self::flashHtml();
    }

    public static function footer(): void
    {
        echo '</main></body></html>';
    }

    public static function flash(string $type, string $msg): void
    {
        Auth::start();
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
    }

    public static function flashHtml(): string
    {
        Auth::start();
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        if (!$f) {
            return '';
        }
        return '<div class="flash ' . Util::e($f['type']) . '">' . Util::e($f['msg']) . '</div>';
    }
}
