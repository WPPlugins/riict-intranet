/**
 * RIICT Intranet – print preview (A4).
 *
 * Buttons with data-riict-print="editor" show the current content of the
 * editor in the same form, buttons with data-riict-print="content" the
 * surrounding .riict-print-source (page of a document). The preview is an
 * A4 sheet; "Print" prints only this sheet (see assets/css/print.css).
 * Texts: window.RIICT_PRINT_DATA (includes/print.php).
 */
(function () {
    'use strict';

    var T = window.RIICT_PRINT_DATA || {};
    var overlay = null;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    /** Parses HTML from the editor field without running anything. */
    function safeFragment(html) {
        var doc = new DOMParser().parseFromString('<div>' + html + '</div>', 'text/html');
        var root = doc.body.firstChild;
        root.querySelectorAll('script, style, iframe, object, embed, form, input, button, textarea, select').forEach(function (n) { n.remove(); });
        root.querySelectorAll('*').forEach(function (n) {
            Array.prototype.slice.call(n.attributes).forEach(function (a) {
                var name = a.name.toLowerCase();
                if (name.indexOf('on') === 0 || name === 'contenteditable' || name === 'spellcheck') n.removeAttribute(a.name);
                if ((name === 'href' || name === 'src') && /^\s*javascript:/i.test(a.value)) n.removeAttribute(a.name);
            });
        });
        root.querySelectorAll('.fpb-widget-toolbar, .fpb-table-bar, .fpb-img-handle, .fpb-w-image-placeholder, .fpb-w-group-add, .fpb-w-group-del, .fpb-empty-hint').forEach(function (n) { n.remove(); });
        return root;
    }

    function sourceFor(btn) {
        if (btn.getAttribute('data-riict-print') === 'editor') {
            var form = btn.closest('form');
            var field = form ? (form.querySelector('textarea[name="post_content"]') || form.querySelector('textarea')) : null;
            var html = field ? field.value : '';
            // classic editor (TinyMCE) keeps its content in the iframe until saved
            if (window.tinymce && window.tinymce.get && window.tinymce.get('post_content')) {
                html = window.tinymce.get('post_content').getContent();
            }
            var titleInput = form ? form.querySelector('input[name="post_title"], input[name="riict_doc_title"]') : null;
            function part(name) {
                var f = form ? form.querySelector('textarea[name="riict_' + name + '"]') : null;
                var v = f ? f.value : '';
                if (window.tinymce && window.tinymce.get && window.tinymce.get('riict_' + name)) v = window.tinymce.get('riict_' + name).getContent();
                return v && v.replace(/<[^>]*>|\s|&nbsp;|\u200b/g, '') || /<img/i.test(v || '') ? safeFragment(v) : null;
            }
            return { title: titleInput ? titleInput.value : '', node: safeFragment(html), header: part('header'), footer: part('footer') };
        }
        var src = btn.closest('.riict-print-source') || document.querySelector('.riict-print-source');
        if (!src) {
            var wrapEl = btn.closest('article, .entry-content, main') || document.body;
            src = wrapEl.querySelector('.riict-print-source') || wrapEl;
        }
        var clone = src.cloneNode(true);
        clone.querySelectorAll('.riict-print-actions, .riict-print-btn').forEach(function (n) { n.remove(); });
        var h = clone.querySelector('.riict-doc-header'), f = clone.querySelector('.riict-doc-footer');
        if (h) h.remove();
        if (f) f.remove();
        return { title: src.getAttribute('data-riict-title') || document.title, node: clone, header: h, footer: f };
    }

    function close() {
        if (!overlay) return;
        overlay.remove();
        overlay = null;
        document.documentElement.classList.remove('riict-print-open');
        document.removeEventListener('keydown', onKey);
    }

    function onKey(e) {
        if (e.key === 'Escape') close();
    }

    function open(btn) {
        close();
        var src = sourceFor(btn);
        overlay = el('div', 'riict-print-overlay');
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-label', T.title || 'Print preview');

        var bar = el('div', 'riict-print-bar');
        bar.appendChild(el('span', 'riict-print-bar-title', T.title || 'Print preview'));
        var titleLabel = el('label', 'riict-print-titletoggle');
        var titleCb = el('input');
        titleCb.type = 'checkbox';
        titleCb.checked = !src.header;
        titleLabel.appendChild(titleCb);
        titleLabel.appendChild(document.createTextNode(' ' + (T.withTitle || 'Print title')));
        bar.appendChild(titleLabel);
        var printBtn = el('button', 'riict-print-do', T.print || 'Print');
        printBtn.type = 'button';
        printBtn.addEventListener('click', function () { if (overlay && overlay._spaces) overlay._spaces(); window.print(); });
        var closeBtn = el('button', 'riict-print-close', T.close || 'Close');
        closeBtn.type = 'button';
        closeBtn.addEventListener('click', close);
        bar.appendChild(printBtn);
        bar.appendChild(closeBtn);
        overlay.appendChild(bar);

        var scroll = el('div', 'riict-print-scroll');
        var sheet = el('div', 'riict-print-sheet');
        function partBox(node, cls) {
            var box = el('div', cls);
            if (node) {
                node.classList.remove('riict-doc-header', 'riict-doc-footer');
                if (node.querySelector('.fpb-widget') && !node.querySelector('.fpb-content')) node.classList.add('fpb-content');
                box.appendChild(node);
            }
            return box;
        }
        var headerBox = partBox(src.header, 'riict-print-header');
        var footerBox = partBox(src.footer, 'riict-print-footer');
        // thead/tfoot are repeated on every printed page and keep the room
        // for the fixed header and footer free.
        var layout = el('table', 'riict-print-layout');
        var thead = el('thead'), tfoot = el('tfoot'), tbody = el('tbody');
        var hs = el('div', 'riict-print-hspace'), fs = el('div', 'riict-print-fspace');
        var c1 = el('td'), c2 = el('td'), c3 = el('td');
        c1.appendChild(hs); c2.appendChild(fs);
        thead.appendChild(el('tr')).appendChild(c1);
        tfoot.appendChild(el('tr')).appendChild(c2);
        tbody.appendChild(el('tr')).appendChild(c3);
        layout.appendChild(thead); layout.appendChild(tfoot); layout.appendChild(tbody);
        var title = (src.title || '').trim();
        var titleEl = el('h1', 'riict-print-title', title);
        titleEl.hidden = !title || !titleCb.checked;
        titleCb.addEventListener('change', function () { titleEl.hidden = !title || !titleCb.checked; });
        c3.appendChild(titleEl);
        var body = el('div', 'riict-print-body');
        if (!src.node || !src.node.textContent.trim() && !src.node.querySelector('img, table, hr')) {
            body.appendChild(el('p', 'riict-print-empty', T.empty || ''));
        } else {
            // Editor content is shown like saved content (.fpb-content styles).
            if (!src.node.classList.contains('fpb-content') && !src.node.querySelector('.fpb-content') && src.node.querySelector('.fpb-widget')) {
                src.node.classList.add('fpb-content');
            }
            body.appendChild(src.node);
        }
        c3.appendChild(body);
        if (src.header) sheet.appendChild(headerBox);
        sheet.appendChild(layout);
        if (src.footer) sheet.appendChild(footerBox);
        sheet.classList.toggle('has-header', !!src.header);
        sheet.classList.toggle('has-footer', !!src.footer);
        scroll.appendChild(sheet);
        overlay._spaces = function () {
            hs.style.height = src.header ? (headerBox.offsetHeight + 12) + 'px' : '0';
            fs.style.height = src.footer ? (footerBox.offsetHeight + 12) + 'px' : '0';
        };
        overlay.appendChild(scroll);

        document.body.appendChild(overlay);
        document.documentElement.classList.add('riict-print-open');
        document.addEventListener('keydown', onKey);
        printBtn.focus();
    }

    window.addEventListener('beforeprint', function () { if (overlay && overlay._spaces) overlay._spaces(); });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.riict-print-btn') : null;
        if (!btn) return;
        e.preventDefault();
        open(btn);
    });

    /* ------------------------------------------------------------------
     *  Presentation mode: shows slides (.fpb-w-slide) one by one in full
     *  screen. Arrow keys, space, Page up/down, click; Esc ends.
     *  Also used by the editor (window.RIICT_present).
     * ------------------------------------------------------------------ */
    function present(slides, startAt) {
        slides = Array.prototype.slice.call(slides || []);
        if (!slides.length) return;
        var idx = Math.min(Math.max(0, startAt || 0), slides.length - 1);
        var box = el('div', 'riict-present');
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', T.present || 'Presentation');
        box.tabIndex = -1;
        var stage = el('div', 'riict-present-stage');
        var counter = el('div', 'riict-present-counter');
        var prev = el('button', 'riict-present-nav riict-present-prev', '‹');
        var next = el('button', 'riict-present-nav riict-present-next', '›');
        var end = el('button', 'riict-present-end', '✕');
        prev.type = next.type = end.type = 'button';
        prev.title = T.prev || 'Previous slide';
        next.title = T.next || 'Next slide';
        end.title = T.end || 'End presentation (Esc)';
        box.appendChild(stage); box.appendChild(prev); box.appendChild(next); box.appendChild(end); box.appendChild(counter);

        function clean(node) {
            node.querySelectorAll('.fpb-ed-only, .fpb-sl-frame').forEach(function (n) { n.remove(); });
            node.querySelectorAll('[contenteditable]').forEach(function (n) { n.removeAttribute('contenteditable'); });
            node.querySelectorAll('.fpb-sl-active').forEach(function (n) { n.classList.remove('fpb-sl-active'); });
            return node;
        }
        function fit() {
            var cur = stage.firstChild;
            if (!cur) return;
            var w = window.innerWidth, h = window.innerHeight;
            var sw = Math.min(w, h * 16 / 9);
            cur.style.width = sw + 'px';
        }
        function show(i) {
            idx = Math.min(Math.max(0, i), slides.length - 1);
            stage.innerHTML = '';
            var wrapEl = el('div', 'fpb-content riict-present-slide');
            var s = clean(slides[idx].cloneNode(true));
            wrapEl.appendChild(s);
            stage.appendChild(wrapEl);
            counter.textContent = (idx + 1) + ' / ' + slides.length;
            prev.disabled = idx === 0;
            next.disabled = idx === slides.length - 1;
            fit();
        }
        function close() {
            document.removeEventListener('keydown', onKeyP, true);
            window.removeEventListener('resize', fit);
            if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
            box.remove();
            document.documentElement.classList.remove('riict-present-open');
        }
        function onKeyP(e) {
            var k = e.key;
            if (k === 'Escape') { e.preventDefault(); close(); }
            else if (k === 'ArrowRight' || k === 'ArrowDown' || k === 'PageDown' || k === ' ' || k === 'Enter') { e.preventDefault(); show(idx + 1); }
            else if (k === 'ArrowLeft' || k === 'ArrowUp' || k === 'PageUp' || k === 'Backspace') { e.preventDefault(); show(idx - 1); }
            else if (k === 'Home') { e.preventDefault(); show(0); }
            else if (k === 'End') { e.preventDefault(); show(slides.length - 1); }
        }
        prev.addEventListener('click', function (e) { e.stopPropagation(); show(idx - 1); });
        next.addEventListener('click', function (e) { e.stopPropagation(); show(idx + 1); });
        end.addEventListener('click', function (e) { e.stopPropagation(); close(); });
        stage.addEventListener('click', function (e) {
            if (e.target.closest('a[href]')) return;
            show(e.clientX < window.innerWidth / 3 ? idx - 1 : idx + 1);
        });
        document.addEventListener('fullscreenchange', function onFs() {
            if (!document.fullscreenElement && box.parentNode && box._wasFull) close();
            if (!box.parentNode) document.removeEventListener('fullscreenchange', onFs);
            box._wasFull = !!document.fullscreenElement;
        });
        document.addEventListener('keydown', onKeyP, true);
        window.addEventListener('resize', fit);
        document.body.appendChild(box);
        document.documentElement.classList.add('riict-present-open');
        if (box.requestFullscreen) box.requestFullscreen().catch(function () {});
        box.focus();
        show(idx);
    }
    window.RIICT_present = present;

    document.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('.riict-present-btn') : null;
        if (!b) return;
        e.preventDefault();
        var scope = b.closest('article, .entry-content, main') || document;
        var src = scope.querySelector('.riict-print-source') || document.querySelector('.riict-print-source') || document;
        present(src.querySelectorAll('.fpb-w-slide'), 0);
    });

    // Link from the dashboard: …?riict_print=1 opens the preview directly.
    function autoOpen() {
        if (!/[?&]riict_print=1(&|$)/.test(window.location.search)) return;
        var btn = document.querySelector('.riict-print-btn[data-riict-print="content"]');
        if (btn) open(btn);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', autoOpen);
    else autoOpen();
})();
