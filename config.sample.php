<?php
// BITTE kopieren nach config.php und anpassen. config.php steht auf .gitignore
// und darf niemals eingecheckt werden (das Repo ist öffentlich!).
//
// Alle Netzwerk-Zugangsdaten können alternativ (und update-sicher) im Admin
// unter „Einstellungen" in der Datenbank gepflegt werden — DB-Wert überschreibt
// den Wert aus dieser Datei.

return [
    'db' => [
        // 'mysql' (Produktion) oder 'sqlite' (nur zum lokalen Testen)
        'driver' => 'mysql',
        // MySQL:
        'dsn'  => 'mysql:host=127.0.0.1;port=3306;dbname=socialmedialoader;charset=utf8mb4',
        'user' => 'smf_user',
        'pass' => 'db-passwort',
        // SQLite (zum Testen): 'driver' => 'sqlite', 'dsn' => 'sqlite:/pfad/zu/smf.db'
    ],

    'session_name' => 'SMFADMIN',

    // Wie lange gecachte Feed-Einträge gültig sind (Sekunden). 900 = 15 Min.
    'cache_ttl' => 900,

    // Öffentliche Basis-URL der Installation (ohne Slash am Ende), z. B. https://feed.example.com
    // Wird für die Embed-Snippets im Admin verwendet.
    'base_url' => 'https://feed.example.com',

    // Schlüssel für den Cron-Endpunkt public/cron.php?key=... (Web) bzw. `php public/cron.php` (CLI).
    'cron_key' => 'bitte-aendern-' . bin2hex(random_bytes(8)),

    // Button-/Akzentfarbe der Widgets (Default). Im Admin unter Einstellungen änderbar.
    'button_color' => '#00aada',

    // Netzwerk-Konfiguration. Leere Felder hier lassen sich im Admin nachtragen.
    'networks' => [
        // YouTube: RSS braucht keinen Key (Channel-ID UC... oder Legacy-User).
        // Für @handles wird api_key benötigt (Google Cloud Console -> YouTube Data API v3).
        'youtube' => [
            'base'    => 'https://www.youtube.com/feeds/videos.xml',
            'api_key' => '',
        ],
        // Vimeo: öffentlicher RSS, kein Key nötig.
        'vimeo' => [
            'base' => 'https://vimeo.com',
        ],
        // X/Twitter: Bearer Token aus dem Developer Portal (App -> Keys -> Bearer Token).
        'twitter' => [
            'api'    => 'https://api.twitter.com/2',
            'bearer' => '',
        ],
        // Facebook: Page Access Token (Graph API Explorer -> /me/accounts -> Page-Token,
        // langlebig machen). Seiten-ID als Feed-Kennung.
        'facebook' => [
            'graph'        => 'https://graph.facebook.com/v21.0',
            'access_token' => '',
        ],
        // Instagram: Graph API, Business/Creator-Account-ID als Feed-Kennung,
        // User- oder Page-Access-Token mit instagram_basic,instagram_manage_insights.
        'instagram' => [
            'graph'        => 'https://graph.facebook.com/v21.0',
            'access_token' => '',
        ],
        // LinkedIn: OAuth2-Access-Token (r_organization_social, Produkt „Share on LinkedIn“),
        // Organisations-ID als Kennung. Optional 'version' => '202501' für festen LinkedIn-Version-Header.
        'linkedin' => [
            'api'          => 'https://api.linkedin.com/v2',
            'access_token' => '',
            'version'      => '',
        ],
    ],
];
