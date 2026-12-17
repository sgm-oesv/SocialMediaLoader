/*
 * SocialMediaLoader — widget-extra.js
 * Wird von widget.js automatisch nachgeladen und in embed.php (iframe) eingebunden.
 * Enthält: Spalten-Stagger (erste Karte pro Spalte 20/40/60/80 px) + Lightbox.
 */
window.SMF = window.SMF || {};
(function () {
    'use strict';
    var NET_LABEL = { youtube: 'YouTube', vimeo: 'Vimeo', twitter: 'X/Twitter', facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn' };
    var NET_BRAND = { youtube: '#FF0000', vimeo: '#1AB7EA', twitter: '#000000', facebook: '#1877F2', instagram: '#E1306C', linkedin: '#0A66C2' };
    var NET_GLYPH = { vimeo: 'V', twitter: 'X', facebook: 'F', linkedin: 'in' };

    // Inline-SVG-Icon pro Kanal (whitelisted Keys, statisch)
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
        return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="' + brand + '"/>' + glyph + '</svg>';
    }

    // zufälliger Versatz pro Spalte/Karte: 20–80 px (bei jedem Laden neu -> nicht starr)
    function colOffset() { return 20 + Math.floor(Math.random() * 61); }

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    // grid/masonry: erstes Element jeder Spalte um 20/40/60/80 px versetzen (keine glatte Oberkante)
    function staggerColumns(box) {
        if (!box) return;
        var items = box.querySelectorAll('.smf-item');
        if (!items.length) return;
        var firstPerColumn = {};
        items.forEach(function (it) {
            var l = it.offsetLeft;
            if (!firstPerColumn[l] || it.offsetTop < firstPerColumn[l].offsetTop) firstPerColumn[l] = it;
        });
        Object.keys(firstPerColumn).map(Number).sort(function (a, b) { return a - b; }).forEach(function (l) {
            firstPerColumn[l].style.marginTop = colOffset() + 'px';
        });
    }

    // carousel (horizontal): erste 4 sichtbare Karten zufällig versetzen
    function staggerRow(box) {
        var items = box.querySelectorAll('.smf-item');
        for (var i = 0; i < Math.min(4, items.length); i++) {
            items[i].style.marginTop = colOffset() + 'px';
        }
    }

    function openLightbox(d) {
        // Sicherheit: versehentlich mehrfach geöffnete Lightboxen entfernen (ein Overlay genügt)
        Array.prototype.forEach.call(document.querySelectorAll('.smf-lb'), function (old) { old.remove(); });
        var ov = el('div', 'smf-lb');
        var card = el('div', 'smf-lb-card');
        // Theme-Variablen (hell/dunkel + Akzentfarbe) vom Widget übernehmen
        var host = document.querySelector('.smf-widget');
        if (host) {
            var cs = getComputedStyle(host);
            ['--bg', '--fg', '--muted', '--line', '--card', '--accent'].forEach(function (v) {
                var val = cs.getPropertyValue(v);
                if (val) card.style.setProperty(v, val);
            });
        }
        var closed = false;
        var prevPad = document.body.style.paddingRight;
        function close() {
            if (closed) return;
            closed = true;
            ov.remove();
            document.body.style.overflow = '';
            document.body.style.paddingRight = prevPad; // Scrollbar-Kompensation zurücknehmen
            document.removeEventListener('keydown', onKey);
        }
        function onKey(e) { if (e.key === 'Escape') close(); }

        var x = el('button', 'smf-lb-close', '×');
        x.type = 'button';
        x.title = 'Schließen';
        x.addEventListener('click', close);
        card.appendChild(x);

        if (d.video) {
            var f = el('iframe');
            f.src = d.video;
            f.allow = 'autoplay; fullscreen; picture-in-picture';
            f.allowFullscreen = true;
            card.appendChild(f);
        } else if (d.image) {
            // Lightbox-Bild ist Link auf den externen Beitrag (neues Fenster)
            var iw = el('a');
            iw.href = /^https?:\/\//i.test(d.permalink || '') ? d.permalink : '#';
            iw.target = '_blank';
            iw.rel = 'noopener noreferrer';
            var im = el('img');
            im.src = d.image;
            im.alt = d.author || '';
            im.referrerPolicy = 'no-referrer';
            iw.appendChild(im);
            card.appendChild(iw);
        }

        var meta = el('div', 'smf-meta');
        // Badge + Kanal-Icon verschmolzen zu einem Link (wie in der Karte); Icon IN der Badge-Fläche vor dem Text
        var badge = el('span', 'smf-badge');
        if (d.soc && /^https?:\/\//i.test(d.soc)) {
            var ic = el('span', 'smf-soc');
            ic.innerHTML = iconSvg(d.net);
            badge.appendChild(ic); // Icon vor den Text, innerhalb des Badges
            badge.appendChild(document.createTextNode(NET_LABEL[d.net] || d.net || ''));
            var ba = el('a', 'smf-badge-link');
            ba.href = d.soc;
            ba.target = '_blank';
            ba.rel = 'noopener noreferrer';
            ba.title = NET_LABEL[d.net] || d.net || '';
            ba.appendChild(badge);
            meta.appendChild(ba);
        } else {
            badge.textContent = NET_LABEL[d.net] || d.net || '';
            meta.appendChild(badge);
        }
        meta.appendChild(el('time', 'smf-time', d.time || ''));
        card.appendChild(meta);

        if (d.text) {
            // Headline (erste Zeile, max 120 Zeichen) in der Lightbox fett
            var t = d.text, n = t.indexOf('\n');
            if (n > 0 && n <= 120) {
                card.appendChild(el('div', 'smf-title', t.slice(0, n)));
                t = t.slice(n + 1).replace(/^\s+/, '');
            }
            if (t) card.appendChild(el('div', 'smf-lb-text', t));
        }

        var foot = el('div', 'smf-lb-foot');
        if (d.likes > 0) foot.appendChild(el('span', 'smf-likes', '♥ ' + d.likes));
        var out = el('a', 'smf-btn', 'Auf ' + (NET_LABEL[d.net] || 'der Plattform') + ' öffnen');
        out.href = /^https?:\/\//i.test(d.permalink || '') ? d.permalink : '#';
        out.target = '_blank';
        out.rel = 'noopener noreferrer';
        foot.appendChild(out);
        card.appendChild(foot);

        ov.appendChild(card);
        ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(ov);
        // Scrollbar-Breite kompensieren, damit die Seite nicht springt, wenn der Balken wegfällt
        var sw = window.innerWidth - document.documentElement.clientWidth;
        if (sw > 0) document.body.style.paddingRight = sw + 'px';
        document.body.style.overflow = 'hidden';
    }

    // Klick auf „Beitrag ansehen“ öffnet die Lightbox (per Strg/Klick geht es wie gewohnt in neuem Tab).
    // Nur a.smf-btn — ein <button class="smf-btn"> (z. B. Newsletter-Submit) darf NICHT abgefangen werden,
    // damit das Formular normal an seine action-URL submitten kann (kein Popup).
    function bindLightbox(root) {
        Array.prototype.forEach.call(root.querySelectorAll('a.smf-btn'), function (btn) {
            if (btn.dataset.smfLb) return; // idempotent: pro Button nur EIN Handler (sonst stapeln sie sich bei jedem Re-Bind)
            btn.dataset.smfLb = '1';
            btn.addEventListener('click', function (e) {
                if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                e.preventDefault();
                openLightbox({
                    permalink: btn.getAttribute('href') || '',
                    image: btn.getAttribute('data-img') || '',
                    text: btn.getAttribute('data-text') || '',
                    likes: parseInt(btn.getAttribute('data-likes') || '0', 10),
                    net: btn.getAttribute('data-net') || '',
                    soc: btn.getAttribute('data-soc') || '', // Kanal-Link (Badge+Icon) für die Lightbox
                    time: btn.getAttribute('data-time') || '',
                    author: btn.getAttribute('data-author') || '',
                    video: btn.getAttribute('data-video') || ''
                });
            });
        });
    }

    // Bild-Links garantiert in neuem Fenster öffnen (Fallback zusätzlich zu target="_blank",
    // falls z. B. ein iframe-sandbox-Attribut target=_blank blockiert)
    function bindImageLinks(root) {
        Array.prototype.forEach.call(root.querySelectorAll('a.smf-img'), function (a) {
            if (a.dataset.smfImg) return; // idempotent: pro Link nur EIN Handler
            a.dataset.smfImg = '1';
            a.addEventListener('click', function (e) {
                if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                var href = a.getAttribute('href') || '';
                if (!/^https?:\/\//i.test(href)) return;
                e.preventDefault();
                window.open(href, '_blank', 'noopener');
            });
        });
    }

    // „Weitere laden …“-Button: lädt per fetch die nächsten Posts (JSON mit items_html) und hängt sie an
    function bindLoadMore(root) {
        Array.prototype.forEach.call(root.querySelectorAll('.smf-more-btn'), function (btn) {
            if (btn.dataset.smfMore) return; // idempotent: pro Button nur EIN Handler
            btn.dataset.smfMore = '1';
            btn.addEventListener('click', function () {
                var url = btn.getAttribute('data-url') || '';
                var start = parseInt(btn.getAttribute('data-start') || '0', 10);
                var limit = parseInt(btn.getAttribute('data-limit') || '10', 10);
                var batch = parseInt(btn.getAttribute('data-batch') || '1', 10); // Klick-Nr.: ungerade=Social, gerade=Newsletter
                if (!url) return;
                btn.disabled = true;
                btn.textContent = 'Lädt …';
                fetch(url + '&start=' + start + '&limit=' + limit + '&batch=' + batch, { credentials: 'omit' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        // alte "neu"-Markierung entfernen — nur die frischen Karten sollen grün sein
                        var parent = btn.parentNode;
                        if (parent) {
                            Array.prototype.forEach.call(parent.querySelectorAll('.smf-new'), function (n) {
                                n.classList.remove('smf-new');
                            });
                        }
                        var kidsBefore = parent ? parent.children.length : 0;
                        if (data && data.items_html) {
                            btn.insertAdjacentHTML('beforebegin', data.items_html);
                        }
                        // neu eingefügte Karten markieren: ab kidsBefore-1 (Button war schon vor dem Einfügen das letzte Kind)
                        if (parent) {
                            var kids = parent.children;
                            for (var i = kidsBefore - 1; i < kids.length; i++) {
                                // Button + Social-/Newsletter-Karten nicht grün markieren — nur Post-Karten
                                if (kids[i] !== btn && kids[i].classList
                                    && !kids[i].classList.contains('smf-social-card')
                                    && !kids[i].classList.contains('smf-newsletter')) {
                                    kids[i].classList.add('smf-new');
                                }
                            }
                        }
                        var got = (data && data.items) ? data.items.length : 0;
                        btn.setAttribute('data-start', String(start + got));
                        btn.setAttribute('data-batch', String(batch + 1)); // nächster Klick -> andere Karte
                        // has_more/total liegen im Payload unter data.widget (NICHT top-level!)
                        var w = (data && data.widget) || {};
                        var more = w.has_more || (typeof w.total === 'number' && w.total > start + got);
                        if (more && got > 0) {
                            btn.disabled = false;
                            btn.textContent = limit + ' weitere laden'; // X = Batch-Größe
                            if (window.SMF && SMF.staggerColumns && root.querySelector('.smf-layout-grid')) {
                                try { SMF.staggerColumns(root); } catch (e) {}
                            }
                        } else {
                            if (btn.parentNode) btn.parentNode.removeChild(btn);
                        }
                        if (window.SMF && SMF.bindLightbox) { SMF.bindLightbox(root); SMF.bindImageLinks(root); }
                    })
                    .catch(function () {
                        btn.disabled = false;
                        btn.textContent = limit + ' weitere laden';
                    });
            });
        });
    }

    window.SMF.staggerColumns = staggerColumns;
    window.SMF.staggerRow = staggerRow;
    window.SMF.openLightbox = openLightbox;
    window.SMF.bindLightbox = bindLightbox;
    window.SMF.bindLoadMore = bindLoadMore;
    window.SMF.bindImageLinks = bindImageLinks;
})();
