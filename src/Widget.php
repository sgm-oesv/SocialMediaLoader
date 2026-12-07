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
            . '<meta http-equiv="Content-Security-Policy" content="default-src \'self\'; script-src \'self\' \'unsafe-inline\'; style-src \'self\' \'unsafe-inline\'; img-src https: http: data:; frame-src https://www.youtube-nocookie.com https://player.vimeo.com">'
            . '<title>' . $name . '</title>'
            . '<style>' . $css . '</style>'
            . '<style>.smf-widget{--accent:' . $accent . '}</style></head><body class="smf-body">'
            . '<div class="smf-widget smf-layout-' . Util::e($layout) . ' smf-theme-' . Util::e($theme) . '">'
            . '<div class="smf-items">' . $html . '</div>'
            . '<footer class="smf-foot"><a href="https://github.com/sgm-oesv/SocialMediaLoader" target="_blank" rel="noopener noreferrer">SocialMediaLoader</a></footer>'
            . '</div>'
            . '<script src="assets/widget-extra.js"></script>'
            . '<script>if(window.SMF){SMF.bindLightbox(document);SMF.bindImageLinks(document);var w=document.querySelector(".smf-widget");'
            . 'if(document.querySelector(".smf-layout-grid")){requestAnimationFrame(function(){SMF.staggerColumns(w)});window.addEventListener("load",function(){SMF.staggerColumns(w)});}'
            . 'if(document.querySelector(".smf-layout-carousel")){SMF.staggerRow(w);}'
            . 'Array.prototype.forEach.call(document.querySelectorAll(".smf-more"),function(b){b.addEventListener("click",function(){b.parentNode.textContent=b.getAttribute("data-full")||"";});});}'
            . '</script></body></html>';
    }

    /** YouTube/Vimeo-Permalink -> Embed-URL für die Lightbox, sonst leer. */
    private static function videoEmbed(string $network, string $permalink): string
    {
        if ($network === 'youtube' && preg_match('/[?&]v=([\w-]{11})/', $permalink, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1];
        }
        if ($network === 'vimeo' && preg_match('#vimeo\.com/(\d+)#', $permalink, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1];
        }
        return '';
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
            // Spalten-Stagger (20/40/60/80 px) läuft per JS (widget-extra.js) — serverseitig nicht erkennbar
            $out .= '<article class="smf-item smf-net-' . Util::e($it['network']) . '">';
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
            // 3) Headline (erste Textzeile bis 120 Zeichen) fett, dann Text kompakt (~50 %); "mehr >>" inline
            $content = (string)$it['content'];
            $nl = strpos($content, "\n");
            if ($nl !== false && $nl > 0 && $nl <= 120) {
                $out .= '<div class="smf-title">' . Util::e(substr($content, 0, (int)$nl)) . '</div>';
                $content = ltrim(substr($content, $nl + 1), "\n");
            }
            if ($content !== '') {
                if (mb_strlen($content) > 300) {
                    $out .= '<div class="smf-content">' . nl2br(Util::e(Util::truncate($content, 300)))
                        . '… <button type="button" class="smf-more" data-full="' . Util::e($content) . '">mehr &gt;&gt;</button></div>';
                } else {
                    $out .= '<div class="smf-content">' . nl2br(Util::e($content)) . '</div>';
                }
            }
            $video = self::videoEmbed((string)$it['network'], (string)$it['permalink']);
            $out .= '<footer class="smf-item-foot">'
                . '<a class="smf-btn" href="' . Util::e($link) . '" target="_blank" rel="noopener noreferrer"'
                . ' data-img="' . Util::e($it['image_url']) . '" data-text="' . Util::e($it['content']) . '"'
                . ' data-likes="' . (int)$it['likes'] . '" data-net="' . Util::e($it['network']) . '"'
                . ' data-time="' . Util::e($it['time_ago']) . '" data-author="' . Util::e($it['author_name']) . '"'
                . ' data-video="' . Util::e($video) . '">Beitrag ansehen</a>'
                . ($showLikes && $it['likes'] > 0 ? ' <span class="smf-likes">♥ ' . (int)$it['likes'] . '</span>' : '')
                . '</footer></article>';
        }
        return $out;
    }
}
