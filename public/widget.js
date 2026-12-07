/*
 * SocialMediaLoader — JS-Embed.
 * Einbindung auf einer beliebigen Seite:
 *   <div id="smf-feed"></div>
 *   <script src="https://feed.example.com/widget.js?token=DEIN_TOKEN"
 *           data-target="#smf-feed" data-layout="grid" data-theme="light" async></script>
 * Parameter alternativ als data-*: data-token, data-target, data-layout (list|grid|carousel),
 * data-theme (light|dark), data-limit (1..50).
 * Lädt sein Stylesheet (assets/widget.css) automatisch nach.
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

    // Stylesheet automatisch nachladen, damit das Widget auch ohne extra <link> gestylt ist
    if (!document.querySelector('link[data-smf-widget-css]')) {
        var css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = base + '/assets/widget.css';
        css.setAttribute('data-smf-widget-css', '1');
        document.head.appendChild(css);
    }

    var NET_LABEL = { youtube: 'YouTube', vimeo: 'Vimeo', twitter: 'X/Twitter', facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn' };
    var MAX_TEXT = 280; // Beschreibungstext ab dieser Länge einklappen ("Mehr anzeigen")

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

    function renderItem(it) {
        var art = el('article', 'smf-item smf-net-' + it.network);
        // Versetzte Kacheln: stabiler "Zufalls"-Versatz pro Beitrag (aus der ID, 0-24 px),
        // damit die Reihe oben nicht mit gerader Kante beginnt — nur in grid/carousel
        if (layout === 'grid' || layout === 'carousel') {
            art.style.marginTop = (Math.abs(it.id || 0) % 25) + 'px';
        }

        var head = el('header', 'smf-item-head');
        if (it.author_avatar) {
            var av = el('img', 'smf-avatar');
            av.src = safeUrl(it.author_avatar);
            av.alt = '';
            av.loading = 'lazy';
            av.referrerPolicy = 'no-referrer';
            head.appendChild(av);
        }
        var meta = el('div', 'smf-meta');
        meta.appendChild(link(it.permalink, 'smf-author', it.author_name || it.feed_label || ''));
        if (it.author_handle) meta.appendChild(el('span', 'smf-handle', it.author_handle));
        meta.appendChild(el('span', 'smf-badge', NET_LABEL[it.network] || it.network));
        meta.appendChild(el('time', 'smf-time', it.time_ago || ''));
        head.appendChild(meta);
        art.appendChild(head);

        if (it.content) {
            if (it.content.length > MAX_TEXT) {
                var cut = it.content.slice(0, MAX_TEXT);
                var sp = cut.lastIndexOf(' ');
                if (sp > 120) cut = cut.slice(0, sp); // nicht mitten im Wort abschneiden
                var c = el('div', 'smf-content', cut + ' …');
                var more = el('button', 'smf-more', 'Mehr anzeigen');
                more.type = 'button';
                more.addEventListener('click', function () {
                    c.textContent = it.content;
                    if (more.parentNode) more.parentNode.removeChild(more);
                });
                art.appendChild(c);
                art.appendChild(more);
            } else {
                art.appendChild(el('div', 'smf-content', it.content));
            }
        }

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

        var foot = el('footer', 'smf-item-foot');
        foot.appendChild(link(it.permalink, 'smf-btn', 'Beitrag ansehen'));
        if (it.likes > 0) foot.appendChild(el('span', 'smf-likes', '♥ ' + it.likes));
        art.appendChild(foot);
        return art;
    }

    function render(data) {
        var box = document.querySelector(target);
        if (!box) return;
        box.className = 'smf-widget smf-layout-' + layout + ' smf-theme-' + theme;
        box.textContent = '';
        // Widget-Name wird nicht mehr über den Beiträgen ausgegeben
        var wrap = el('div', 'smf-items');
        (data.items || []).forEach(function (it) { wrap.appendChild(renderItem(it)); });
        if (!(data.items || []).length) wrap.appendChild(el('p', 'smf-empty', 'Zurzeit keine Beiträge.'));
        box.appendChild(wrap);
    }

    var cb = 'smf_cb_' + Math.random().toString(36).slice(2);
    window[cb] = function (data) { try { render(data); } finally { delete window[cb]; } };
    var s = document.createElement('script');
    s.src = base + '/feed.php?token=' + encodeURIComponent(token) + '&format=jsonp&callback=' + cb + (limit ? '&limit=' + encodeURIComponent(limit) : '');
    s.onerror = function () {
        var box = document.querySelector(target);
        if (box) box.appendChild(el('p', 'smf-empty', 'Feed konnte nicht geladen werden.'));
    };
    document.head.appendChild(s);
})();
