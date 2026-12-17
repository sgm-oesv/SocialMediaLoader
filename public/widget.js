/*
 * SocialMediaLoader — JS-Embed.
 * Einbindung auf einer beliebigen Seite:
 *   <div id="smf-feed"></div>
 *   <script src="https://feed.example.com/widget.js?token=DEIN_TOKEN"
 *           data-target="#smf-feed" data-layout="grid" data-theme="light" async></script>
 * Parameter alternativ als data-*: data-token, data-target, data-layout (list|grid|carousel),
 * data-theme (light|dark), data-limit (1..50).
 * Lädt sein Stylesheet (assets/widget.css) und widget-extra.js (Stagger + Lightbox) automatisch nach.
 * Rendert XSS-sicher per DOM-API (textContent, keine innerHTML mit Feed-Daten).
 */
(function () {
    'use strict';
    var script = document.currentScript || (function () {
        var s = document.getElementsByTagName('script');
        return s[s.length - 1];
    })();
    var src = script && script.src ? script.src : '';
    var q = {};
    (src.split('?')[1] || '').split('&').forEach(function (kv) {
        var p = kv.split('=');
        if (p[0]) q[decodeURIComponent(p[0])] = decodeURIComponent(p[1] || '');
    });
    var d = (script && script.dataset) || {};
    var token  = d.token  || q.token  || '';
    var target = d.target || q.target || '#smf-widget';
    var layout = d.layout || q.layout || 'list';
    var theme  = d.theme  || q.theme  || 'light';
    var limit  = d.limit  || q.limit  || '';
    if (!token) return;
    var base = src.replace(/\/widget\.js(\?.*)?$/, '');

    // Stylesheet automatisch nachladen
    if (!document.querySelector('link[data-smf-widget-css]')) {
        var css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = base + '/assets/widget.css';
        css.setAttribute('data-smf-widget-css', '1');
        document.head.appendChild(css);
    }

    var NET_LABEL = { youtube: 'YouTube', vimeo: 'Vimeo', twitter: 'X/Twitter', facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn' };
    var NET_BRAND = { youtube: '#FF0000', vimeo: '#1AB7EA', twitter: '#000000', facebook: '#1877F2', instagram: '#E1306C', linkedin: '#0A66C2' };
    var NET_GLYPH = { vimeo: 'V', twitter: 'X', facebook: 'F', linkedin: 'in' };
    var MAX_TEXT = 140; // Text kompakt (~50 %), dann inline "mehr >>"
    var SOC = {}; // network -> {url,label} aus den Settings (wird in render() gesetzt) — Kanal-Link in jeder Karte

    // Inline-SVG-Icon pro Kanal (nur whitelisted network-Keys, statisches SVG)
    function iconSvg(network) {
        var brand = NET_BRAND[network] || '#666666';
        var glyph;
        if (network === 'youtube') {
            glyph = '<path d="M9.5 7.2v9.6l8.4-4.8z" fill="#fff"/>';
        } else if (network === 'instagram') {
            glyph = '<rect x="6" y="6" width="12" height="12" rx="3.5" fill="none" stroke="#fff" stroke-width="1.8"/>'
                + '<circle cx="12" cy="12" r="2.7" fill="none" stroke="#fff" stroke-width="1.8"/>'
                + '<circle cx="16.1" cy="7.9" r="1.1" fill="#fff"/>';
        } else {
            var t = (NET_GLYPH[network] || '?').toUpperCase();
            glyph = '<text x="12" y="16.3" text-anchor="middle" font-size="10.5" font-weight="700" fill="#fff" font-family="Arial,sans-serif">' + t + '</text>';
        }
        return '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="' + brand + '"/>' + glyph + '</svg>';
    }

    // „Folge uns …“-Karte mit Icons der Kanäle, für die ein Social-Link hinterlegt ist
    function renderSocial(socials) {
        var art = el('article', 'smf-item smf-social-card');
        art.appendChild(el('div', 'smf-social-title', 'Folge uns …'));
        var row = el('div', 'smf-social-icons');
        (socials || []).forEach(function (s) {
            var a = link(s.url, 'smf-social-link');
            a.title = s.label || s.network;
            a.setAttribute('aria-label', s.label || s.network);
            a.innerHTML = iconSvg(s.network);
            row.appendChild(a);
        });
        art.appendChild(row);
        return art;
    }

    function safeUrl(u) { return /^https?:\/\//i.test(u || '') ? u : ''; }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }
    function link(href, cls, text) {
        var a = el('a', cls, text);
        a.href = safeUrl(href) || '#';
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        return a;
    }
    function videoEmbed(it) {
        var p = it.permalink || '';
        if (it.network === 'youtube') {
            var m = p.match(/[?&]v=([\w-]{11})/);
            if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1];
        }
        if (it.network === 'vimeo') {
            var m2 = p.match(/vimeo\.com\/(\d+)/);
            if (m2) return 'https://player.vimeo.com/video/' + m2[1];
        }
        return '';
    }

    function renderItem(it) {
        var art = el('article', 'smf-item smf-net-' + it.network);

        // 1) Bild zuerst, randvoll bis zur Oberkante der Karte (full-bleed via CSS)
        if (it.image_url) {
            var ia = link(it.permalink, 'smf-img');
            var im = el('img');
            im.src = safeUrl(it.image_url);
            im.alt = it.author_name || '';
            im.loading = 'lazy';
            im.referrerPolicy = 'no-referrer'; // umgeht Hotlink-Schutz (z. B. Facebook/Instagram)
            ia.appendChild(im);
            art.appendChild(ia);
        }

        // 2) Quelle-Label (Badge) + Datum — darüber steht nichts mehr außer ggf. dem Bild
        var head = el('header', 'smf-item-head');
        var meta = el('div', 'smf-meta');
        // Badge + Kanal-Icon verschmolzen zu EINEM Link; Icon sitzt IN der Badge-Fläche vor dem Text
        var badge = el('span', 'smf-badge');
        var soc = SOC[it.network];
        if (soc && soc.url) {
            var ic = el('span', 'smf-soc');
            ic.innerHTML = iconSvg(it.network);
            badge.appendChild(ic); // Icon vor den Text, innerhalb des Badges
            badge.appendChild(document.createTextNode(NET_LABEL[it.network] || it.network));
            var ba = link(soc.url, 'smf-badge-link');
            ba.title = soc.label || NET_LABEL[it.network] || it.network;
            ba.setAttribute('aria-label', ba.title);
            ba.appendChild(badge);
            meta.appendChild(ba);
        } else {
            badge.textContent = NET_LABEL[it.network] || it.network;
            meta.appendChild(badge);
        }
        meta.appendChild(el('time', 'smf-time', it.time_ago || ''));
        head.appendChild(meta);
        art.appendChild(head);

        // 3) Headline (erste Textzeile, max 120 Zeichen) fett, dann Text kompakt; "mehr >>" inline
        var text = it.content || '';
        var nl = text.indexOf('\n');
        if (nl > 0 && nl <= 120) {
            art.appendChild(el('div', 'smf-title', text.slice(0, nl)));
            text = text.slice(nl + 1).replace(/^\s+/, '');
        }
        if (text) {
            if (text.length > MAX_TEXT) {
                var cut = text.slice(0, MAX_TEXT);
                var sp = cut.lastIndexOf(' ');
                if (sp > 60) cut = cut.slice(0, sp); // nicht mitten im Wort abschneiden
                var c = el('div', 'smf-content');
                c.appendChild(document.createTextNode(cut + ' … '));
                var more = el('button', 'smf-more', 'mehr >>');
                more.type = 'button';
                more.addEventListener('click', function () { c.textContent = text; });
                c.appendChild(more);
                art.appendChild(c);
            } else {
                art.appendChild(el('div', 'smf-content', text));
            }
        }

        var foot = el('footer', 'smf-item-foot');
        var btn = link(it.permalink, 'smf-btn', 'Beitrag ansehen'); // Klick öffnet Lightbox (widget-extra.js)
        btn.dataset.img = it.image_url || '';
        btn.dataset.text = it.content || '';
        btn.dataset.likes = String(it.likes || 0);
        btn.dataset.net = it.network || '';
        btn.dataset.soc = (SOC[it.network] && SOC[it.network].url) || ''; // Kanal-Link fürs Lightbox (Badge+Icon)
        btn.dataset.time = it.time_ago || '';
        btn.dataset.author = it.author_name || '';
        btn.dataset.video = videoEmbed(it);
        foot.appendChild(btn);
        if (it.likes > 0) foot.appendChild(el('span', 'smf-likes', '♥ ' + it.likes));
        art.appendChild(foot);
        return art;
    }

    // Ergebnisseite nach Newsletter-Anmeldung erkennen (Host-URL inkl. Hash):
    // Query-Param action=registerForNewsletter ODER Anker #newsletterRegistration
    function isNewsletterSuccessPage() {
        var u = (window.location.href || '').toLowerCase();
        return u.indexOf('registerfornewsletter') !== -1 || u.indexOf('#newsletterregistration') !== -1;
    }

    // Newsletter-Formular als Karte (Admin-Settings: enabled + action); hidden = Admin-HTML (cHash)
    function renderNewsletter(nl, success) {
        var art = el('article', 'smf-item smf-newsletter');
        art.appendChild(el('div', 'smf-newsletter-title', nl.title || 'Newsletteranmeldung'));
        if (success) {
            art.className = 'smf-item smf-newsletter smf-newsletter-ok'; // grün hervorheben
            art.appendChild(el('div', 'smf-newsletter-success',
                nl.success_text || 'Anmeldung erfolgreich. Bitte prüfe deine E-Mails um die Anmeldung abzuschließen.'));
            return art;
        }
        var form = el('form', 'smf-newsletter-form');
        form.method = 'post';
        form.action = nl.action;
        if (nl.hidden) {
            var hd = el('div');
            hd.innerHTML = nl.hidden; // trusted Admin-Input
            form.appendChild(hd);
        }
        var inp = el('input');
        inp.type = 'email';
        inp.name = nl.email_name || 'email';
        inp.required = true;
        inp.placeholder = 'deine E-Mail Adresse';
        inp.setAttribute('aria-label', 'Email');
        var btn = el('button', 'smf-btn', 'Jetzt anmelden');
        btn.type = 'submit';
        form.appendChild(inp);
        form.appendChild(btn);
        art.appendChild(form);
        return art;
    }

    function render(data) {
        var box = document.querySelector(target);
        if (!box) return;
        box.className = 'smf-widget smf-layout-' + layout + ' smf-theme-' + theme;
        box.textContent = '';
        // Button-Farbe aus den Settings (validiertes Hex) als Akzent setzen
        var bc = data.widget && data.widget.button_color;
        if (bc && /^#[0-9a-fA-F]{6}$/.test(bc)) box.style.setProperty('--accent', bc);
        // Breite + Ausrichtung pro Widget (max_width 0 = unbegrenzt)
        var w0 = data.widget || {};
        var mw = parseInt(w0.max_width, 10);
        if (mw > 0) box.style.maxWidth = mw + 'px';
        var al = w0.align || 'left';
        box.style.marginLeft = (al === 'center' || al === 'right') ? 'auto' : '';
        box.style.marginRight = (al === 'center' || al === 'left') ? 'auto' : '';
        var wrap = el('div', 'smf-items');
        // maximale Spaltenanzahl aus den Admin-Settings (0 = automatisch) — nur Grid/Masonry
        var maxCols = data.widget && parseInt(data.widget.max_columns, 10);
        if (layout === 'grid' && maxCols > 0) wrap.style.columnCount = String(maxCols);
        var items = data.items || [];
        var n = items.length;
        var socials = (data.widget && data.widget.socials) || [];
        SOC = {};
        socials.forEach(function (s) { SOC[s.network] = s; });
        items.forEach(function (it) {
            wrap.appendChild(renderItem(it));
        });
        // „Folge uns …“-Karte an den konfigurierten Positionen (1-basiert, 0 = letzte Stelle);
        // leer = Standard: 2. Stelle + vor-vorletztes Element
        if (socials.length) {
            var sp = (data.widget && data.widget.social_positions) || [];
            if (!sp.length) {
                sp = [2];
                if (n >= 4) sp.push(n - 1); // vor-vorletzte Stelle
            }
            var socHasLast = sp.indexOf(0) !== -1;
            var socNumbered = sp.filter(function (p) { return p >= 1; })
                .sort(function (a, b) { return a - b; });
            for (var s = socNumbered.length - 1; s >= 0; s--) { // von hinten, Indizes stabil
                var sp2 = socNumbered[s];
                wrap.insertBefore(renderSocial(socials), wrap.children[Math.min(sp2 - 1, wrap.children.length)] || null);
            }
            if (socHasLast) wrap.appendChild(renderSocial(socials));
        }
        if (!items.length) wrap.appendChild(el('p', 'smf-empty', 'Zurzeit keine Beiträge.'));
        var nl = data.widget && data.widget.newsletter;
        if (nl && nl.enabled && /^https?:\/\//i.test(nl.action || '')) {
            var positions = (nl.positions && nl.positions.length) ? nl.positions : [0]; // 1-basiert; 0 = letztes Element
            var hasLast = positions.indexOf(0) !== -1;
            var numbered = positions.filter(function (p) { return p >= 1; })
                .sort(function (a, b) { return a - b; });
            var nlSuccess = isNewsletterSuccessPage(); // Ergebnisseite -> Erfolgstext statt Formular
            for (var k = numbered.length - 1; k >= 0; k--) { // von hinten, Indizes stabil
                var p = numbered[k];
                wrap.insertBefore(renderNewsletter(nl, nlSuccess), wrap.children[Math.min(p - 1, wrap.children.length)] || null);
            }
            if (hasLast || !numbered.length) wrap.appendChild(renderNewsletter(nl, nlSuccess));
        }
        // „Weitere laden …“-Button nach dem letzten Post (gleich breit wie die Karten)
        var hasMore = w0.has_more || (typeof w0.total === 'number' && w0.total > items.length);
        if (hasMore) {
            var mb = el('button', 'smf-more-btn', (w0.load_more_batch || 10) + ' weitere laden'); // X = Batch-Größe
            mb.type = 'button';
            mb.setAttribute('data-url', base + '/feed.php?token=' + encodeURIComponent(token));
            mb.setAttribute('data-start', String((w0.start || 0) + items.length));
            mb.setAttribute('data-limit', String(w0.load_more_batch || 10));
            mb.setAttribute('data-batch', '1'); // Klick-Zähler: ungerade = Social-Karte, gerade = Newsletter-Karte
            wrap.appendChild(mb);
        }
        box.appendChild(wrap);

        if (window.SMF) {
            SMF.bindLightbox(box);
            SMF.bindImageLinks(box); // Bild -> externer Beitrag in neuem Fenster
            if (SMF.bindLoadMore) SMF.bindLoadMore(box); // „Weitere laden …“ per Script nachladen
            var stagger = !data.widget || data.widget.stagger !== false; // Admin-Setting: zufällige Sprünge an/aus
            if (layout === 'grid' && stagger) {
                // erste Karte pro Spalte um 20/40/60/80 px versetzen (keine glatte Oberkante)
                requestAnimationFrame(function () { window.SMF && SMF.staggerColumns(box); });
                window.addEventListener('load', function () { window.SMF && SMF.staggerColumns(box); });
            } else if (layout === 'carousel') {
                SMF.staggerRow(box);
            }
        }
    }

    function boot() {
        var cb = 'smf_cb_' + Math.random().toString(36).slice(2);
        window[cb] = function (data) { try { render(data); } finally { delete window[cb]; } };
        var s = document.createElement('script');
        s.src = base + '/feed.php?token=' + encodeURIComponent(token) + '&format=jsonp&callback=' + cb + (limit ? '&limit=' + encodeURIComponent(limit) : '');
        s.onerror = function () {
            var box = document.querySelector(target);
            if (box) box.appendChild(el('p', 'smf-empty', 'Feed konnte nicht geladen werden.'));
        };
        document.head.appendChild(s);
    }

    // widget-extra.js (Stagger + Lightbox) zuerst laden, dann Feed holen
    if (window.SMF) {
        boot();
    } else {
        var xs = document.createElement('script');
        xs.src = base + '/assets/widget-extra.js';
        xs.onload = boot;
        xs.onerror = boot; // ohne Extra-JS trotzdem rendern (nur ohne Lightbox/Stagger)
        document.head.appendChild(xs);
    }
})();
