/**
 * RIICT Intranet – file browser (uploads, drag and drop).
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
(function () {
    function bytes(n) {
        if (n > 1073741824) return (n / 1073741824).toFixed(1) + ' GB';
        if (n > 1048576) return (n / 1048576).toFixed(1) + ' MB';
        if (n > 1024) return (n / 1024).toFixed(1) + ' KB';
        return n + ' B';
    }

    document.addEventListener('change', function (e) {
        var input = e.target;
        if (!input.classList || !input.classList.contains('riict-folders-dir-input')) return;

        var form   = input.closest('form');
        var holder = form.querySelector('.riict-folders-dir-paths');
        var info   = form.querySelector('.riict-folders-dir-info');
        holder.innerHTML = '';

        var total = 0;
        for (var i = 0; i < input.files.length; i++) {
            var f = input.files[i];
            total += f.size;
            var hidden = document.createElement('input');
            hidden.type  = 'hidden';
            hidden.name  = 'file_paths[]';
            hidden.value = f.webkitRelativePath || f.name;
            holder.appendChild(hidden);
        }

        if (info) {
            info.textContent = input.files.length
                ? input.files.length + RIICT_FOLDERS_DATA[0] + bytes(total) + ')'
                : '';
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('riict-folders-dir-form')) return;
        var input = form.querySelector('.riict-folders-dir-input');
        if (!input || !input.files.length) {
            e.preventDefault();
            alert(RIICT_FOLDERS_DATA[1]);
        }
    });

    /* ======================= DRAG & DROP ======================= */

    var MSG = {
        no_access: RIICT_FOLDERS_DATA[2],
        folder_not_found: RIICT_FOLDERS_DATA[3],
        no_file: RIICT_FOLDERS_DATA[4],
        upload_error: RIICT_FOLDERS_DATA[5]
    };

    // Ordner rekursiv auslesen (Chrome, Edge, Firefox, Safari)
    function readEntry(entry, path, out) {
        return new Promise(function (resolve) {
            if (entry.isFile) {
                entry.file(function (f) {
                    out.push({ file: f, path: path + f.name });
                    resolve();
                }, function () { resolve(); });
            } else if (entry.isDirectory) {
                var reader = entry.createReader();
                var all = [];
                (function readBatch() {
                    reader.readEntries(function (entries) {
                        if (!entries.length) {
                            Promise.all(all.map(function (e) {
                                return readEntry(e, path + entry.name + '/', out);
                            })).then(resolve);
                        } else {
                            all = all.concat(Array.prototype.slice.call(entries));
                            readBatch(); // readEntries liefert max. 100 pro Aufruf
                        }
                    }, function () { resolve(); });
                })();
            } else {
                resolve();
            }
        });
    }

    function collect(dt) {
        var out = [];
        var items = dt.items;
        if (items && items.length && items[0].webkitGetAsEntry) {
            var jobs = [];
            for (var i = 0; i < items.length; i++) {
                var en = items[i].webkitGetAsEntry && items[i].webkitGetAsEntry();
                if (en) jobs.push(readEntry(en, '', out));
            }
            return Promise.all(jobs).then(function () { return out; });
        }
        for (var j = 0; j < dt.files.length; j++) {
            out.push({ file: dt.files[j], path: dt.files[j].name });
        }
        return Promise.resolve(out);
    }

    // In Pakete aufteilen (max_file_uploads / post_max_size)
    function chunks(list, maxFiles, maxBytes) {
        var res = [], cur = [], size = 0;
        var limit = Math.floor(maxBytes * 0.9);
        list.forEach(function (it) {
            if (cur.length && (cur.length >= maxFiles || size + it.file.size > limit)) {
                res.push(cur); cur = []; size = 0;
            }
            cur.push(it); size += it.file.size;
        });
        if (cur.length) res.push(cur);
        return res;
    }

    function upload(zone, list) {
        var maxFiles = parseInt(zone.dataset.maxFiles, 10) || 20;
        var maxBytes = parseInt(zone.dataset.maxBytes, 10) || 8388608;
        var maxFile  = parseInt(zone.dataset.maxFile, 10) || maxBytes;
        var prog   = zone.querySelector('.riict-folders-dropzone-progress');
        var bar    = zone.querySelector('.riict-folders-dropzone-bar span');
        var status = zone.querySelector('.riict-folders-dropzone-status');

        var tooBig = list.filter(function (it) { return it.file.size > maxFile; }).length;
        list = list.filter(function (it) { return it.file.size <= maxFile; });

        var parts = chunks(list, maxFiles, maxBytes);
        var done = 0, ok = 0, skip = tooBig, total = list.length;

        prog.hidden = false;
        zone.classList.add('is-busy');

        function next(i) {
            if (i >= parts.length) {
                status.textContent = ok + RIICT_FOLDERS_DATA[6] + (skip ? ', ' + skip + RIICT_FOLDERS_DATA[7] : '') + RIICT_FOLDERS_DATA[8];
                bar.style.width = '100%';
                var url = new URL(window.location.href);
                url.searchParams.set('fmsg', 'folder_uploaded');
                url.searchParams.set('fok', ok);
                url.searchParams.set('fskip', skip);
                url.searchParams.set('folder', zone.dataset.target);
                url.hash = zone.dataset.anchor || '';
                setTimeout(function () { window.location.href = url.toString(); }, 600);
                return;
            }
            var fd = new FormData();
            fd.append('riict_folder_action', 'upload_folder');
            fd.append('riict_folder_nonce', zone.dataset.nonce);
            fd.append('target_folder', zone.dataset.target);
            fd.append('riict_folder_anchor', zone.dataset.anchor || '');
            fd.append('riict_ajax', '1');
            parts[i].forEach(function (it) {
                fd.append('folder_upload[]', it.file, it.file.name);
                fd.append('file_paths[]', it.path);
            });
            status.textContent = RIICT_FOLDERS_DATA[9] + done + ' / ' + total;

            fetch(window.location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success) {
                        throw new Error(MSG[res && res.msg] || RIICT_FOLDERS_DATA[10]);
                    }
                    ok += res.ok; skip += res.skip;
                    done += parts[i].length;
                    bar.style.width = Math.round(done / total * 100) + '%';
                    next(i + 1);
                })
                .catch(function (err) {
                    zone.classList.remove('is-busy');
                    status.textContent = '⚠️ ' + (err.message || RIICT_FOLDERS_DATA[11]);
                });
        }

        if (!total) {
            status.textContent = RIICT_FOLDERS_DATA[12];
            zone.classList.remove('is-busy');
            return;
        }
        next(0);
    }

    document.addEventListener('dragover', function (e) {
        var zone = e.target.closest && e.target.closest('.riict-folders-dropzone');
        if (!zone) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'copy';
        zone.classList.add('is-over');
    });
    document.addEventListener('dragleave', function (e) {
        var zone = e.target.closest && e.target.closest('.riict-folders-dropzone');
        if (zone && !zone.contains(e.relatedTarget)) zone.classList.remove('is-over');
    });
    document.addEventListener('drop', function (e) {
        var zone = e.target.closest && e.target.closest('.riict-folders-dropzone');
        if (!zone) return;
        e.preventDefault();
        zone.classList.remove('is-over');
        if (zone.classList.contains('is-busy')) return;
        collect(e.dataTransfer).then(function (list) { upload(zone, list); });
    });
})();

/* ======================= BATCH & FREIGABELINKS ======================= */

(function () {
    var D = window.RIICT_FOLDERS_DATA || {};
    if (!D.nonce) return;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }
    function hidden(name, value) {
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = name; i.value = value;
        return i;
    }
    function bar() { return document.querySelector('.riict-folders-batch'); }
    function selectedRels() {
        return Array.prototype.slice.call(document.querySelectorAll('.riict-fcheck:checked')).map(function (cb) { return cb.dataset.rel; });
    }

    function updateBar() {
        var b = bar();
        if (!b) return;
        var n = selectedRels().length;
        var count = b.querySelector('.riict-folders-batch-count');
        if (count) {
            count.hidden = !n;
            count.textContent = n + ' ' + (D[13] || '');
        }
        Array.prototype.forEach.call(b.querySelectorAll('.riict-folders-batch-btn'), function (btn) { btn.disabled = !n; });
        var all = b.querySelector('.riict-fcheck-all');
        var boxes = document.querySelectorAll('.riict-fcheck');
        if (all) all.checked = n > 0 && n === boxes.length;
    }

    document.addEventListener('change', function (e) {
        if (!e.target.classList) return;
        if (e.target.classList.contains('riict-fcheck')) { updateBar(); return; }
        if (e.target.classList.contains('riict-fcheck-all')) {
            Array.prototype.forEach.call(document.querySelectorAll('.riict-fcheck'), function (cb) { cb.checked = e.target.checked; });
            updateBar();
        }
    });

    function submitBatch(action, extras) {
        var b = bar();
        var rels = selectedRels();
        if (!b || !rels.length) { alert(D[15] || ''); return; }
        var form = document.createElement('form');
        form.method = 'post';
        form.style.display = 'none';
        form.appendChild(hidden('riict_folder_action', action));
        form.appendChild(hidden('riict_folder_nonce', D.nonce));
        form.appendChild(hidden('riict_folder_anchor', b.dataset.anchor || ''));
        form.appendChild(hidden('folder', b.dataset.folder || ''));
        Object.keys(extras || {}).forEach(function (k) { form.appendChild(hidden(k, extras[k])); });
        rels.forEach(function (rel) { form.appendChild(hidden('file_paths[]', rel)); });
        document.body.appendChild(form);
        form.submit();
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.riict-folders-batch-btn');
        if (!btn) return;
        var kind = btn.dataset.batch;
        if (kind === 'delete') {
            if (window.confirm(D[14] || '')) submitBatch('batch_delete', {});
            return;
        }
        if (kind === 'move') {
            var b = bar();
            var t = b && b.querySelector('.riict-folders-batch-target');
            if (!t || !t.value) { alert(D[1] || ''); return; }
            submitBatch('batch_move', { target_folder: t.value });
            return;
        }
        if (kind === 'zip') submitBatch('batch_zip', {});
    });

    function post(action, fields, done) {
        var fd = new FormData();
        fd.append('riict_folder_action', action);
        fd.append('riict_folder_nonce', D.nonce);
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        fetch(window.location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(done)
            .catch(function () { done(null); });
    }

    function shareRow(dlg, list, url, token, expires) {
        var row = el('div', 'riict-share-row');
        var input = el('input');
        input.readOnly = true;
        input.value = url;
        row.appendChild(input);
        var meta = el('span', 'riict-share-expires', expires ? (D[22] || '') + ' ' + new Date(expires * 1000).toLocaleDateString() : (D[21] || ''));
        row.appendChild(meta);
        var copy = el('button', 'riict-share-copy', D[18] || '');
        copy.type = 'button';
        copy.addEventListener('click', function () {
            input.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
            if (!ok && navigator.clipboard) { navigator.clipboard.writeText(url); ok = true; }
            if (ok) { copy.textContent = D[19] || ''; setTimeout(function () { copy.textContent = D[18] || ''; }, 1500); }
        });
        row.appendChild(copy);
        var del = el('button', 'riict-share-revoke', D[20] || '');
        del.type = 'button';
        del.addEventListener('click', function () {
            post('share_delete', { token: token }, function (res) {
                if (res && res.success) row.remove();
            });
        });
        row.appendChild(del);
        list.appendChild(row);
    }

    function shareDialog(rel, name) {
        var dlg = el('div', 'riict-share-dialog');
        var box = el('div', 'riict-share-box');
        dlg.appendChild(box);
        var head = el('div', 'riict-share-head');
        head.appendChild(el('h3', null, (D[16] || '') + ': ' + name));
        var close = el('button', 'riict-share-close', '✕');
        close.type = 'button';
        close.addEventListener('click', function () { dlg.remove(); document.removeEventListener('keydown', onKey); });
        head.appendChild(close);
        box.appendChild(head);
        box.appendChild(el('p', 'riict-share-hint', D[26] || ''));

        var list = el('div', 'riict-share-list');
        box.appendChild(list);

        var row = el('div', 'riict-share-new');
        var select = el('select');
        [['1', D[23] || '1'], ['7', D[24] || '7'], ['30', D[25] || '30'], ['0', D[21] || '']].forEach(function (o) {
            var op = el('option', null, o[1]);
            op.value = o[0];
            select.appendChild(op);
        });
        row.appendChild(select);
        var create = el('button', 'riict-share-create', D[17] || '');
        create.type = 'button';
        create.addEventListener('click', function () {
            post('share_create', { file: rel, days: select.value }, function (res) {
                if (res && res.success) {
                    shareRow(dlg, list, res.url, res.token, res.expires || 0);
                }
            });
        });
        row.appendChild(create);
        box.appendChild(row);

        function onKey(e) { if (e.key === 'Escape') { dlg.remove(); document.removeEventListener('keydown', onKey); } }
        document.addEventListener('keydown', onKey);
        dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.remove(); document.removeEventListener('keydown', onKey); } });
        document.body.appendChild(dlg);

        post('share_list', { file: rel }, function (res) {
            if (res && res.success) {
                (res.shares || []).forEach(function (s) { shareRow(dlg, list, s.url, s.token, s.expires); });
            }
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.riict-folders-share-btn');
        if (!btn) return;
        shareDialog(btn.dataset.rel, btn.dataset.name);
    });
})();
