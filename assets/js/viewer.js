/**
 * RIICT Intranet – file preview window.
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
(function () {
    "use strict";
    var LIB = RIICT_VIEWER_DATA[0];
    var HAS_LO = RIICT_VIEWER_DATA[1];
    var modal, body, titleEl, dlBtn, officeBtn, prevBtn, nextBtn, current = null, urls = [], seq = 0;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text != null) e.textContent = text;
        return e;
    }

    function build() {
        if (modal) return;
        modal = el('div', 'riict-viewer');
        modal.hidden = true;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');

        var box  = el('div', 'riict-viewer-box');
        var head = el('div', 'riict-viewer-head');
        titleEl  = el('div', 'riict-viewer-title');
        var acts = el('div', 'riict-viewer-actions');

        prevBtn = el('button', 'riict-viewer-btn', '‹');
        prevBtn.type = 'button'; prevBtn.title = RIICT_VIEWER_DATA[2];
        nextBtn = el('button', 'riict-viewer-btn', '›');
        nextBtn.type = 'button'; nextBtn.title = RIICT_VIEWER_DATA[3];
        officeBtn = el('a', 'riict-viewer-btn', RIICT_VIEWER_DATA[4]);
        dlBtn = el('a', 'riict-viewer-btn', RIICT_VIEWER_DATA[5]);
        var closeBtn = el('button', 'riict-viewer-btn riict-viewer-close', '✕');
        closeBtn.type = 'button'; closeBtn.title = RIICT_VIEWER_DATA[6];

        acts.appendChild(prevBtn); acts.appendChild(nextBtn);
        acts.appendChild(officeBtn); acts.appendChild(dlBtn); acts.appendChild(closeBtn);
        head.appendChild(titleEl); head.appendChild(acts);
        body = el('div', 'riict-viewer-body');
        box.appendChild(head); box.appendChild(body);
        modal.appendChild(box);
        document.body.appendChild(modal);

        closeBtn.addEventListener('click', close);
        prevBtn.addEventListener('click', function () { step(-1); });
        nextBtn.addEventListener('click', function () { step(1); });
        modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
        document.addEventListener('keydown', function (e) {
            if (modal.hidden) return;
            if (e.key === 'Escape') close();
            else if (e.key === 'ArrowLeft' && !prevBtn.hidden) step(-1);
            else if (e.key === 'ArrowRight' && !nextBtn.hidden) step(1);
        });
    }

    function gallery() {
        if (!current) return [];
        var list = current.closest('.riict-folders-list') || document;
        return Array.prototype.slice.call(list.querySelectorAll('a[data-riict-view="image"]'));
    }

    function step(d) {
        var g = gallery(), i = g.indexOf(current);
        if (i < 0 || g.length < 2) return;
        open(g[(i + d + g.length) % g.length]);
    }

    function cleanup() {
        urls.forEach(function (u) { URL.revokeObjectURL(u); });
        urls = [];
        body.innerHTML = '';
        body.className = 'riict-viewer-body';
    }

    function open(link) {
        build();
        cleanup();
        current = link;
        var d = link.dataset;
        titleEl.textContent = d.name || '';
        dlBtn.href = d.src;
        dlBtn.setAttribute('download', d.name || '');
        officeBtn.hidden = !d.office;
        if (d.office) officeBtn.href = d.office;
        var isImg = d.riictView === 'image', many = isImg && gallery().length > 1;
        prevBtn.hidden = nextBtn.hidden = !many;
        modal.hidden = false;
        document.documentElement.classList.add('riict-viewer-open');
        render(link, ++seq);
    }

    function close() {
        if (!modal) return;
        modal.hidden = true;
        cleanup();
        current = null;
        seq++;
        document.documentElement.classList.remove('riict-viewer-open');
    }

    function loading(msg) {
        body.innerHTML = '';
        var l = el('div', 'riict-viewer-loading');
        l.appendChild(el('div', 'riict-viewer-spinner'));
        l.appendChild(el('div', '', msg || RIICT_VIEWER_DATA[7]));
        body.appendChild(l);
    }

    function message(text) {
        body.innerHTML = '';
        var box = el('div', 'riict-viewer-msg');
        box.appendChild(el('div', 'riict-viewer-msg-icon', '📄'));
        box.appendChild(el('p', '', text));
        var a = el('a', 'riict-viewer-btn riict-viewer-btn-primary', RIICT_VIEWER_DATA[8]);
        a.href = current.dataset.src;
        a.setAttribute('download', current.dataset.name || '');
        box.appendChild(a);
        if (current.dataset.office) {
            var o = el('a', 'riict-viewer-btn', RIICT_VIEWER_DATA[9]);
            o.href = current.dataset.office;
            box.appendChild(o);
        }
        body.appendChild(box);
    }

    function fetchRes(url) {
        return fetch(url, { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r;
        });
    }
    function fetchBuf(url) { return fetchRes(url).then(function (r) { return r.arrayBuffer(); }); }

    function showPdfBlob(blob) {
        var u = URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
        urls.push(u);
        var f = el('iframe', 'riict-viewer-frame');
        f.src = u;
        f.title = RIICT_VIEWER_DATA[10];
        body.innerHTML = '';
        body.appendChild(f);
    }

    async function render(link, my) {
        var d = link.dataset, t = d.riictView;
        function alive() { return my === seq; }
        try {
            // 1. Serverseitige PDF-Umwandlung (LibreOffice), falls verfügbar
            if (d.pdf) {
                loading(RIICT_VIEWER_DATA[11]);
                try {
                    var r = await fetchRes(d.pdf);
                    var b = await r.blob();
                    if (!alive()) return;
                    // nur echte PDFs anzeigen (beginnen mit "%PDF")
                    var head = new Uint8Array(await b.slice(0, 4).arrayBuffer());
                    if (head[0] === 0x25 && head[1] === 0x50 && head[2] === 0x44 && head[3] === 0x46) { showPdfBlob(b); return; }
                    throw new Error(RIICT_VIEWER_DATA[12]);
                } catch (e) {
                    if (t === 'office') throw e;
                    // sonst: Darstellung im Browser versuchen
                }
            }

            switch (t) {
                case 'image': {
                    body.classList.add('is-image');
                    var img = el('img', 'riict-viewer-img');
                    img.alt = d.name || '';
                    img.onerror = function () { if (alive()) message(RIICT_VIEWER_DATA[13]); };
                    img.src = d.src;
                    body.innerHTML = '';
                    body.appendChild(img);
                    return;
                }
                case 'pdf': {
                    var f = el('iframe', 'riict-viewer-frame');
                    f.src = d.src;
                    f.title = 'PDF';
                    body.innerHTML = '';
                    body.appendChild(f);
                    return;
                }
                case 'text': {
                    loading();
                    var txt = await (await fetchRes(d.src)).text();
                    if (!alive()) return;
                    body.innerHTML = '';
                    body.appendChild(el('pre', 'riict-viewer-text', txt));
                    return;
                }
                case 'sheet': loading(); await renderSheet(d.src, alive, d.name); return;
                case 'docx':  loading(); await renderDocx(d.src, alive);  return;
                case 'pptx':  loading(); await renderPptx(d.src, alive);  return;
                case 'odt':   loading(); await renderOdt(d.src, alive);   return;
                case 'cad':
                    loading(RIICT_VIEWER_DATA[14]);
                    if (!window.RIICT_DRAWIO) throw new Error(RIICT_VIEWER_DATA[15]);
                    await window.RIICT_DRAWIO.renderCad(link, body, alive, loading);
                    return;
                case 'office':
                    message(HAS_LO
                        ? RIICT_VIEWER_DATA[16]
                        : RIICT_VIEWER_DATA[17] + (d.name.split('.').pop() || '').toUpperCase() + RIICT_VIEWER_DATA[18]);
                    return;
            }
            message(RIICT_VIEWER_DATA[19]);
        } catch (e) {
            if (alive()) message(RIICT_VIEWER_DATA[20] + (e && e.message ? e.message : e) + ').');
        }
    }

    /* ---------- Excel / Tabellen ---------- */
    async function renderSheet(src, alive, name) {
        var lite = await import(LIB.office);
        var JSZip = (await import(LIB.jszip)).default;
        var ab = await fetchBuf(src);
        if (!alive()) return;
        var ext = String(name || '').split('.').pop().toLowerCase();
        await lite.renderSheet(ab, ext, body, {
            JSZip: JSZip,
            maxRows: 2000,
            i18n: {
                empty: RIICT_VIEWER_DATA[21],
                truncated: RIICT_VIEWER_DATA[22]
            }
        });
    }

    /* ---------- Word (docx) ---------- */
    async function renderDocx(src, alive) {
        var docx = await import(LIB.docx);
        var ab = await fetchBuf(src);
        if (!alive()) return;
        body.innerHTML = '';
        body.classList.add('is-doc');
        var wrap = el('div', 'riict-viewer-docx');
        body.appendChild(wrap);
        await docx.renderAsync(ab, wrap, null, {
            inWrapper: true,
            ignoreLastRenderedPageBreak: true,
            experimental: true,
            useBase64URL: true
        });
    }

    /* ---------- PowerPoint (pptx) ---------- */
    async function renderPptx(src, alive) {
        var lite = await import(LIB.office);
        var JSZip = (await import(LIB.jszip)).default;
        var ab = await fetchBuf(src);
        if (!alive()) return;
        await lite.renderPptx(ab, body, { JSZip: JSZip });
    }

    /* ---------- LibreOffice-Text (odt) ---------- */
    async function renderOdt(src, alive) {
        var JSZip = (await import(LIB.jszip)).default;
        var zip = await JSZip.loadAsync(await fetchBuf(src));
        if (!alive()) return;
        var cf = zip.file('content.xml');
        if (!cf) throw new Error(RIICT_VIEWER_DATA[23]);
        var parser = new DOMParser();
        var content = parser.parseFromString(await cf.async('string'), 'application/xml');
        var sf = zip.file('styles.xml');
        var stylesDoc = sf ? parser.parseFromString(await sf.async('string'), 'application/xml') : null;

        // Formatvorlagen: fett, kursiv, unterstrichen, Farbe, Grösse, Ausrichtung
        var styles = {}, numbered = {};
        [stylesDoc, content].forEach(function (doc) {
            if (!doc) return;
            var list = doc.getElementsByTagName('style:style');
            for (var i = 0; i < list.length; i++) {
                var s = list[i], st = {};
                var par = s.getAttribute('style:parent-style-name');
                if (par) st.parent = par;
                var tp = s.getElementsByTagName('style:text-properties')[0];
                if (tp) {
                    if (tp.getAttribute('fo:font-weight') === 'bold') st.b = 1;
                    if (tp.getAttribute('fo:font-style') === 'italic') st.i = 1;
                    var u = tp.getAttribute('style:text-underline-style');
                    if (u && u !== 'none') st.u = 1;
                    var c = tp.getAttribute('fo:color');
                    if (c && /^#[0-9a-f]{6}$/i.test(c)) st.color = c;
                    var fs = tp.getAttribute('fo:font-size');
                    if (fs && /^[\d.]+pt$/.test(fs)) st.size = fs;
                }
                var pp = s.getElementsByTagName('style:paragraph-properties')[0];
                if (pp) {
                    var a = pp.getAttribute('fo:text-align');
                    if (a) st.align = a === 'start' ? 'left' : (a === 'end' ? 'right' : a);
                }
                styles[s.getAttribute('style:name')] = st;
            }
            var ls = doc.getElementsByTagName('text:list-style');
            for (var j = 0; j < ls.length; j++) {
                var first = ls[j].firstElementChild;
                if (first && first.nodeName === 'text:list-level-style-number') numbered[ls[j].getAttribute('style:name')] = 1;
            }
        });

        function styleOf(name) {
            var out = {}, guard = 0;
            while (name && styles[name] && guard++ < 10) {
                var s = styles[name];
                for (var k in s) if (k !== 'parent' && !(k in out)) out[k] = s[k];
                name = s.parent;
            }
            return out;
        }
        function apply(node, name) {
            var s = styleOf(name);
            if (s.b) node.style.fontWeight = 'bold';
            if (s.i) node.style.fontStyle = 'italic';
            if (s.u) node.style.textDecoration = 'underline';
            if (s.color) node.style.color = s.color;
            if (s.size) node.style.fontSize = s.size;
            if (s.align && /^(left|right|center|justify)$/.test(s.align)) node.style.textAlign = s.align;
        }

        var SKIP = { 'text:note': 1, 'office:annotation': 1, 'office:annotation-end': 1, 'text:bookmark': 1, 'text:bookmark-start': 1,
                     'text:bookmark-end': 1, 'text:soft-page-break': 1, 'office:forms': 1, 'text:sequence-decls': 1,
                     'text:variable-decls': 1, 'table:table-columns': 1, 'table:table-column': 1, 'text:tracked-changes': 1,
                     'table:covered-table-cell': 1 };

        async function frame(n, dst) {
            var img = n.getElementsByTagName('draw:image')[0];
            if (!img) return;
            var h = img.getAttribute('xlink:href');
            var f = h && zip.file(h);
            if (!f) return;
            var mime = /\.png$/i.test(h) ? 'image/png' : /\.jpe?g$/i.test(h) ? 'image/jpeg' : /\.gif$/i.test(h) ? 'image/gif'
                     : /\.svg$/i.test(h) ? 'image/svg+xml' : /\.webp$/i.test(h) ? 'image/webp' : '';
            if (!mime) return;
            var u = URL.createObjectURL(new Blob([await f.async('uint8array')], { type: mime }));
            urls.push(u);
            var im = document.createElement('img');
            im.src = u;
            var w = n.getAttribute('svg:width');
            if (w && /^[\d.]+(cm|mm|in|pt)$/.test(w)) im.style.width = w;
            dst.appendChild(im);
        }

        async function inline(src, dst) {
            for (var n = src.firstChild; n; n = n.nextSibling) {
                if (n.nodeType === 3) { dst.appendChild(document.createTextNode(n.nodeValue)); continue; }
                if (n.nodeType !== 1 || SKIP[n.nodeName]) continue;
                switch (n.nodeName) {
                    case 'text:span': {
                        var sp = document.createElement('span');
                        apply(sp, n.getAttribute('text:style-name'));
                        await inline(n, sp);
                        dst.appendChild(sp);
                        break;
                    }
                    case 'text:s': {
                        var c = parseInt(n.getAttribute('text:c') || '1', 10) || 1;
                        dst.appendChild(document.createTextNode(new Array(c + 1).join(' ')));
                        break;
                    }
                    case 'text:tab': dst.appendChild(document.createTextNode(' ')); break;
                    case 'text:line-break': dst.appendChild(document.createElement('br')); break;
                    case 'text:a': {
                        var a = document.createElement('a');
                        var href = n.getAttribute('xlink:href') || '';
                        if (/^(https?:|mailto:)/i.test(href)) { a.href = href; a.target = '_blank'; a.rel = 'noopener'; }
                        await inline(n, a);
                        dst.appendChild(a);
                        break;
                    }
                    case 'draw:frame': await frame(n, dst); break;
                    default: await inline(n, dst);
                }
            }
        }

        async function rows(src, table) {
            for (var n = src.firstChild; n; n = n.nextSibling) {
                if (n.nodeType !== 1) continue;
                if (n.nodeName === 'table:table-row') {
                    var tr = document.createElement('tr');
                    for (var c = n.firstChild; c; c = c.nextSibling) {
                        if (c.nodeName !== 'table:table-cell') continue;
                        var td = document.createElement('td');
                        var span = parseInt(c.getAttribute('table:number-columns-spanned') || '1', 10);
                        if (span > 1) td.colSpan = span;
                        await block(c, td, false);
                        tr.appendChild(td);
                    }
                    table.appendChild(tr);
                } else if (/^table:table-(header-rows|row-group|rows)$/.test(n.nodeName)) {
                    await rows(n, table);
                }
            }
        }

        async function block(src, dst, num) {
            for (var n = src.firstChild; n; n = n.nextSibling) {
                if (n.nodeType !== 1 || SKIP[n.nodeName]) continue;
                switch (n.nodeName) {
                    case 'text:h': {
                        var lv = Math.min(6, Math.max(1, parseInt(n.getAttribute('text:outline-level') || '1', 10) || 1));
                        var h = document.createElement('h' + lv);
                        apply(h, n.getAttribute('text:style-name'));
                        await inline(n, h);
                        dst.appendChild(h);
                        break;
                    }
                    case 'text:p': {
                        var p = document.createElement('p');
                        apply(p, n.getAttribute('text:style-name'));
                        await inline(n, p);
                        if (!p.childNodes.length) p.appendChild(document.createElement('br'));
                        dst.appendChild(p);
                        break;
                    }
                    case 'text:list': {
                        var sn = n.getAttribute('text:style-name');
                        var isNum = sn ? !!numbered[sn] : num;
                        var list = document.createElement(isNum ? 'ol' : 'ul');
                        for (var li = n.firstChild; li; li = li.nextSibling) {
                            if (li.nodeName === 'text:list-item' || li.nodeName === 'text:list-header') {
                                var item = document.createElement('li');
                                await block(li, item, isNum);
                                list.appendChild(item);
                            }
                        }
                        dst.appendChild(list);
                        break;
                    }
                    case 'table:table': {
                        var t = document.createElement('table');
                        await rows(n, t);
                        dst.appendChild(t);
                        break;
                    }
                    case 'draw:frame': await frame(n, dst); break;
                    default: await block(n, dst, num);
                }
            }
        }

        var root = content.getElementsByTagName('office:text')[0];
        if (!root) throw new Error(RIICT_VIEWER_DATA[24]);
        var page = el('div', 'riict-viewer-odt');
        await block(root, page, false);
        if (!alive()) return;
        body.innerHTML = '';
        body.classList.add('is-doc');
        body.appendChild(page);
    }

    /* ---------- Klick auf eine Datei ---------- */
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[data-riict-view]');
        if (!a) return;
        // Strg/Cmd/Umschalt/Mittelklick: normal herunterladen
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        // draw.io-Zeichnungen direkt im Editor öffnen
        if (a.dataset.riictView === 'drawio' && window.RIICT_DRAWIO) { window.RIICT_DRAWIO.openFile(a); return; }
        open(a);
    });
})();
