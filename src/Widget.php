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

    /** @return array{widget:array<string,mixed>,items:list<array<string,mixed>>,items_html:string} */
    public static function payload(array $widget, ?int $limit = null, int $start = 0, int $batch = 0): array
    {
        $wid = (int)$widget['id'];
        $o = Settings::widgetOpts($wid); // alle Widget-Einstellungen (Gestaltung/Gewichtung/Newsletter/Social)
        // initial: initial_items > 0 gewinnt, sonst items_per_page des Widgets
        $limit = $limit ?? ($o['initial_items'] > 0 ? $o['initial_items'] : (int)$widget['items_per_page']);
        $items = FeedService::widgetItems($widget, $limit, $start);
        // pro Load-more-Klick abwechselnd Social-Karte (ungerader Batch) / Newsletter-Karte (gerader Batch)
        $altCard = ($batch % 2 === 1) ? self::socialCardHtml($wid) : self::newsletterCardHtml($wid);
        if ($altCard === '') {
            $altCard = ($batch % 2 === 1) ? self::newsletterCardHtml($wid) : self::socialCardHtml($wid);
        }
        return [
            'widget' => [
                'name'         => (string)$widget['name'],
                'layout'       => (string)$widget['layout'],
                'theme'        => (string)$widget['theme'],
                'button_color' => $o['button_color'],
                'socials'      => $o['socials'],
                'newsletter'   => $o['newsletter'],
                'max_columns'  => $o['max_columns'],   // 0 = automatisch
                'stagger'      => $o['stagger'],       // zufällige Sprünge an/aus
                'load_more_batch' => $o['load_more'],
                'initial_items' => $o['initial_items'], // 0 = items_per_page
                'social_positions' => $o['social_positions'], // leer = 2. + vor-vorletzte Stelle
                'start'        => $start,
                'batch'        => $batch,
                'total'        => FeedService::widgetItemCount($widget),
                'has_more'     => FeedService::widgetHasMore($widget, $start + count($items)),
                'max_width'    => $opts['max_width'], // px, 0 = unbegrenzt
                'align'        => $opts['align'],     // left|center|right
            ],
            'items' => $items,
            // escaped Fragment fürs Nachladen: Posts + abwechselnde Sonderkarte (Social/Newsletter)
            'items_html' => self::itemsOnlyHtml($items, $widget) . $altCard,
        ];
    }

    /** Inline-SVG-Icon pro Kanal (Brand-Farbe + Glyph; nur bekannte Netzwerk-Keys). */
    private static function socialIcon(string $network): string
    {
        $brand = [
            'youtube' => '#FF0000', 'vimeo' => '#1AB7EA', 'twitter' => '#000000',
            'facebook' => '#1877F2', 'instagram' => '#E1306C', 'linkedin' => '#0A66C2',
        ][$network] ?? '#666666';
        $glyph = match ($network) {
            'youtube'   => '<path d="M9.5 7.2v9.6l8.4-4.8z" fill="#fff"/>',
            'instagram' => '<rect x="6" y="6" width="12" height="12" rx="3.5" fill="none" stroke="#fff" stroke-width="1.8"/><circle cx="12" cy="12" r="2.7" fill="none" stroke="#fff" stroke-width="1.8"/><circle cx="16.1" cy="7.9" r="1.1" fill="#fff"/>',
            default     => '<text x="12" y="16.3" text-anchor="middle" font-size="10.5" font-weight="700" fill="#fff" font-family="Arial,sans-serif">'
                . strtoupper(['vimeo' => 'v', 'twitter' => 'x', 'facebook' => 'f', 'linkedin' => 'in'][$network] ?? '?') . '</text>',
        };
        return '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="' . $brand . '"/>' . $glyph . '</svg>';
    }

    /** Erkennt anhand einer URL (Host-Seite bzw. Referer), ob gerade eine Newsletter-Anmeldung lief. */
    public static function urlIsNewsletterSuccess(string $url): bool
    {
        $u = strtolower($url);
        return str_contains($u, 'registerfornewsletter') || str_contains($u, '#newsletterregistration');
    }

    /** Newsletter-Formular als Karte (nur wenn in den Settings aktiviert und Action-URL gültig).
     *  Auf der Ergebnisseite (Referer enthält registerForNewsletter / #newsletterRegistration) wird
     *  stattdessen der Erfolgstext ausgegeben. Hinweis: Der URL-Hash (#…) ist im Referer nie enthalten —
     *  serverseitig greift daher nur der Query-Parameter; im JS-Widget zählt beides (location.href). */
    private static function newsletterCardHtml(?int $widgetId = null): string
    {
        $nl = Settings::newsletter($widgetId);
        if (!$nl['enabled'] || !preg_match('#^https?://#i', $nl['action'])) {
            return '';
        }
        $head = '<article class="smf-item smf-newsletter">'
            . '<div class="smf-newsletter-title">' . Util::e($nl['title']) . '</div>';
        if (self::urlIsNewsletterSuccess((string)($_SERVER['HTTP_REFERER'] ?? ''))) {
            return '<article class="smf-item smf-newsletter smf-newsletter-ok">'
                . '<div class="smf-newsletter-title">' . Util::e($nl['title']) . '</div>'
                . '<div class="smf-newsletter-success">' . Util::e($nl['success_text']) . '</div></article>';
        }
        return $head
            . '<form method="post" action="' . Util::e($nl['action']) . '" class="smf-newsletter-form">'
            . $nl['hidden'] // Admin-konfiguriertes HTML (z. B. cHash/Referrer) — trusted Input
            . '<input type="email" name="' . Util::e($nl['email_name']) . '" placeholder="deine E-Mail Adresse" required aria-label="Email">'
            . '<button type="submit" class="smf-btn">Jetzt anmelden</button>'
            . '</form></article>';
    }

    /** „Folge uns …“-Karte mit Icons der Kanäle, für die ein Social-Media-Link hinterlegt ist. */
    private static function socialCardHtml(?int $widgetId = null): string
    {
        $socials = Settings::socials($widgetId);
        if (!$socials) {
            return '';
        }
        $out = '<article class="smf-item smf-social-card"><div class="smf-social-title">Folge uns …</div><div class="smf-social-icons">';
        foreach ($socials as $s) {
            $out .= '<a class="smf-social-link" href="' . Util::e($s['url']) . '" target="_blank" rel="noopener noreferrer"'
                . ' title="' . Util::e($s['label']) . '" aria-label="' . Util::e($s['label']) . '">'
                . self::socialIcon($s['network']) . '</a>';
        }
        return $out . '</div></article>';
    }

    /** Komplettes HTML-Dokument fürs iframe (embed.php). Alle Feed-Daten escaped. */
    public static function renderDoc(array $widget, string $layout, string $theme): string
    {
        $wid = (int)$widget['id'];
        $o = Settings::widgetOpts($wid);
        $disp = ['max_columns' => $o['max_columns'], 'stagger' => $o['stagger'], 'load_more' => $o['load_more']];
        // initial: initial_items > 0 gewinnt, sonst items_per_page des Widgets
        $limit = max(1, min(50, $o['initial_items'] > 0 ? $o['initial_items'] : (int)$widget['items_per_page']));
        $items = FeedService::widgetItems($widget, $limit);
        $css = (string)file_get_contents(__DIR__ . '/../public/assets/widget.css');
        $accent = $o['button_color']; // validiertes Hex — überschreibt --accent
        $name = Util::e($widget['name']);
        $layout = in_array($layout, ['list', 'grid', 'carousel'], true) ? $layout : (string)$widget['layout'];
        $theme = in_array($theme, ['light', 'dark'], true) ? $theme : (string)$widget['theme'];
        $html = self::itemsHtml($items, $widget, $layout);
        // „Weitere laden …“-Button nach dem letzten Post (nur wenn es mehr gibt)
        if (FeedService::widgetHasMore($widget, count($items))) {
            $html .= '<button type="button" class="smf-more-btn" data-url="feed.php?token=' . Util::e($widget['token']) . '"'
                . ' data-start="' . count($items) . '" data-limit="' . $disp['load_more'] . '" data-batch="1">'
                . (int)$disp['load_more'] . ' weitere laden</button>';
        }
        // Spaltenanzahl auf Admin-Vorgabe begrenzen (nur Grid/Masonry)
        $itemsStyle = ($disp['max_columns'] > 0 && $layout === 'grid') ? ' style="column-count:' . $disp['max_columns'] . '"' : '';
        $staggerJs = $disp['stagger'] ? 'true' : 'false';
        // Breite/Ausrichtung pro Widget (max_width 0 = unbegrenzt)
        $wOpts = $o;
        $wStyle = '';
        if ($wOpts['max_width'] > 0) {
            $wStyle .= 'max-width:' . $wOpts['max_width'] . 'px;';
        }
        if ($wOpts['align'] === 'center') {
            $wStyle .= 'margin-left:auto;margin-right:auto;';
        } elseif ($wOpts['align'] === 'right') {
            $wStyle .= 'margin-left:auto;';
        } else {
            $wStyle .= 'margin-right:auto;';
        }
        // Widget-Name wird NICHT mehr oben ausgegeben (nur noch als <title> der iframe-Seite)

        return '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta http-equiv="Content-Security-Policy" content="default-src \'self\'; script-src \'self\' \'unsafe-inline\'; style-src \'self\' \'unsafe-inline\'; img-src https: http: data:; frame-src https://www.youtube-nocookie.com https://player.vimeo.com">'
            . '<title>' . $name . '</title>'
            . '<style>' . $css . '</style>'
            . '<style>.smf-widget{--accent:' . $accent . '}</style></head><body class="smf-body">'
            . '<div class="smf-widget smf-layout-' . Util::e($layout) . ' smf-theme-' . Util::e($theme) . '" style="' . $wStyle . '">'
            . '<div class="smf-items"' . $itemsStyle . '>' . $html . '</div>'
            . '<footer class="smf-foot"><a href="https://github.com/sgm-oesv/SocialMediaLoader" target="_blank" rel="noopener noreferrer">SocialMediaLoader</a></footer>'
            . '</div>'
            . '<script src="assets/widget-extra.js"></script>'
            . '<script>if(window.SMF){SMF.bindLightbox(document);SMF.bindImageLinks(document);if(SMF.bindLoadMore){SMF.bindLoadMore(document);}var w=document.querySelector(".smf-widget");'
            . 'if(' . $staggerJs . ' && document.querySelector(".smf-layout-grid")){requestAnimationFrame(function(){SMF.staggerColumns(w)});window.addEventListener("load",function(){SMF.staggerColumns(w)});}'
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

    /** Nur die Beitragskarten (ohne Social-/Newsletter-Karten) — für „Weitere laden …“. */
    public static function itemsOnlyHtml(array $items, array $widget): string
    {
        return implode('', self::itemCards($items, $widget));
    }

    /** @param list<array<string,mixed>> $items @param array<string,mixed> $widget @return list<string> */
    private static function itemCards(array $items, array $widget): array
    {
        $showImages = (int)($widget['show_images'] ?? 1);
        $showLikes  = (int)($widget['show_likes'] ?? 1);
        $showNet    = (int)($widget['show_network'] ?? 1);
        $labels = FeedService::networkLabels();
        // Social-Link des jeweiligen Kanals aus den Einstellungen (z. B. YouTube, LinkedIn) für die Karte
        $socMap = [];
        foreach (Settings::socials((int)$widget['id']) as $s) {
            $socMap[$s['network']] = $s;
        }
        $cards = [];
        foreach ($items as $it) {
            $card = '';
            $link = $it['permalink'] !== '' ? $it['permalink'] : '#';
            // Spalten-Stagger (20/40/60/80 px) läuft per JS (widget-extra.js) — serverseitig nicht erkennbar
            $card .= '<article class="smf-item smf-net-' . Util::e($it['network']) . '">';
            // 1) Bild zuerst, randvoll bis zur Oberkante der Karte (full-bleed via CSS)
            if ($showImages && $it['image_url'] !== '') {
                $card .= '<a class="smf-img" href="' . Util::e($link) . '" target="_blank" rel="noopener noreferrer">'
                    . '<img src="' . Util::e($it['image_url']) . '" alt="' . Util::e($it['author_name']) . '" loading="lazy" referrerpolicy="no-referrer"></a>';
            }
            // 2) Quelle-Label (Badge) — darüber steht nichts mehr außer ggf. dem Bild
            // Badge + Kanal-Icon verschmolzen zu EINEM Link; Icon sitzt IN der farbigen Badge-Fläche vor dem Text
            $soc = $socMap[$it['network']] ?? null;
            $badgeInner = ($showNet && $soc ? '<span class="smf-soc">' . self::socialIcon((string)$it['network']) . '</span>' : '')
                . ($showNet ? Util::e($labels[$it['network']] ?? $it['network']) : '');
            $badgeHtml = $showNet ? '<span class="smf-badge">' . $badgeInner . '</span>' : '';
            if ($soc) {
                $badgeHtml = '<a class="smf-badge-link" href="' . Util::e($soc['url']) . '" target="_blank" rel="noopener noreferrer"'
                    . ' title="' . Util::e($soc['label']) . '" aria-label="' . Util::e($soc['label']) . '">' . $badgeHtml . '</a>';
            }
            $card .= '<header class="smf-item-head"><div class="smf-meta">' . $badgeHtml
                . '<time class="smf-time" datetime="' . Util::e($it['published_at']) . '">' . Util::e($it['time_ago']) . '</time>'
                . '</div></header>';
            // 3) Headline (erste Textzeile bis 120 Zeichen) fett, dann Text kompakt (~50 %); "mehr >>" inline
            $content = (string)$it['content'];
            $nl = strpos($content, "\n");
            if ($nl !== false && $nl > 0 && $nl <= 120) {
                $card .= '<div class="smf-title">' . Util::e(substr($content, 0, (int)$nl)) . '</div>';
                $content = ltrim(substr($content, $nl + 1), "\n");
            }
            if ($content !== '') {
                if (mb_strlen($content) > 300) {
                    $card .= '<div class="smf-content">' . nl2br(Util::e(Util::truncate($content, 300)))
                        . '… <button type="button" class="smf-more" data-full="' . Util::e($content) . '">mehr &gt;&gt;</button></div>';
                } else {
                    $card .= '<div class="smf-content">' . nl2br(Util::e($content)) . '</div>';
                }
            }
            $video = self::videoEmbed((string)$it['network'], (string)$it['permalink']);
            $socUrl = isset($socMap[$it['network']]) ? $socMap[$it['network']]['url'] : ''; // fürs Lightbox (data-soc)
            $card .= '<footer class="smf-item-foot">'
                . '<a class="smf-btn" href="' . Util::e($link) . '" target="_blank" rel="noopener noreferrer"'
                . ' data-soc="' . Util::e($socUrl) . '"'
                . ' data-img="' . Util::e($it['image_url']) . '" data-text="' . Util::e($it['content']) . '"'
                . ' data-likes="' . (int)$it['likes'] . '" data-net="' . Util::e($it['network']) . '"'
                . ' data-time="' . Util::e($it['time_ago']) . '" data-author="' . Util::e($it['author_name']) . '"'
                . ' data-video="' . Util::e($video) . '">Beitrag ansehen</a>'
                . ($showLikes && $it['likes'] > 0 ? ' <span class="smf-likes">♥ ' . (int)$it['likes'] . '</span>' : '')
                . '</footer></article>';
            $cards[] = $card;
        }
        return $cards;
    }

    /** @param list<array<string,mixed>> $items @param array<string,mixed> $widget */
    public static function itemsHtml(array $items, array $widget, string $layout = 'list'): string
    {
        $wid = (int)$widget['id'];
        if (!$items) {
            $empty = '<p class="smf-empty">Zurzeit keine Beiträge.</p>';
            $nl = self::newsletterCardHtml($wid);
            return $nl !== '' ? $empty . $nl : $empty;
        }
        $cards = self::itemCards($items, $widget);
        $n = count($cards);
        // „Folge uns …“-Karte an den konfigurierten Positionen (1-basiert, komma-separiert; 0 = letzte Stelle).
        // Leer = Standard: 2. Stelle und vor-vorletztes Element.
        $socHtml = self::socialCardHtml($wid);
        if ($socHtml !== '') {
            $socPos = Settings::widgetOpts($wid)['social_positions'];
            if ($socPos) {
                $socLast = in_array(0, $socPos, true);
                $socNum = array_values(array_filter($socPos, static fn($p) => $p >= 1));
                sort($socNum);
                foreach (array_reverse($socNum) as $pos) { // von hinten, damit Indizes stabil bleiben
                    array_splice($cards, min($pos - 1, count($cards)), 0, [$socHtml]);
                }
                if ($socLast) {
                    $cards[] = $socHtml;
                }
            } else {
                if ($n >= 2) { array_splice($cards, 1, 0, [$socHtml]); }
                if ($n >= 4) { array_splice($cards, $n - 1, 0, [$socHtml]); }
                if ($n === 1) { $cards[] = $socHtml; }
            }
        }
        // Newsletter-Karte an den konfigurierten Positionen (1-basiert, komma-separiert; 0/leer = letztes Element)
        $nlHtml = self::newsletterCardHtml($wid);
        if ($nlHtml !== '') {
            $positions = Settings::newsletter($wid)['positions'] ?? [0];
            $last = in_array(0, $positions, true) || $positions === [];
            $numbered = array_values(array_filter($positions, static fn($p) => $p >= 1));
            sort($numbered);
            foreach (array_reverse($numbered) as $pos) { // von hinten, damit Indizes stabil bleiben
                array_splice($cards, min($pos - 1, count($cards)), 0, [$nlHtml]);
            }
            if ($last) {
                $cards[] = $nlHtml;
            }
        }
        return implode('', $cards);
    }
}
