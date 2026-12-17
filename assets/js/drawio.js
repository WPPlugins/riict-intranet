/**
 * RIICT Intranet – drawings with draw.io and DWG/DXF import.
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
(function () {
    "use strict";
    var CFG = RIICT_DRAWIO_DATA[0];
    var MSG = {
        no_access: RIICT_DRAWIO_DATA[1],
        empty_name: RIICT_DRAWIO_DATA[2],
        invalid_type: RIICT_DRAWIO_DATA[3],
        file_too_large: RIICT_DRAWIO_DATA[4],
        folder_not_found: RIICT_DRAWIO_DATA[5],
        upload_error: RIICT_DRAWIO_DATA[6]
    };
    var wrap = null, frame = null, state = null, saved = false;

    function origin() { try { return new URL(CFG.url, location.href).origin; } catch (e) { return '*'; } }

    function editorUrl(readonly) {
        var u = CFG.url + (CFG.url.indexOf('?') > -1 ? '&' : '?') + 'embed=1&proto=json&spin=1&lang=' + encodeURIComponent(CFG.lang) + '&libraries=1&ui=kennedy';
        return u + (readonly ? '&noSaveBtn=1&saveAndExit=0' : '&saveAndExit=1');
    }

    function post(msg) {
        if (frame && frame.contentWindow) frame.contentWindow.postMessage(JSON.stringify(msg), origin());
    }

    function close(reload) {
        if (wrap) { wrap.remove(); wrap = null; frame = null; }
        if (!document.querySelector('.riict-viewer:not([hidden])')) {
            document.documentElement.classList.remove('riict-viewer-open');
        }
        if (reload) location.reload();
    }

    /**
     * opts: xml, name, folder, mode ('new'|'overwrite'), readonly, isNew
     */
    function openEditor(opts) {
        close(false);
        state = opts;
        saved = false;
        wrap = document.createElement('div');
        wrap.className = 'riict-drawio';
        frame = document.createElement('iframe');
        frame.className = 'riict-drawio-frame';
        frame.title = RIICT_DRAWIO_DATA[7] + (opts.name || RIICT_DRAWIO_DATA[8]);
        frame.src = editorUrl(!!opts.readonly);
        wrap.appendChild(frame);
        document.body.appendChild(wrap);
        document.documentElement.classList.add('riict-viewer-open');
    }

    function sendSave(xml, name, folder, mode) {
        var fd = new FormData();
        fd.append('riict_folder_action', 'drawio_save');
        fd.append('riict_folder_nonce', CFG.nonce);
        fd.append('riict_ajax', '1');
        fd.append('folder', folder || '');
        fd.append('drawio_name', name || RIICT_DRAWIO_DATA[9]);
        fd.append('mode', mode || 'new');
        fd.append('xml', xml || '');
        return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) throw new Error(MSG[res && res.msg] || RIICT_DRAWIO_DATA[10]);
                return res;
            });
    }

    function save(xml, exit) {
        post({ action: 'spinner', show: true, messageKey: 'saving' });
        sendSave(xml, state.name, state.folder, state.mode).then(function (res) {
            post({ action: 'spinner', show: false });
            saved = true;
            state.mode = 'overwrite';
            state.isNew = false;
            if (res.name) state.name = res.name;
            post({ action: 'status', message: RIICT_DRAWIO_DATA[11] + state.name, modified: false });
            if (exit) close(true);
        }).catch(function (err) {
            post({ action: 'spinner', show: false });
            post({ action: 'status', message: '⚠️ ' + err.message, modified: true });
            alert(RIICT_DRAWIO_DATA[12] + err.message);
        });
    }

    window.addEventListener('message', function (e) {
        if (!frame || e.source !== frame.contentWindow) return;
        var m;
        try { m = typeof e.data === 'string' ? JSON.parse(e.data) : e.data; } catch (x) { return; }
        if (!m || !m.event) return;

        if (m.event === 'init') {
            var load = { action: 'load', xml: state.xml || '', autosave: 0, title: state.name || RIICT_DRAWIO_DATA[13] };
            if (state.isNew) load.modified = 'unsavedChanges';
            post(load);
            if (state.readonly) post({ action: 'status', message: RIICT_DRAWIO_DATA[14], modified: false });
        } else if (m.event === 'save') {
            if (!state.readonly) save(m.xml, !!m.exit);
        } else if (m.event === 'exit') {
            close(saved);
        }
    });

    function openFile(link) {
        var d = link.dataset;
        fetch(d.src, { credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
            .then(function (xml) {
                openEditor({ xml: xml, name: d.name, folder: d.folder || '', mode: 'overwrite', readonly: d.write !== '1' });
            })
            .catch(function (e) { alert(RIICT_DRAWIO_DATA[15] + e.message); });
    }

    function newDrawing(folder) {
        var n = prompt(RIICT_DRAWIO_DATA[16], RIICT_DRAWIO_DATA[17]);
        if (n === null) return;
        n = n.trim().replace(/\.drawio$/i, '');
        if (!n) return;
        openEditor({ xml: '', name: n + '.drawio', folder: folder, mode: 'new', isNew: true });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('.riict-drawio-new');
        if (!b) return;
        e.preventDefault();
        newDrawing(b.getAttribute('data-folder') || '');
    });

    /* ================= DWG / DXF ================= */

    var convP = null, dwgP = null;
    function loadConv() {
        if (window.Dxf2Drawio) return Promise.resolve();
        if (!convP) {
            convP = new Promise(function (res, rej) {
                var s = document.createElement('script');
                s.src = CFG.conv;
                s.onload = res;
                s.onerror = function () { convP = null; rej(new Error(RIICT_DRAWIO_DATA[18])); };
                document.head.appendChild(s);
            });
        }
        return convP;
    }
    function loadDwg() {
        if (!dwgP) {
            dwgP = (async function () {
                var mod = await import(CFG.libredwg + '/libredwg-web.js?ver=' + CFG.ver);
                var Lib = mod.LibreDwg || (mod.default && mod.default.LibreDwg);
                if (!Lib) throw new Error(RIICT_DRAWIO_DATA[19]);
                return Lib.create(CFG.libredwg);
            })();
            dwgP.catch(function () { dwgP = null; });
        }
        return dwgP;
    }

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text != null) e.textContent = text;
        return e;
    }

    function draw(r, cv) {
        var box = cv.parentElement, dpr = window.devicePixelRatio || 1;
        var W = box.clientWidth, H = box.clientHeight;
        cv.width = W * dpr; cv.height = H * dpr;
        var g = cv.getContext('2d');
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        g.clearRect(0, 0, W, H);
        var b = r.bbox, pad = 24;
        var k = Math.min((W - 2 * pad) / Math.max(b[2] - b[0], 1e-9), (H - 2 * pad) / Math.max(b[3] - b[1], 1e-9));
        var ox = (W - (b[2] - b[0]) * k) / 2, oy = (H - (b[3] - b[1]) * k) / 2;
        var X = function (x) { return ox + (x - b[0]) * k; }, Y = function (y) { return oy + (b[3] - y) * k; };
        var ink = '#1d2a33';
        var col = function (c) { var u = (c || '#000000').toUpperCase(); return (u === '#000000' || u === '#FFFFFF') ? ink : u; };
        var hidden = {};
        Object.keys(r.doc.layers).forEach(function (n) { var L = r.doc.layers[n]; if (L.off || L.frozen) hidden[n] = 1; });
        g.lineCap = 'round'; g.lineJoin = 'round';
        r.prims.forEach(function (p) {
            var lay = p.group ? p.group.layer : p.layer;
            if (hidden[lay]) return;
            g.strokeStyle = g.fillStyle = col(p.color);
            g.lineWidth = p.lineweight > 0 ? Math.min(3, Math.max(1, p.lineweight / 35)) : 1;
            if (p.kind === 'poly') {
                g.beginPath();
                p.pts.forEach(function (q, i) { i ? g.lineTo(X(q[0]), Y(q[1])) : g.moveTo(X(q[0]), Y(q[1])); });
                if (p.closed) g.closePath();
                g.stroke();
            } else if (p.kind === 'circle') {
                g.beginPath(); g.arc(X(p.c[0]), Y(p.c[1]), Math.max(0.5, p.r * k), 0, Math.PI * 2); g.stroke();
            } else if (p.kind === 'text') {
                var fs = p.h * k * 1.4;
                if (fs < 2) return;
                g.save(); g.translate(X(p.p[0]), Y(p.p[1])); g.rotate(-p.ang);
                g.font = fs + 'px -apple-system, "Segoe UI", Roboto, sans-serif';
                g.textAlign = p.ax === 0 ? 'left' : p.ax === 1 ? 'right' : 'center';
                g.textBaseline = p.ay === 0 ? 'top' : p.ay === 1 ? 'alphabetic' : 'middle';
                var lines = p.text.split('\n'), lh = fs * 1.2;
                var sy = p.ay === 0 ? 0 : p.ay === 1 ? -(lines.length - 1) * lh : -(lines.length - 1) * lh / 2;
                lines.forEach(function (l, i) { g.fillText(l, 0, sy + i * lh); });
                g.restore();
            }
        });
    }

    async function renderCad(link, body, alive, loading) {
        var d = link.dataset;
        await loadConv();
        var resp = await fetch(d.src, { credentials: 'same-origin' });
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        var buf = await resp.arrayBuffer();
        if (!alive()) return;

        var head = new TextDecoder('latin1').decode(new Uint8Array(buf, 0, Math.min(6, buf.byteLength)));
        var dxf = buf;
        if (/\.dwg$/i.test(d.name) || /^AC10\d\d/.test(head)) {
            loading(RIICT_DRAWIO_DATA[20]);
            var lib = await loadDwg();
            dxf = lib.dwg_write_dxf(buf);
            if (!dxf || !dxf.length) throw new Error(RIICT_DRAWIO_DATA[21]);
        }
        if (!alive()) return;

        var base = d.name.replace(/\.(dwg|dxf)$/i, '');
        var r = window.Dxf2Drawio.convert(dxf, { targetWidth: 3000, groups: true, hiddenLayers: true, mono: false, name: base });
        if (!r.cellCount) throw new Error(RIICT_DRAWIO_DATA[22]);

        body.innerHTML = '';
        body.classList.add('is-cad');

        var bar = el('div', 'riict-cad-bar');
        var info = el('div', 'riict-cad-info',
            r.cellCount.toLocaleString('de-CH') + RIICT_DRAWIO_DATA[23] + r.layerCount + RIICT_DRAWIO_DATA[24] + r.groupCount.toLocaleString('de-CH') + RIICT_DRAWIO_DATA[25]);
        var skipped = Object.keys(r.stats.skipped).map(function (k) { return k + ' ' + r.stats.skipped[k]; }).join(', ');
        if (skipped) info.title = RIICT_DRAWIO_DATA[26] + skipped;
        var acts = el('div', 'riict-cad-actions');
        var canWrite = d.write === '1';

        var edit = el('button', 'riict-viewer-btn riict-viewer-btn-primary', canWrite ? RIICT_DRAWIO_DATA[27] : RIICT_DRAWIO_DATA[28]);
        edit.type = 'button';
        edit.addEventListener('click', function () {
            openEditor({ xml: r.xml, name: base + '.drawio', folder: d.folder || '', mode: 'new', isNew: canWrite, readonly: !canWrite });
        });
        acts.appendChild(edit);

        if (canWrite) {
            var store = el('button', 'riict-viewer-btn', RIICT_DRAWIO_DATA[29]);
            store.type = 'button';
            store.addEventListener('click', function () {
                store.disabled = true;
                store.textContent = RIICT_DRAWIO_DATA[30];
                sendSave(r.xml, base + '.drawio', d.folder || '', 'new').then(function () {
                    location.reload();
                }).catch(function (err) {
                    store.disabled = false;
                    store.textContent = RIICT_DRAWIO_DATA[31];
                    alert(err.message);
                });
            });
            acts.appendChild(store);
        }
        bar.appendChild(info);
        bar.appendChild(acts);

        var box = el('div', 'riict-cad-canvas');
        var cv = document.createElement('canvas');
        box.appendChild(cv);
        body.appendChild(bar);
        body.appendChild(box);
        draw(r, cv);

        var t;
        var onResize = function () {
            if (!document.body.contains(cv)) { window.removeEventListener('resize', onResize); return; }
            clearTimeout(t); t = setTimeout(function () { draw(r, cv); }, 120);
        };
        window.addEventListener('resize', onResize);
    }

    window.RIICT_DRAWIO = { openFile: openFile, newDrawing: newDrawing, renderCad: renderCad, openEditor: openEditor };
})();
