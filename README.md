# SocialMediaLoader

PHP/MySQL-Tool, das Social-Media-Feeds lädt (YouTube, Vimeo, X/Twitter, Facebook, Instagram, LinkedIn),
in einer Datenbank cached und auf anderen Webseiten per **JavaScript-Widget** oder **iframe** ausgibt —
mit Admin-Login und Konfigurationsseiten (Funktionsumfang vergleichbar mit dem WordPress-Plugin *dw-social-feed*:
mehrere Feeds/Netzwerke, Avatar, Autor, Datum, Text, Bild, Likes, Permalink, Layouts Liste/Raster/Karussell,
hell/dunkel, Caching, mehrere Widgets mit jeweils eigenem Embed-Code).

## Aufbau

```
public/            ← DocumentRoot der Subdomain (z. B. feed.example.com)
  index.php        ← Startseite
  feed.php         ← JSON/JSONP-Endpunkt (widget.js)
  embed.php        ← iframe-Ausgabe (server-gerendertes HTML)
  widget.js        ← JS-Embed für Fremdseiten
  assets/widget.css
  install.php      ← einmaliges Setup (danach löschen!)
  cron.php         ← Feed-Refresh (Web ?key=… oder CLI)
  admin/           ← Login + Dashboard, Feeds, Widgets, Einstellungen
src/               ← Klassen (SMF\…): Db, Auth, Csrf, Http, FeedService, Widget, Feeds/*
sql/               ← schema.mysql.sql / schema.sqlite.sql
config.sample.php  ← Vorlage für config.php (nie einchecken!)
tests/             ← Fixtures + Smoke-Test (php tests/smoke.php)
```

## Voraussetzungen

- PHP **8.1+** mit Extensions: `curl`, `pdo_mysql`, `SimpleXML`/`dom`, `mbstring`, `json`, `session`
- MySQL 5.7+/8.0 (oder MariaDB); zum lokalen Testen geht auch SQLite (`pdo_sqlite`)
- Webserver mit PHP (Apache/Nginx), Subdomain zeigt auf **`public/`**

## Installation

1. Repo auf den Webserver laden (z. B. `git clone …` oder Upload per SFTP).
2. **DocumentRoot der Subdomain auf `public/`** setzen. Falls das nicht geht, liegt im Repo-Root
   eine `.htaccess`, die `src/`, `sql/`, `tests/`, `config.php` sperrt und nach `public/` routet.
3. `config.sample.php` nach **`config.php`** kopieren und anpassen:
   Datenbank-Zugangsdaten eintragen (MySQL-User mit Rechten auf eine eigene Datenbank anlegen,
   z. B. `CREATE DATABASE socialmedialoader CHARACTER SET utf8mb4; GRANT ALL ON socialmedialoader.* TO 'smf'@'localhost' IDENTIFIED BY '…';`),
   `base_url` auf die Subdomain setzen, `cron_key` auf einen Zufallsstring.
   `config.php` ist per `.gitignore` vom Repo ausgeschlossen — **niemals echte Secrets committen**.
4. `https://feed.example.com/install.php` aufrufen → Admin-Konto anlegen.
   **Danach `public/install.php` vom Server löschen.**
5. Admin-Login: `https://feed.example.com/admin/` → **Feeds** anlegen (pro Netzwerk die Kennung,
   siehe Platzhalter), Zugangsdaten unter **Einstellungen** eintragen → **Widgets** anlegen.
6. Embed-Code aus dem Widget kopieren (iframe oder JS) und auf der Zielseite einfügen.
7. Cron einrichten, damit Feeds regelmäßig aktualisiert werden, z. B. alle 15 Min.:
   `*/15 * * * * curl -s "https://feed.example.com/cron.php?key=DEIN_CRON_KEY" >/dev/null`
   (oder lokal: `php public/cron.php`).

## Feeds anlegen (Kennung pro Netzwerk)

| Netzwerk | Kennung | Zugangsdaten |
|---|---|---|
| YouTube | Channel-ID `UC…`, Legacy-User oder `@handle` | RSS ohne Key; `@handle` braucht YouTube-Data-API-v3-Key |
| Vimeo | Benutzername, `channels/<name>`, `groups/<name>` | öffentlicher RSS, kein Token |
| X/Twitter | `@benutzername` oder numerische User-ID | Bearer Token (Developer Portal, API v2) |
| Facebook | Seiten-ID/-Name | langlebiger Page Access Token (Graph API) |
| Instagram | numerische IG-Account-ID (Business/Creator) | Access Token mit `instagram_basic` |
| LinkedIn | Organisations-ID | OAuth2-Token mit `r_organization_social` (Produkt „Share on LinkedIn“). Der optionale Aufruf `/organizations/{id}` für den Anzeigenamen darf 403 liefern (`ACCESS_DENIED organizations.GET.NO_VERSION`) — dann wird die ID als Name verwendet, der Feed (`/ugcPosts`) funktioniert trotzdem. 403 *bei* `/ugcPosts` heißt: Produkt „Share on LinkedIn“ noch nicht freigeschaltet oder du bist nicht Admin der Seite. |

## Embed auf einer anderen Webseite

**iframe** (einfach, isoliert):
```html
<iframe src="https://feed.example.com/embed.php?token=DEIN_TOKEN" width="100%" height="600" style="border:0" loading="lazy"></iframe>
```

**JavaScript** (live im Seitenlayout, XSS-sicher gerendert; lädt sein Stylesheet `assets/widget.css` automatisch nach — kein extra `<link>` nötig):
```html
<div id="smf-feed"></div>
<script src="https://feed.example.com/widget.js?token=DEIN_TOKEN"
        data-target="#smf-feed" data-layout="grid" data-theme="light" async></script>
```
Karten: Bild randvoll oben (16:9, Link öffnet extern in neuem Fenster), dann Quelle-Label (Badge) + Datum mit kleinem Abstand darüber, Headline (erste Textzeile) fett, kompakter Text (ab 140 Zeichen inline „mehr >>“ zum Ausklappen), Button „Beitrag ansehen“ öffnet eine Lightbox (YouTube/Vimeo als Video-Embed, sonst Bild + Volltext + Likes + Link „auf der Plattform öffnen“ im neuen Tab; Strg+Klick öffnet direkt den Link). `grid` = Masonry-Spalten, erste Karte pro Spalte um zufällige 20–80 px versetzt (keine glatte Oberkante).
`data-layout`: `list` | `grid` | `carousel` · `data-theme`: `light` | `dark` · optional `data-limit="1..50"`. Bilder werden mit `referrerpolicy="no-referrer"` geladen (umgeht Hotlink-Schutz von Facebook/Instagram). `grid` ist Masonry (CSS-Spalten, `column-width: 240px`): Kacheln behalten ihre natürliche Höhe und reihen sich ohne Whitespace an; in `grid`/`carousel` zusätzlich versetzter Start (stabil pro Beitrag, 0–24 px). Button-Farbe im Admin unter **Einstellungen** einstellbar (Default `#00aada`, als `--accent` auf das Widget gesetzt).

**JSON/JSONP** direkt: `feed.php?token=DEIN_TOKEN` bzw. `&callback=meineFunktion`.

Layout/Theme lassen sich auch per URL überschreiben: `embed.php?token=…&layout=carousel&theme=dark`.

## Sicherheit

- Admin: `password_hash`/`password_verify`, Session-Cookies `httponly` + `samesite=Lax` (+ `secure` hinter HTTPS),
  Session-ID-Regeneration nach Login, IP-Throttle nach 5 Fehlversuchen (15 Min. Sperre), CSRF-Token auf allen POSTs.
- Alle Feed-Inhalte (fremde Daten!) werden per `htmlspecialchars` escaped ausgegeben; widget.js rendert per
  `textContent` (kein `innerHTML` mit Feed-Daten); URLs auf `https?://` geprüft; iframe-Seite mit CSP.
- Öffentliche Endpunkte nur über den 64-stelligen Widget-Token erreichbar; `cron.php` nur mit Cron-Key.
- PDO mit Prepared Statements überall; `display_errors` aus.
- Repo ist **öffentlich**: Niemals `config.php` oder echte Tokens committen (`.gitignore` schützt davor).
- Immer **HTTPS** betreiben.

## Betrieb

- Feeds werden bei Abruf der Embeds automatisch refresht, sobald die Cache-TTL abgelaufen ist
  (Standard 900 s, einstellbar), plus manueller „Alle aktualisieren“-Button und Cron-Endpunkt.
- Rohdaten der API-Antworten liegen in `items.raw` (JSON) — eigene Auswertungen möglich.
- SQLite statt MySQL nur für lokale Tests: in `config.php` `driver => 'sqlite'` + `dsn => 'sqlite:…'`.

## Troubleshooting

- **500 bei install.php / `PDOException 1064 near '?'` in Db.php**: behoben — MySQL erlaubt bei
  `SHOW TABLES LIKE` keine Platzhalter; ab diesem Commit wird gequotet.
- **DocumentRoot**: Idealerweise zeigen die Subdomain-Einstellungen (z. B. Plesk) direkt auf **`public/`**.
  Läuft das Repo selbst als DocumentRoot, muss `AllowOverride All` aktiv sein, damit die Root-`.htaccess`
  `src/`, `sql/`, `config.php` sperrt. Aufruf dann trotzdem `https://…/install.php` (ohne `/public/`).
- **check.php meldet „Session-Speicher nicht beschreibbar“**: Auf Debian/Ubuntu ist
  `/var/lib/php/sessions` mit `1733 root:root` der Normalzustand — PHP darf dort trotzdem
  Session-Dateien anlegen (Check testet das per echtem Datei-Anlegen, nicht per `is_writable`).
  Falls es wirklich nicht geht:
  `sudo chgrp www-data /var/lib/php/sessions && sudo chmod 1733 /var/lib/php/sessions`
  oder per `.user.ini` im DocumentRoot: `session.save_path=/home/DEINUSER/tmp/sessions`
  (Verzeichnis anlegen und dem Webserver-User übereignen). Die App fällt automatisch auf das
  System-Tempverzeichnis zurück, wenn der Pfad nicht beschreibbar ist.
- **„config.php fehlt“ / leere Seite**: `config.sample.php` nach `config.php` kopieren, DB-Zugang eintragen.
- **Admin-Login leitet immer auf install.php um / „DB-Aufbau fehlt“**: `https://feed.example.com/install.php`
  aufrufen — legt Schema + Admin-Konto an. Datei danach löschen.
- **Widget zeigt „widget not found“**: Token falsch kopiert oder Widget gelöscht — im Admin unter Widgets
  den aktuellen Token/Snippet kopieren. check.php zeigt, ob das Schema steht.
- **Feeds melden Fehler**: Token/Kennung in den Admin-Einstellungen prüfen; in check.php muss
  „Ausgehende HTTPS-Verbindung“ OK sein (sonst blockiert eine Firewall die API-Abrufe).
- **Cron liefert 401**: `cron_key` in config.php bzw. Admin-Einstellungen gesetzt? Aufruf: `cron.php?key=DEIN_CRON_KEY`.

## Entwicklung / Tests

```
php tests/smoke.php    # startet Fixture- + App-Server, testet Login, Feeds, JSON, iframe, Cron (SQLite)
```
