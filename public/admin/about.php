<?php
declare(strict_types=1);
// „Über“-Seite: Kurzbeschreibung des Tools.
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\AdminPage;
use SMF\Auth;

Auth::requireLogin();
AdminPage::header('Über', 'about.php');
?>
<div class="card">
    <p><strong>SocialMediaLoader</strong> sammelt Social-Media-Beiträge (YouTube, Vimeo, X/Twitter,
    Facebook, Instagram, LinkedIn) per API/RSS, cached sie in der Datenbank und gibt sie als
    konfigurierbares JavaScript-Widget auf der eigenen Website aus — mit Kanal-Gewichtung,
    „Weitere laden“, Social-Media-Links („Folge uns …“), Newsletter-Anmeldung und Lightbox-Vorschau.</p>
    <p>Der Admin-Bereich verwaltet Feeds, Widgets, Einstellungen und das Konto
    (Benutzername/Passwort änderbar über den Usernamen rechts oben).</p>
    <p class="muted">Dieses Tool ist eines der ersten KI-Programmierprojekte von mir
    im Auftrag des OeSV (Österreichischer Segelverband).</p>
</div>
<?php AdminPage::footer(); ?>
