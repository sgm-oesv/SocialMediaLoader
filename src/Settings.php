<?php
declare(strict_types=1);

namespace SMF;

/** Schlüssel/Wert-Speicher in der DB (JSON-kodiert). DB-Wert schlägt config.php. */
final class Settings
{
    /** @return mixed */
    public static function get(string $key, $default = null)
    {
        $st = Db::pdo()->prepare('SELECT value FROM settings WHERE `key` = ?');
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row) {
            return $default;
        }
        $decoded = json_decode($row['value'], true);
        return ($decoded === null && $row['value'] !== 'null') ? $row['value'] : $decoded;
    }

    /** @param mixed $value */
    public static function set(string $key, $value): void
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (Db::driver() === 'sqlite') {
            $st = Db::pdo()->prepare('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value');
        } else {
            $st = Db::pdo()->prepare('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
        }
        $st->execute([$key, $json]);
    }

    public static function cacheTtl(): int
    {
        return max(0, (int)self::get('cache_ttl', smf_config()['cache_ttl'] ?? 900));
    }

    public static function baseUrl(): string
    {
        return rtrim((string)self::get('base_url', smf_config()['base_url'] ?? ''), '/');
    }

    public static function cronKey(): string
    {
        return (string)self::get('cron_key', smf_config()['cron_key'] ?? '');
    }

    /** Button-/Akzentfarbe als validiertes Hex (#rrggbb), Default #00aada. */
    public static function buttonColor(): string
    {
        $c = strtolower((string)self::get('button_color', smf_config()['button_color'] ?? '#00aada'));
        return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : '#00aada';
    }

    /** Kanal-Gewichtung in % (0-100) pro Netzwerk; leer/alle 0 = gleichmäßige Verteilung. @return array<string,int> */
    public static function weights(): array
    {
        $w = self::get('network_weights', []);
        if (!is_array($w)) {
            return [];
        }
        $out = [];
        foreach (FeedService::networks() as $n) {
            $v = (int)($w[$n] ?? 0);
            if ($v > 0) {
                $out[$n] = min(100, $v);
            }
        }
        return $out;
    }

    /** Pro-Widget Anzeige-Optionen (JSON in settings, kein Schema-Eingriff). @return array{max_width:int,align:string} */
    public static function widgetOpts(int $widgetId): array
    {
        $all = self::get('widget_opts', []);
        if (!is_array($all)) {
            $all = [];
        }
        $o = $all[$widgetId] ?? [];
        if (!is_array($o)) {
            $o = [];
        }
        $align = $o['align'] ?? 'left';
        return [
            'max_width' => max(0, min(2000, (int)($o['max_width'] ?? 1500))), // 0 = unbegrenzt; Default 1500 px
            'align'     => in_array($align, ['left', 'center', 'right'], true) ? $align : 'left',
        ];
    }

    public static function setWidgetOpts(int $widgetId, int $maxWidth, string $align): void
    {
        $all = self::get('widget_opts', []);
        if (!is_array($all)) {
            $all = [];
        }
        $all[$widgetId] = [
            'max_width' => max(0, min(2000, $maxWidth)),
            'align'     => in_array($align, ['left', 'center', 'right'], true) ? $align : 'left',
        ];
        self::set('widget_opts', $all);
    }

    /** Anzeige-Defaults fürs Widget (Admin-Einstellungen). @return array{max_columns:int,stagger:bool,initial_items:int,load_more:int} */
    public static function display(): array
    {
        return [
            'max_columns'   => max(0, min(6, (int)self::get('max_columns', 0))),       // 0 = automatisch
            'stagger'       => (bool)self::get('stagger', true),                      // zufällige Sprünge (20-80 px) an/aus
            'initial_items' => max(0, min(50, (int)self::get('initial_items', 0))), // 0 = pro Widget (items_per_page), sonst globaler Override
            'load_more'     => max(1, min(50, (int)self::get('load_more_batch', 10))), // Posts pro Klick auf „Weitere laden …“
        ];
    }

    /** Newsletter-Einbindung im Widget. @return array{enabled:bool,action:string,title:string,email_name:string,hidden:string,positions:list<int>} */
    public static function newsletter(): array
    {
        $title = trim((string)self::get('newsletter_title', 'Newsletteranmeldung'));
        $emailName = (string)self::get('newsletter_email_name', 'email');
        // Positionen komma-separiert (z. B. "1,5"); 0/leer = nur letztes Element; Legacy: newsletter_position (int)
        $raw = (string)self::get('newsletter_positions', (string)self::get('newsletter_position', '0'));
        $positions = [];
        foreach (preg_split('/[,;]/', $raw) as $p) {
            $p = (int)trim($p);
            if ($p >= 0 && $p <= 50 && !in_array($p, $positions, true)) {
                $positions[] = $p;
            }
        }
        if (!$positions) {
            $positions = [0];
        }
        sort($positions);
        $success = trim((string)self::get('newsletter_success_text', ''));
        return [
            'enabled'      => (bool)self::get('newsletter_enabled', false),
            'action'       => (string)self::get('newsletter_action', ''),
            'title'        => $title !== '' ? $title : 'Newsletteranmeldung',
            'email_name'   => preg_match('/^[A-Za-z0-9_\[\]-]+$/', $emailName) ? $emailName : 'email',
            'hidden'       => (string)self::get('newsletter_hidden', ''),
            'positions'    => $positions, // 1-basiert; 0 = letztes Element
            'success_text' => $success !== '' ? $success : 'Anmeldung erfolgreich. Bitte prüfe deine E-Mails um die Anmeldung abzuschließen.',
        ];
    }

    /** Konfigurierte Social-Media-Links pro Kanal (nur Kanäle mit gültiger http(s)-URL). @return list<array{network:string,label:string,url:string}> */
    public static function socials(): array
    {
        $out = [];
        $labels = FeedService::networkLabels();
        foreach (FeedService::networks() as $n) {
            $url = trim((string)(FeedService::networkConfig($n)['social_url'] ?? ''));
            if (preg_match('#^https?://#i', $url)) {
                $out[] = ['network' => $n, 'label' => $labels[$n] ?? $n, 'url' => $url];
            }
        }
        return $out;
    }
}
