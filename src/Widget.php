<?php
declare(strict_types=1);

namespace SMF;

/** Widgets (Embed-Konfigurationen) laden + Ausgabe rendern (JSON + HTML fürs iframe). */
final class Widget
{
    public static function byToken(string $token): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM widgets WHERE token = ?');
        $st->execute([$token]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /** @return array{widget:array<string,mixed>,items:list<array<string,mixed>>} */
    public static function payload(array $widget, ?int $limit = null): array
    {
        return [
            'widget' => [
                'name'         => (string)$widget['name'],
                'layout'       => (string)$widget['layout'],
                'theme'        => (string)$widget['theme'],
                'button_color' => Settings::buttonColor(),
            ],
            'items' => FeedService::widgetItems($widget, $limit),
        ];
    }

    /** Komplettes HTML-Dokument fürs iframe (embed.php). Alle Feed-Daten escaped. */
    public static function renderDoc(array $widget, string $layout, string $theme): string
    {
        $items = FeedService::widgetItems($widget);
        $css = (string)file_get_contents(__DIR__ . '/../public/assets/widget.css');
        $accent = Settings::buttonColor(); // validiertes Hex — überschreibt --accent
        $name = Util::e($widget['name']);
        $layout = in_array($layout, ['list', 'grid', 'carousel'], true) ? $layout : (string)$widget['layout'];
        $theme = in_array($theme, ['light', 'dark'], true) ? $theme : (string)$widget['theme'];
        $html = self::itemsHtml($items, $widget, $layout);
        // Widget-Name wird NICHT mehr oben ausgegeben (nur noch als <title> der iframe-Seite)

        return '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta http-equiv="Content-Security-Policy" content="default-src \'self\'; img-src https: http: data:; style-src \'self\' \'unsafe-inline\'; script-src \'unsafe-inline\'">'
            . '<title>' . $name . '</title>'
            . '<style>' . $css . '</style>'
            . '<style>.smf-widget{--accent:' . $accent . '}</style></head><body class="smf-body">'
            . '<div class="smf-widget smf-layout-' . Util::e($layout) . ' smf-theme-' . Util::e($theme) . '">'
            . '<div class="smf-items">' . $html . '</div>'
            . '<footer class="smf-foot"><a href="https://github.com/sgm-oesv/SocialMediaLoader" target="_blank" rel="noopener noreferrer">SocialMediaLoader</a></footer>'
            . '</div></body></html>';
    }

    /** @param list<array<string,mixed>> $items @param array<string,mixed> $widget */
    public static function itemsHtml(array $items, array $widget, string $layout = 'list'): string
    {
        if (!$items) {
            return '<p class="smf-empty">Zurzeit keine Beiträge.</p>';
        }
        $showImages = (int)($widget['show_images'] ?? 1);
        $showLikes  = (int)($widget['show_likes'] ?? 1);
        $showNet    = (int)($widget['show_network'] ?? 1);
        $labels = FeedService::networkLabels();
        $out = '';
        foreach ($items as $it) {
            $link = $it['permalink'] !== '' ? $it['permalink'] : '#';
            // Versetzte Kacheln in grid/carousel: stabiler Versatz pro Beitrag (ID % 25 px)
            $style = in_array($layout, ['grid', 'carousel'], true)
                ? ' style="margin-top:' . (((int)$it['id']) % 25) . 'px"'
                : '';
            $out .= '<article class="smf-item smf-net-' . Util::e($it['network']) . '"' . $style . '>';
            // 1) Bild zuerst, randvoll bis zur Oberkante der Karte (full-bleed via CSS)
            if ($showImages && $it['image_url'] !== '') {
                $out .= '<a class="smf-img" href="' . Util::e($link) . '" target="_blank" rel="noopener noreferrer">'
                    . '<img src="' . Util::e($it['image_url']) . '" alt="' . Util::e($it['author_name']) . '" loading="lazy" referrerpolicy="no-referrer"></a>';
            }
            // 2) Quelle-Label (Badge) — darüber steht nichts mehr außer ggf. dem Bild
            $out .= '<header class="smf-item-head"><div class="smf-meta">'
                . ($showNet ? '<span class="smf-badge">' . Util::e($labels[$it['network']] ?? $it['network']) . '</span>' : '')
                . '<time class="smf-time" datetime="' . Util::e($it['published_at']) . '">' . Util::e($it['time_ago']) . '</time>'
                . '</div></header>';
            // 3) Text kompakt (~50 %)
            if ($it['content'] !== '') {
                $out .= '<div class="smf-content">' . nl2br(Util::e(Util::truncate($it['content'], 300))) . '</div>';
            }
            $out .= '<footer class="smf-item-foot">'
                . '<a class="smf-btn" href="' . Util::e($link) . '" target="_blank" rel="noopener noreferrer">Beitrag ansehen</a>'
                . ($showLikes && $it['likes'] > 0 ? ' <span class="smf-likes">♥ ' . (int)$it['likes'] . '</span>' : '')
                . '</footer></article>';
        }
        return $out;
    }
}
