<?php
declare(strict_types=1);

namespace SMF;

/**
 * Schlüssel/Wert-Speicher in der DB (JSON-kodiert). DB-Wert schlägt config.php.
 * Globale Keys: cache_ttl, base_url, cron_key, Tokens (network.*).
 * Widget-spezifische Einstellungen liegen in `widget_opts` (JSON: widgetId => Optionen).
 */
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

    // ------------------------------------------------------------------
    // Widget-Optionen (pro Widget in `widget_opts`), Fallback: globale Keys
    // ------------------------------------------------------------------

    /** @return array<string,mixed> rohe Widget-Optionen */
    private static function wOptAll(int $widgetId): array
    {
        $all = self::get('widget_opts', []);
        if (is_array($all) && isset($all[$widgetId]) && is_array($all[$widgetId])) {
            return $all[$widgetId];
        }
        return [];
    }

    /** @param array<string,mixed> $opts sanitizede Widget-Optionen komplett speichern */
    public static function setWidgetOpts(int $widgetId, array $opts): void
    {
        $all = self::get('widget_opts', []);
        if (!is_array($all)) {
            $all = [];
        }
        $all[$widgetId] = $opts;
        self::set('widget_opts', $all);
    }

    /** @return array<string,int> */
    private static function sanitizeWeights($w): array
    {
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

    /** @return list<array{network:string,label:string,url:string}> */
    private static function sanitizeSocials(?array $map): array
    {
        if ($map === null) {
            return self::socialsGlobal();
        }
        $out = [];
        $labels = FeedService::networkLabels();
        foreach (FeedService::networks() as $n) {
            $url = trim((string)($map[$n] ?? ''));
            if (preg_match('#^https?://#i', $url)) {
                $out[] = ['network' => $n, 'label' => $labels[$n] ?? $n, 'url' => $url];
            }
        }
        return $out ?: self::socialsGlobal();
    }

    /** @return list<int> 1-basierte Positionen (0 = letzte Stelle), sanitized; $default wenn leer/ungültig */
    private static function sanitizePositions($raw, array $default): array
    {
        $positions = [];
        if (is_array($raw)) {
            foreach ($raw as $p) {
                $p = (int)$p;
                if ($p >= 0 && $p <= 50 && !in_array($p, $positions, true)) {
                    $positions[] = $p;
                }
            }
        } elseif (is_string($raw) && $raw !== '') {
            foreach (preg_split('/[,;]/', $raw) as $p) {
                $p = (int)trim($p);
                if ($p >= 0 && $p <= 50 && !in_array($p, $positions, true)) {
                    $positions[] = $p;
                }
            }
        } else {
            $positions = $default;
        }
        sort($positions);
        return $positions;
    }

    /** @return array{enabled:bool,action:string,title:string,email_name:string,hidden:string,positions:list<int>,success_text:string} */
    private static function sanitizeNewsletter(array $nl): array
    {
        $g = self::newsletterGlobal();
        $positions = self::sanitizePositions($nl['positions'] ?? null, $g['positions']);
        if (!$positions) {
            $positions = [0];
        }
        $emailName = (string)($nl['email_name'] ?? $g['email_name']);
        $title = trim((string)($nl['title'] ?? $g['title']));
        $success = trim((string)($nl['success_text'] ?? $g['success_text']));
        return [
            'enabled'      => array_key_exists('enabled', $nl) ? (bool)$nl['enabled'] : $g['enabled'],
            'action'       => array_key_exists('action', $nl) ? (string)$nl['action'] : $g['action'],
            'title'        => $title !== '' ? $title : 'Newsletteranmeldung',
            'email_name'   => preg_match('/^[A-Za-z0-9_\[\]-]+$/', $emailName) ? $emailName : 'email',
            'hidden'       => (string)($nl['hidden'] ?? $g['hidden']),
            'positions'    => $positions,
            'success_text' => $success !== '' ? $success : 'Anmeldung erfolgreich. Bitte prüfe deine E-Mails um die Anmeldung abzuschließen.',
        ];
    }

    /**
     * Komplette, sanitizede Widget-Optionen (Widget-Einstellungen > globale Defaults).
     * @return array{max_width:int,align:string,button_color:string,max_columns:int,stagger:bool,load_more:int,initial_items:int,social_positions:list<int>,weights:array<string,int>,socials:list<array{network:string,label:string,url:string}>,newsletter:array}
     */
    public static function widgetOpts(int $widgetId): array
    {
        $o = self::wOptAll($widgetId);
        $bc = strtolower((string)($o['button_color'] ?? self::get('button_color', '')));
        $align = $o['align'] ?? 'left';
        $weights = array_key_exists('weights', $o) ? $o['weights'] : self::get('network_weights', []);
        return [
            'max_width'    => max(0, min(2000, (int)($o['max_width'] ?? 1500))), // 0 = unbegrenzt; Default 1500 px
            'align'        => in_array($align, ['left', 'center', 'right'], true) ? $align : 'left',
            'button_color' => preg_match('/^#[0-9a-f]{6}$/', $bc) ? $bc : '#00aada',
            'max_columns'  => max(0, min(6, (int)($o['max_columns'] ?? self::get('max_columns', 0)))),
            'stagger'      => array_key_exists('stagger', $o) ? (bool)$o['stagger'] : (bool)self::get('stagger', true),
            'load_more'    => max(1, min(50, (int)($o['load_more_batch'] ?? self::get('load_more_batch', 10)))),
            'initial_items' => max(0, min(50, (int)($o['initial_items'] ?? self::get('initial_items', 0)))), // 0 = „Beiträge pro Ausgabe“ des Widgets
            'social_positions' => self::sanitizePositions($o['social_positions'] ?? self::get('social_positions', ''), []), // leer = Standard (2. + vor-vorletzte Stelle)
            'weights'      => self::sanitizeWeights($weights),
            'socials'      => self::sanitizeSocials(array_key_exists('socials', $o) ? $o['socials'] : null),
            'newsletter'   => self::sanitizeNewsletter(is_array($o['newsletter'] ?? null) ? $o['newsletter'] : []),
        ];
    }

    // ------------------------------------------------------------------
    // Öffentliche Getter (optional pro Widget, sonst global)
    // ------------------------------------------------------------------

    /** Button-/Akzentfarbe als validiertes Hex (#rrggbb), Default #00aada. */
    public static function buttonColor(?int $widgetId = null): string
    {
        if ($widgetId !== null) {
            return self::widgetOpts($widgetId)['button_color'];
        }
        $c = strtolower((string)self::get('button_color', smf_config()['button_color'] ?? '#00aada'));
        return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : '#00aada';
    }

    /** Kanal-Gewichtung in % (0-100) pro Netzwerk; leer/alle 0 = gleichmäßig. @return array<string,int> */
    public static function weights(?int $widgetId = null): array
    {
        if ($widgetId !== null) {
            return self::widgetOpts($widgetId)['weights'];
        }
        return self::sanitizeWeights(self::get('network_weights', []));
    }

    /** Anzeige-Optionen (max. Spalten, Stagger, Load-more-Batch). @return array{max_columns:int,stagger:bool,load_more:int} */
    public static function display(?int $widgetId = null): array
    {
        if ($widgetId !== null) {
            $o = self::widgetOpts($widgetId);
            return ['max_columns' => $o['max_columns'], 'stagger' => $o['stagger'], 'load_more' => $o['load_more']];
        }
        return [
            'max_columns' => max(0, min(6, (int)self::get('max_columns', 0))),
            'stagger'     => (bool)self::get('stagger', true),
            'load_more'   => max(1, min(50, (int)self::get('load_more_batch', 10))),
        ];
    }

    /** Newsletter-Einbindung im Widget. */
    public static function newsletter(?int $widgetId = null): array
    {
        if ($widgetId !== null) {
            return self::widgetOpts($widgetId)['newsletter'];
        }
        return self::newsletterGlobal();
    }

    /** @return array{enabled:bool,action:string,title:string,email_name:string,hidden:string,positions:list<int>,success_text:string} */
    private static function newsletterGlobal(): array
    {
        $title = trim((string)self::get('newsletter_title', 'Newsletteranmeldung'));
        $emailName = (string)self::get('newsletter_email_name', 'email');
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
            'positions'    => $positions,
            'success_text' => $success !== '' ? $success : 'Anmeldung erfolgreich. Bitte prüfe deine E-Mails um die Anmeldung abzuschließen.',
        ];
    }

    /** Konfigurierte Social-Media-Links pro Kanal (nur gültige http(s)-URLs). @return list<array{network:string,label:string,url:string}> */
    public static function socials(?int $widgetId = null): array
    {
        if ($widgetId !== null) {
            return self::widgetOpts($widgetId)['socials'];
        }
        return self::socialsGlobal();
    }

    /** @return list<array{network:string,label:string,url:string}> */
    private static function socialsGlobal(): array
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
