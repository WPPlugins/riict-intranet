/**
 * RIICT Intranet – e-mail client (front end of [riict_mail]).
 *
 * Talks to the REST routes in includes/mail.php. Messages are shown in a
 * sandboxed iframe (no scripts, external images only on request). New mails
 * are written in the editor of the intranet (templates, Word functions).
 * Data: window.RIICT_MAIL_DATA.
 */
(function () {
    'use strict';

    var D = window.RIICT_MAIL_DATA || {};
    var T = D.t || {};
    var app = null;

    var state = {
        folders: [],
        folder: 'INBOX',
        special: 'inbox',
        page: 1,
        q: '',
        total: 0,
        items: [],
        uid: 0,
        msg: null,
        paneMsg: null,
        remote: false,
        contacts: {},
        selected: {},
        lastChecked: -1,
        tabs: [],
        tab: '',
        unread: false,
        scope: ''
    };
    var TAB_STORAGE = 'riict_mail_tabs_v1';

    function storageKey() {
        return TAB_STORAGE + ':' + (D.box || '0');
    }

    function saveTabs() {
        try {
            sessionStorage.setItem(storageKey(), JSON.stringify({
                folder: state.folder,
                tab: state.tab,
                pane: state.paneMsg ? { uid: state.paneMsg.uid, source: state.paneMsg.source || state.folder } : null,
                tabs: state.tabs.map(function (t) {
                    return { key: t.key, uid: t.uid, source: t.source, folder: t.folder, subject: t.subject || T.noSubject };
                })
            }));
        } catch (e) { /* ignore */ }
    }

    function readTabState() {
        try {
            var raw = sessionStorage.getItem(storageKey());
            if (!raw) return null;
            var data = JSON.parse(raw);
            return data && Array.isArray(data.tabs) ? data : null;
        } catch (e) { return null; }
    }

    function restoreTabs(folder) {
        var data = readTabState();
        if (!data || data.folder !== folder) return null;
        try {
            state.tabs = data.tabs.map(function (t) {
                return { key: t.key, uid: parseInt(t.uid, 10), source: t.source || folder, folder: t.folder || folder, subject: t.subject || T.noSubject, msg: null, remote: false, remoteLoaded: false };
            }).filter(function (t) { return t.key && t.uid; });
            state.tab = data.tab && findTab(data.tab) ? data.tab : '';
            return data;
        } catch (e) { state.tabs = []; state.tab = ''; return null; }
    }
    var compose = {
        mode: 'new',
        files: [],      // File objects
        store: [],      // relative paths in the file store
        fwd: [],        // {part, name, size} of the forwarded message
        fwdUid: 0,
        fwdFolder: '',
        inReplyTo: '',
        references: '',
        replyUid: 0,
        replyFolder: '',
        dirty: false,
        draftId: '',
        draftTimer: null,
        draftSnapshot: ''
    };

    /* ------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------ */
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }
    function $(sel, root) { return (root || app).querySelector(sel); }
    function fmt(str) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return String(str || '').replace(/%(\d)\$[sd]|%[sd]/g, function (m, n) {
            return n ? args[parseInt(n, 10) - 1] : args[i++];
        });
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function size(n) {
        if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
        if (n >= 1024) return Math.round(n / 1024) + ' KB';
        return n + ' B';
    }
    function addr(a) {
        if (!a) return '';
        return a.name ? a.name + ' <' + a.email + '>' : a.email;
    }
    function addrShort(list) {
        return (list || []).map(function (a) { return a.name || a.email; }).join(', ');
    }
    function dateShort(ts) {
        if (!ts) return '';
        var d = new Date(ts * 1000), now = new Date();
        try {
            if (d.toDateString() === now.toDateString()) {
                return d.toLocaleTimeString(D.locale, { hour: '2-digit', minute: '2-digit' });
            }
            return d.toLocaleDateString(D.locale, { day: '2-digit', month: '2-digit', year: d.getFullYear() === now.getFullYear() ? undefined : '2-digit' });
        } catch (e) { return d.toLocaleString(); }
    }
    function dateLong(ts) {
        if (!ts) return '';
        try { return new Date(ts * 1000).toLocaleString(D.locale, { dateStyle: 'full', timeStyle: 'short' }); }
        catch (e) { return new Date(ts * 1000).toLocaleString(); }
    }
    var CONTACTS_STORAGE = 'riict_mail_contacts_v1';
    function contactsKey() { return CONTACTS_STORAGE + ':' + (D.box || '0'); }
    function loadStoredContacts() {
        try {
            var raw = localStorage.getItem(contactsKey());
            var data = raw ? JSON.parse(raw) : null;
            if (data && typeof data === 'object') {
                Object.keys(data).forEach(function (k) {
                    if (typeof data[k] === 'string' && !state.contacts[k]) state.contacts[k] = data[k];
                });
            }
        } catch (e) { /* ignore */ }
    }
    function storeContacts() {
        try {
            var out = {}, keys = Object.keys(state.contacts);
            keys.slice(-300).forEach(function (k) { out[k] = state.contacts[k]; });
            localStorage.setItem(contactsKey(), JSON.stringify(out));
        } catch (e) { /* ignore */ }
    }
    function remember(list) {
        var added = false;
        (list || []).forEach(function (a) {
            if (!a || !a.email) return;
            if (!state.contacts[a.email.toLowerCase()]) added = true;
            state.contacts[a.email.toLowerCase()] = addr(a);
        });
        if (added) storeContacts();
    }

    var toastTimer = null;
    var lastUndo = null;
    function hideToast() {
        var t = $('.riict-mail-toast');
        if (t) t.hidden = true;
        clearTimeout(toastTimer);
        lastUndo = null;
    }
    function toast(text, isError, html, action) {
        var t = $('.riict-mail-toast');
        if (!t) { t = el('div', 'riict-mail-toast'); app.appendChild(t); }
        t.className = 'riict-mail-toast' + (isError ? ' is-error' : '');
        t.innerHTML = '';
        if (html) {
            var wrap = el('span');
            wrap.innerHTML = html;
            t.appendChild(wrap);
        } else {
            t.appendChild(document.createTextNode(text || ''));
        }
        lastUndo = null;
        if (action && action.label && action.run) {
            var b = el('button', 'riict-mail-toast-action', action.label);
            b.type = 'button';
            b.addEventListener('click', function (e) {
                e.preventDefault();
                hideToast();
                action.run();
            });
            t.appendChild(b);
            lastUndo = action.run;
        }
        t.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { t.hidden = true; lastUndo = null; }, action ? 8000 : (isError ? 9000 : 4500));
    }

    function api(path, params, method, body) {
        var url = D.rest + path;
        params = params || {};
        if (D.box && !params.box) params.box = D.box;
        if (params) {
            var qs = Object.keys(params).filter(function (k) { return params[k] !== undefined && params[k] !== null && params[k] !== ''; })
                .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
            if (qs) url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
        }
        var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': D.nonce } };
        if (body instanceof FormData) opts.body = body;
        else if (body) { opts.body = JSON.stringify(body); opts.headers['Content-Type'] = 'application/json'; }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) throw new Error(decode((j && j.message) || (T.error + ' ' + r.status)));
                return j;
            });
        });
    }

    function decode(s) {
        var t = document.createElement('textarea');
        t.innerHTML = String(s);
        return t.value;
    }

    function attUrl(folder, uid, part, inline) {
        var u = D.attUrl + '&box=' + encodeURIComponent(D.box || '') + '&folder=' + encodeURIComponent(folder) + '&uid=' + uid + '&part=' + encodeURIComponent(part) + '&_wpnonce=' + D.attNonce;
        return inline ? u + '&inline=1' : u;
    }

    /* ------------------------------------------------------------------
     * Folders
     * ------------------------------------------------------------------ */
    var ICON = { inbox: '📥', sent: '📤', trash: '🗑', drafts: '📝', junk: '⚠', archive: '🗄', virtual: '🗂' };

    function folderLabel(f) {
        return f.special && T[f.special === 'inbox' ? 'inbox' : f.special] && f.depth === 0 ? T[f.special === 'inbox' ? 'inbox' : f.special] : f.label;
    }
    function isVirtual(name) { return String(name || '').indexOf('vfolder:') === 0; }
    function realFolder(uid) {
        var it = state.items.filter(function (i) { return parseInt(i.uid, 10) === parseInt(uid, 10); })[0];
        return it && it.source ? it.source : state.folder;
    }

    function loadFolders() {
        return api('folders').then(function (list) {
            state.folders = list;
            renderFolders();
        }).catch(function (e) { toast(e.message, true); });
    }

    function renderFolders() {
        var nav = $('.riict-mail-folders');
        nav.innerHTML = '';
        var title = el('div', 'riict-mail-folders-title');
        title.appendChild(document.createTextNode(T.folders));
        var add = btn('＋', newFolderDialog, 'riict-mail-folder-add');
        add.title = T.folderNew;
        add.setAttribute('aria-label', T.folderNew);
        title.appendChild(add);
        nav.appendChild(title);
        state.folders.forEach(function (f) {
            var b = el('button', 'riict-mail-folder' + (f.name === state.folder ? ' is-active' : '') + (f.special === 'virtual' ? ' is-virtual' : ''));
            b.type = 'button';
            b.style.paddingLeft = (10 + f.depth * 14) + 'px';
            b.appendChild(el('span', 'riict-mail-folder-icon', ICON[f.special] || '📁'));
            b.appendChild(el('span', 'riict-mail-folder-name', folderLabel(f)));
            if (f.unseen) b.appendChild(el('span', 'riict-mail-badge', String(f.unseen)));
            b.title = f.name;
            b.addEventListener('click', function () {
                state.folder = f.name; state.special = f.special; state.page = 1; state.uid = 0;
                state.scope = '';
                var all = app.querySelector('.riict-mail-all');
                if (all) all.checked = false;
                clearSelection(false);
                closeAllTabs();
                renderFolders(); loadList(); showEmpty();
                app.classList.remove('show-read');
            });
            // drop messages onto a folder
            b.addEventListener('dragover', function (e) { if (f.name !== state.folder) { e.preventDefault(); b.classList.add('is-drop'); } });
            b.addEventListener('dragleave', function () { b.classList.remove('is-drop'); });
            b.addEventListener('drop', function (e) {
                e.preventDefault(); b.classList.remove('is-drop');
                var raw = e.dataTransfer.getData('text/x-riict-groups');
                if (raw) {
                    try {
                        var groups = JSON.parse(raw);
                        if (groups && typeof groups === 'object') { moveGroups(groups, f.name); return; }
                    } catch (err) { /* fall back to a single message */ }
                }
                var uid = parseInt(e.dataTransfer.getData('text/x-riict-uid'), 10);
                if (uid) moveTo([uid], f.name, realFolder(uid));
            });
            nav.appendChild(b);
        });
    }

    function folderBySpecial(sp) {
        for (var i = 0; i < state.folders.length; i++) if (state.folders[i].special === sp) return state.folders[i];
        return null;
    }

    /* ------------------------------------------------------------------
     * Message list
     * ------------------------------------------------------------------ */
    function loadList(keepSelection) {
        var list = $('.riict-mail-list');
        if (!keepSelection) list.innerHTML = '<div class="riict-mail-loading">' + esc(T.loading) + '</div>';
        return api('list', { folder: state.folder, page: state.page, q: state.q, unread: state.unread ? 1 : '', scope: state.scope }).then(function (res) {
            state.items = res.items; state.total = res.total;
            res.items.forEach(function (m) { remember(m.from); remember(m.to); });
            // Drop selected messages that are no longer in the list.
            var present = {};
            res.items.forEach(function (m) { present[mkey(m)] = true; });
            Object.keys(state.selected).forEach(function (k) { if (!present[k]) delete state.selected[k]; });
            // Keep the open tabs in sync with subjects from the refreshed list.
            state.tabs.forEach(function (t) {
                var it = res.items.filter(function (m) { return tabKeyFor(m.uid, realSource(m)) === t.key; })[0];
                if (it && it.subject) t.subject = it.subject;
            });
            fillContacts();
            renderList();
            renderTabs();
        }).catch(function (e) { list.innerHTML = ''; toast(e.message, true); });
    }

    function listTools() {
        var bar = el('div', 'riict-mail-tools');
        var unread = el('button', 'riict-mail-tool' + (state.unread ? ' is-on' : ''), T.unreadOnly);
        unread.type = 'button';
        unread.addEventListener('click', function () { state.unread = !state.unread; state.page = 1; loadList(); });
        bar.appendChild(unread);
        var cur = state.folders.filter(function (f) { return f.name === state.folder; })[0];
        if (cur && (cur.special === 'trash' || cur.special === 'junk')) {
            bar.appendChild(btn(cur.special === 'trash' ? T.emptyTrash : T.emptyJunk, emptyFolder, 'riict-mail-tool is-danger'));
        }
        if (state.scope === 'all') bar.appendChild(el('span', 'riict-mail-tools-note', T.searchAll));
        return bar;
    }

    function emptyFolder() {
        if (!window.confirm(T.confirmEmpty)) return;
        api('folder-empty', null, 'POST', { folder: state.folder }).then(function (res) {
            clearSelection(false);
            showEmpty();
            toast(res.count === 1 ? T.emptied1 : fmt(T.emptied, res.count || 0));
            loadList(true);
            loadFolders();
        }).catch(function (e) { toast(e.message, true); });
    }

    function renderList() {
        var list = $('.riict-mail-list');
        list.innerHTML = '';
        list.appendChild(listTools());
        if (!state.items.length) {
            clearSelection(false);
            list.appendChild(el('div', 'riict-mail-loading', T.empty));
            return;
        }
        var bar = selectionBar();
        if (bar) list.appendChild(bar);
        var showTo = state.special === 'sent' || state.special === 'drafts';
        var isDrafts = state.special === 'drafts';
        var activeKey = state.tab || (state.uid ? tabKeyFor(state.uid, realFolder(state.uid)) : '');
        state.items.forEach(function (m) {
            var key = mkey(m);
            var row = el('div', 'riict-mail-row' + (m.seen ? '' : ' is-unread') + (key === activeKey ? ' is-active' : '') + (state.selected[key] ? ' is-selected' : ''));
            row.tabIndex = 0;
            row.draggable = true;
            row.dataset.uid = m.uid;
            row.dataset.key = key;
            row.dataset.source = realSource(m);

            var check = el('input', 'riict-mail-check');
            check.type = 'checkbox';
            check.checked = !!state.selected[key];
            check.setAttribute('aria-label', T.select);
            check.addEventListener('click', function (e) {
                e.stopPropagation();
                toggleSelection(m, e.shiftKey, check.checked);
            });

            var body = el('div', 'riict-mail-row-body');
            var who = el('div', 'riict-mail-row-who', showTo ? addrShort(m.to) : addrShort(m.from));
            var meta = el('div', 'riict-mail-row-meta');
            if (state.scope === 'all') meta.appendChild(el('span', 'riict-mail-row-folder', folderLabelByName(realSource(m))));
            if (isDrafts) meta.appendChild(el('span', 'riict-mail-draft', '✏️'));
            if (m.flagged) meta.appendChild(el('span', 'riict-mail-flag', '⚑'));
            if (m.answered) meta.appendChild(el('span', 'riict-mail-ans', '↩'));
            if (m.attach) meta.appendChild(el('span', 'riict-mail-clip', '📎'));
            var openTab = el('button', 'riict-mail-row-tab', '⤢');
            openTab.type = 'button';
            openTab.title = T.openTab;
            openTab.setAttribute('aria-label', T.openTab);
            openTab.addEventListener('click', function (e) {
                e.stopPropagation();
                openMessage(m.uid, false, true, realSource(m));
            });
            if (!isDrafts) meta.appendChild(openTab);
            meta.appendChild(el('span', 'riict-mail-date', dateShort(m.date)));
            var top = el('div', 'riict-mail-row-top');
            top.appendChild(who); top.appendChild(meta);
            body.appendChild(top);
            body.appendChild(el('div', 'riict-mail-row-subject', m.subject || T.noSubject));
            row.appendChild(check);
            row.appendChild(body);

            row.addEventListener('click', function (e) {
                if (isDrafts) { e.preventDefault(); openDraft(m); return; }
                if (e.ctrlKey || e.metaKey) { e.preventDefault(); openMessage(m.uid, false, true, realSource(m)); return; }
                openMessage(m.uid, false, false, realSource(m));
            });
            row.addEventListener('keydown', function (e) { if (e.key === 'Enter') { if (isDrafts) openDraft(m); else openMessage(m.uid, false, false, realSource(m)); } });
            row.addEventListener('mousedown', function (e) { if (e.button === 1) e.preventDefault(); });
            row.addEventListener('auxclick', function (e) {
                if (e.button !== 1 || isDrafts) return;
                e.preventDefault();
                openMessage(m.uid, false, true, realSource(m));
            });
            row.addEventListener('dragstart', function (e) {
                var groups = state.selected[key] ? selectedGroups() : null;
                if (groups && Object.keys(groups).length) {
                    e.dataTransfer.setData('text/x-riict-groups', JSON.stringify(groups));
                } else {
                    e.dataTransfer.setData('text/x-riict-uid', String(m.uid));
                }
                e.dataTransfer.effectAllowed = 'move';
            });
            list.appendChild(row);
        });
        // paging
        var per = 50, from = (state.page - 1) * per + 1, to = Math.min(state.total, state.page * per);
        var pager = el('div', 'riict-mail-pager');
        var prev = el('button', 'riict-mail-link', T.prev); prev.type = 'button'; prev.disabled = state.page <= 1;
        var next = el('button', 'riict-mail-link', T.next); next.type = 'button'; next.disabled = to >= state.total;
        prev.addEventListener('click', function () { state.page--; loadList(); });
        next.addEventListener('click', function () { state.page++; loadList(); });
        pager.appendChild(prev);
        pager.appendChild(el('span', null, fmt(T.page, from, to, state.total)));
        pager.appendChild(next);
        list.appendChild(pager);
    }

    /* ------------------------------------------------------------------
     * Selecting several messages
     * ------------------------------------------------------------------ */
    function realSource(m) { return m.source || state.folder; }
    function mkey(m) { return tabKeyFor(m.uid, realSource(m)); }

    function folderLabelByName(name) {
        var f = state.folders.filter(function (x) { return x.name === name; })[0];
        return f ? folderLabel(f) : name;
    }

    function knownMessageId(uid, src) {
        var key = tabKeyFor(uid, src);
        var item = state.items.filter(function (m) { return mkey(m) === key; })[0];
        if (item && item.message_id) return item.message_id;
        var tab = findTab(key);
        if (tab && tab.msg && tab.msg.message_id) return tab.msg.message_id;
        var pane = state.paneMsg;
        if (pane && tabKeyFor(pane.uid, pane.source || state.folder) === key && pane.message_id) return pane.message_id;
        var current = state.msg;
        if (current && tabKeyFor(current.uid, current.source || state.folder) === key && current.message_id) return current.message_id;
        return '';
    }

    function groupMessageIds(groups) {
        var ids = {};
        Object.keys(groups).forEach(function (src) {
            groups[src].forEach(function (uid) {
                var id = knownMessageId(uid, src);
                if (!id) return;
                if (!ids[src]) ids[src] = [];
                ids[src].push(id);
            });
        });
        return ids;
    }

    function hasAllMessageIds(groups, ids) {
        return Object.keys(groups).every(function (src) {
            return (ids[src] || []).length === groups[src].length;
        });
    }

    function toggleSelection(m, range, on) {
        var idx = state.items.indexOf(m);
        var key = mkey(m);
        if (range && state.lastChecked >= 0 && idx >= 0) {
            var a = Math.min(idx, state.lastChecked), b = Math.max(idx, state.lastChecked);
            for (var i = a; i <= b; i++) {
                var k = mkey(state.items[i]);
                if (on) state.selected[k] = true; else delete state.selected[k];
            }
        } else if (on) {
            state.selected[key] = true;
        } else {
            delete state.selected[key];
        }
        state.lastChecked = idx;
        renderSelection();
    }

    function selectAll() {
        state.items.forEach(function (m) { state.selected[mkey(m)] = true; });
        state.lastChecked = -1;
        renderSelection();
    }

    function clearSelection(rerender) {
        state.selected = {};
        state.lastChecked = -1;
        if (rerender) renderSelection();
    }

    function selectedItems() {
        return state.items.filter(function (m) { return !!state.selected[mkey(m)]; });
    }

    function selectedGroups() {
        var groups = {};
        selectedItems().forEach(function (m) {
            var src = realSource(m);
            if (!groups[src]) groups[src] = [];
            groups[src].push(parseInt(m.uid, 10));
        });
        return groups;
    }

    function folderOptions(select) {
        state.folders.forEach(function (f) {
            if (f.name === state.folder) return;
            var o = el('option', null, '\u00a0'.repeat(f.depth * 2) + folderLabel(f)); o.value = f.name; select.appendChild(o);
        });
        return select;
    }

    function selectionBar() {
        var items = selectedItems();
        if (!items.length) return null;
        var bar = el('div', 'riict-mail-selbar');
        var allLabel = el('label', 'riict-mail-selall');
        var all = el('input');
        all.type = 'checkbox';
        all.checked = items.length === state.items.length;
        all.indeterminate = items.length > 0 && items.length < state.items.length;
        all.addEventListener('change', function () { if (all.checked) selectAll(); else clearSelection(true); });
        allLabel.appendChild(all);
        allLabel.appendChild(document.createTextNode(' ' + T.selectAll));
        bar.appendChild(allLabel);
        bar.appendChild(el('span', 'riict-mail-selcount', fmt(T.selectedCount, items.length)));
        function act(label, title, fn) {
            var b = btn(label, fn, 'riict-mail-selact');
            b.title = title;
            b.setAttribute('aria-label', title);
            return b;
        }
        bar.appendChild(act('✓', T.read, function () { setSelectionSeen(true); }));
        bar.appendChild(act('●', T.unread, function () { setSelectionSeen(false); }));
        bar.appendChild(act('⚑', T.flag, function () { setSelectionFlag(true); }));
        bar.appendChild(act('⚐', T.unflag, function () { setSelectionFlag(false); }));
        var arch = folderBySpecial('archive');
        if (arch && arch.name !== state.folder) {
            bar.appendChild(act('🗄', T.archive, function () { moveSelection(arch.name); }));
        }
        var junk = folderBySpecial('junk');
        if (junk && junk.name !== state.folder) {
            bar.appendChild(act('⚠', T.junk, function () { moveSelection(junk.name); }));
        }
        var mv = el('select', 'riict-mail-move');
        var o0 = el('option', null, T.moveSelected); o0.value = ''; mv.appendChild(o0);
        folderOptions(mv);
        mv.addEventListener('change', function () { if (mv.value) moveSelection(mv.value); });
        bar.appendChild(mv);
        bar.appendChild(btn(T.deleteSelected, deleteSelection, 'is-danger'));
        var clear = btn('✕', function () { clearSelection(true); }, 'riict-mail-selclear');
        clear.title = T.clearSelection;
        clear.setAttribute('aria-label', T.clearSelection);
        bar.appendChild(clear);
        return bar;
    }

    function renderSelection() {
        var list = $('.riict-mail-list');
        if (!list) return;
        var old = list.querySelector('.riict-mail-selbar');
        if (old) old.remove();
        var bar = selectionBar();
        if (bar) list.insertBefore(bar, list.firstChild);
        list.querySelectorAll('.riict-mail-row').forEach(function (row) {
            var on = !!state.selected[row.dataset.key];
            row.classList.toggle('is-selected', on);
            var cb = row.querySelector('.riict-mail-check');
            if (cb) cb.checked = on;
        });
    }

    function renderListKeepingScroll() {
        var list = $('.riict-mail-list');
        var top = list ? list.scrollTop : 0;
        renderList();
        if (list) list.scrollTop = top;
    }

    function setSelectionSeen(seen) {
        var items = selectedItems();
        if (!items.length) return;
        var groups = selectedGroups();
        Promise.all(Object.keys(groups).map(function (src) {
            return api('flag', null, 'POST', { folder: state.folder, source: src, uids: groups[src], flag: 'seen', on: seen ? 1 : 0 });
        })).then(function () {
            items.forEach(function (m) { m.seen = !!seen; });
            renderListKeepingScroll();
            loadFolders();
        }).catch(function (e) { toast(e.message, true); });
    }

    function setSelectionFlag(flagged) {
        var items = selectedItems();
        if (!items.length) return;
        var groups = selectedGroups();
        Promise.all(Object.keys(groups).map(function (src) {
            return api('flag', null, 'POST', { folder: state.folder, source: src, uids: groups[src], flag: 'flagged', on: flagged ? 1 : 0 });
        })).then(function () {
            items.forEach(function (m) { m.flagged = !!flagged; });
            renderListKeepingScroll();
        }).catch(function (e) { toast(e.message, true); });
    }

    function fillContacts() {
        var dl = document.getElementById('riict-mail-contacts');
        if (!dl) return;
        dl.innerHTML = '';
        var seen = {};
        // employees of the intranet first, then remembered contacts
        (D.users || []).forEach(function (u) {
            if (!u || seen[u]) return;
            seen[u] = true;
            var o = el('option'); o.value = u; dl.appendChild(o);
        });
        Object.keys(state.contacts).slice(0, 300).forEach(function (k) {
            var v = state.contacts[k];
            if (seen[v]) return;
            seen[v] = true;
            var o = el('option'); o.value = v; dl.appendChild(o);
        });
    }

    /* ------------------------------------------------------------------
     * Reading
     * ------------------------------------------------------------------ */
    var emptyText = '';
    function showEmpty() {
        var r = $('.riict-mail-read');
        r.innerHTML = '';
        r.appendChild(el('div', 'riict-mail-empty', emptyText));
        state.msg = null;
        state.paneMsg = null;
        saveTabs();
    }

    /* ------------------------------------------------------------------
     * Message tabs
     * ------------------------------------------------------------------ */
    function tabKeyFor(uid, source) {
        return (source || state.folder) + ':' + parseInt(uid, 10);
    }

    function findTab(key) {
        for (var i = 0; i < state.tabs.length; i++) if (state.tabs[i].key === key) return state.tabs[i];
        return null;
    }

    function mainEl() { return $('.riict-mail-main'); }

    function currentKey() {
        return state.tab || (state.uid ? tabKeyFor(state.uid, realFolder(state.uid)) : '');
    }

    function syncActiveRow() {
        var key = currentKey();
        app.querySelectorAll('.riict-mail-row').forEach(function (r) { r.classList.toggle('is-active', r.dataset.key === key); });
    }

    function showTabMode() {
        var main = mainEl();
        if (main) main.classList.add('is-tabbed');
        var bar = $('.riict-mail-msg-tabs');
        if (bar) bar.hidden = !state.tabs.length;
        app.classList.add('show-read');
    }

    function showListMode() {
        state.tab = '';
        state.uid = state.paneMsg ? parseInt(state.paneMsg.uid, 10) : 0;
        var main = mainEl();
        if (main) main.classList.remove('is-tabbed');
        app.classList.remove('show-read');
        renderTabs();
        syncActiveRow();
        saveTabs();
        if (state.paneMsg) renderMessage(state.paneMsg, null);
        else showEmpty();
    }

    function renderTabs() {
        var bar = $('.riict-mail-msg-tabs');
        if (!bar) return;
        bar.innerHTML = '';
        if (!state.tabs.length) { bar.hidden = true; return; }
        bar.hidden = false;
        var home = el('button', 'riict-mail-msg-tab is-home' + (!state.tab ? ' is-active' : ''));
        home.type = 'button';
        home.appendChild(el('span', null, T.mailTab));
        home.title = T.folders;
        home.addEventListener('click', showListMode);
        bar.appendChild(home);
        state.tabs.forEach(function (t) {
            var box = el('div', 'riict-mail-msg-tab' + (state.tab === t.key ? ' is-active' : ''));
            var open = el('button', 'riict-mail-msg-tab-label', t.subject || T.noSubject);
            open.type = 'button';
            open.title = t.subject || T.noSubject;
            open.addEventListener('click', function () { activateTab(t.key); });
            box.appendChild(open);
            var x = el('button', 'riict-mail-msg-tab-x', '×');
            x.type = 'button';
            x.title = T.closeTab;
            x.setAttribute('aria-label', T.closeTab);
            x.addEventListener('click', function (e) { e.stopPropagation(); closeTab(t.key); });
            box.appendChild(x);
            bar.appendChild(box);
        });
    }

    function activateTab(key) {
        var t = findTab(key);
        if (!t) return;
        state.tab = key;
        state.uid = t.uid;
        showTabMode();
        syncActiveRow();
        renderTabs();
        saveTabs();
        loadTab(t);
    }

    function closeTab(key) {
        var idx = -1;
        state.tabs.forEach(function (t, i) { if (t.key === key) idx = i; });
        if (idx === -1) return;
        var wasActive = state.tab === key;
        state.tabs.splice(idx, 1);
        if (!wasActive) { renderTabs(); saveTabs(); return; }
        var next = state.tabs[idx] || state.tabs[idx - 1];
        if (next) { activateTab(next.key); }
        else { showListMode(); }
    }

    function removeTabsByKeys(keys) {
        if (!keys.length) return;
        var map = {};
        keys.forEach(function (k) { map[k] = true; });
        var activeRemoved = !!map[state.tab];
        state.tabs = state.tabs.filter(function (t) { return !map[t.key]; });
        if (!activeRemoved) { renderTabs(); saveTabs(); return; }
        if (state.tabs.length) { activateTab(state.tabs[state.tabs.length - 1].key); }
        else { showListMode(); }
    }

    function closeAllTabs() {
        state.tabs = [];
        state.tab = '';
        renderTabs();
        saveTabs();
        var main = mainEl();
        if (main) main.classList.remove('is-tabbed');
    }

    function loadTab(tab) {
        var r = $('.riict-mail-read');
        if (tab.msg && (!tab.remote || tab.remoteLoaded)) {
            state.msg = tab.msg;
            renderMessage(tab.msg, tab);
            markSeen(tab.uid, tab.source);
            return;
        }
        r.innerHTML = '<div class="riict-mail-loading">' + esc(T.loading) + '</div>';
        api('message', { folder: state.folder, source: tab.source, uid: tab.uid, remote: tab.remote ? 1 : '' }).then(function (m) {
            tab.msg = m;
            tab.remoteLoaded = !!tab.remote;
            tab.subject = m.subject || T.noSubject;
            remember(m.from); remember(m.to); remember(m.cc);
            if (state.tab === tab.key) {
                state.msg = m;
                renderMessage(m, tab);
                markSeen(tab.uid, tab.source);
            }
            renderTabs();
            saveTabs();
        }).catch(function (e) {
            if (state.tab === tab.key) { r.innerHTML = ''; toast(e.message, true); }
        });
    }

    function markSeen(uid, source) {
        var key = tabKeyFor(uid, source || state.folder);
        var item = state.items.filter(function (i) { return mkey(i) === key; })[0];
        if (!item || item.seen) return;
        item.seen = true;
        var rows = app.querySelectorAll('.riict-mail-row');
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].dataset.key === key) { rows[i].classList.remove('is-unread'); break; }
        }
        var f = state.folders.filter(function (x) { return x.name === state.folder; })[0];
        if (f && f.unseen > 0) { f.unseen--; renderFolders(); }
    }

    function openMessage(uid, remote, asTab, source) {
        uid = parseInt(uid, 10);
        var src = source || realFolder(uid);
        state.uid = uid;
        if (asTab) {
            var key = tabKeyFor(uid, src);
            var tab = findTab(key);
            if (!tab) {
                var item = state.items.filter(function (i) { return mkey(i) === key; })[0] || {};
                tab = {
                    key: key,
                    uid: uid,
                    source: src,
                    folder: state.folder,
                    subject: item.subject || T.noSubject,
                    msg: null,
                    remote: false,
                    remoteLoaded: false
                };
                state.tabs.push(tab);
            }
            if (remote) { tab.remote = true; tab.remoteLoaded = false; }
            state.tab = key;
            showTabMode();
            syncActiveRow();
            renderTabs();
            saveTabs();
            loadTab(tab);
            return;
        }
        state.tab = '';
        var main = mainEl();
        if (main) main.classList.remove('is-tabbed');
        renderTabs();
        syncActiveRow();
        saveTabs();
        state.remote = !!remote;
        var r = $('.riict-mail-read');
        r.innerHTML = '<div class="riict-mail-loading">' + esc(T.loading) + '</div>';
        app.classList.add('show-read');
        api('message', { folder: state.folder, source: src, uid: uid, remote: remote ? 1 : '' }).then(function (m) {
            state.msg = m;
            state.paneMsg = m;
            remember(m.from); remember(m.to); remember(m.cc);
            renderMessage(m, null);
            markSeen(uid, src);
            saveTabs();
        }).catch(function (e) { r.innerHTML = ''; toast(e.message, true); });
    }

    function activeTarget() {
        if (state.tab) {
            var tab = findTab(state.tab);
            if (tab) return { uid: tab.uid, source: tab.source };
        }
        if (state.paneMsg) {
            return { uid: state.paneMsg.uid, source: state.paneMsg.source || state.paneMsg.folder || state.folder };
        }
        var key = currentKey();
        var item = state.items.filter(function (m) { return mkey(m) === key; })[0];
        return item ? { uid: item.uid, source: realSource(item) } : null;
    }

    function currentMessage() {
        if (state.tab) {
            var tab = findTab(state.tab);
            return tab && tab.msg ? tab.msg : null;
        }
        return state.paneMsg || state.msg || null;
    }

    function printMessage(m) {
        if (!m) return;
        var w = window.open('', '_blank');
        if (!w) { toast(T.error, true); return; }
        var meta = '';
        [[T.from, (m.from || []).map(addr).join(', ')], [T.to, (m.to || []).map(addr).join(', ')], [T.cc, (m.cc || []).map(addr).join(', ')], [T.date, dateLong(m.date)]].forEach(function (p) {
            if (!p[1]) return;
            meta += '<tr><th style="text-align:left;padding:2px 12px 2px 0;font-weight:600;white-space:nowrap;vertical-align:top">' + esc(p[0]) + '</th><td style="padding:2px 0">' + esc(p[1]) + '</td></tr>';
        });
        var doc = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + esc(m.subject || T.noSubject) + '</title>' +
            '<style>body{font:14px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1c1d21;margin:24px auto;max-width:800px;padding:0 16px}' +
            'h1{font-size:20px;margin:0 0 12px}table.meta{border-collapse:collapse;margin:0 0 16px}' +
            'img{max-width:100%;height:auto}table{max-width:100%}blockquote{margin:0 0 0 .8em;padding-left:.8em;border-left:3px solid #cbd5e1;color:#475569}' +
            'pre{white-space:pre-wrap}</style></head><body>' +
            '<h1>' + esc(m.subject || T.noSubject) + '</h1>' + (meta ? '<table class="meta">' + meta + '</table>' : '') + String(m.html || '') +
            '</body></html>';
        w.document.open();
        w.document.write(doc);
        w.document.close();
        setTimeout(function () { try { w.focus(); w.print(); } catch (e) { /* the window stays open for manual printing */ } }, 200);
    }

    function revealRow(key) {
        var rows = app.querySelectorAll('.riict-mail-row');
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].dataset.key === key) {
                if (rows[i].scrollIntoView) rows[i].scrollIntoView({ block: 'nearest' });
                return;
            }
        }
    }

    function navigateMessage(delta) {
        if (!state.items.length) return;
        var key = currentKey(), idx = -1;
        state.items.forEach(function (m, i) { if (mkey(m) === key) idx = i; });
        var next = idx === -1 ? (delta > 0 ? state.items[0] : state.items[state.items.length - 1]) : state.items[idx + delta];
        if (!next) return;
        openMessage(next.uid, false, false, realSource(next));
        revealRow(mkey(next));
    }

    function archiveTarget() {
        var archive = folderBySpecial('archive');
        if (!archive) return null;
        if (archive.name === state.folder) return folderBySpecial('inbox');
        return archive;
    }

    function archiveCurrent() {
        var target = archiveTarget();
        if (!target) { toast(T.noArchive, true); return; }
        if (selectedItems().length) { moveSelection(target.name); return; }
        var cur = activeTarget();
        if (cur) moveTo([cur.uid], target.name, cur.source);
    }

    function isTypingTarget(t) {
        if (!t) return false;
        if (t.isContentEditable || (t.closest && t.closest('[contenteditable="true"]'))) return true;
        if (t.nodeName === 'TEXTAREA' || t.nodeName === 'SELECT') return true;
        if (t.nodeName === 'INPUT') {
            var type = (t.type || 'text').toLowerCase();
            return ['text', 'search', 'email', 'url', 'tel', 'password', 'number', 'date', 'datetime-local', 'month', 'week', 'time'].indexOf(type) !== -1;
        }
        return false;
    }

    function composeOpen() {
        var c = $('.riict-mail-compose');
        return !!(c && !c.hidden);
    }

    function dialogOpen() {
        return !!document.querySelector('.riict-mail-dialog');
    }

    function btn(label, fn, cls) {
        var b = el('button', 'riict-mail-btn' + (cls ? ' ' + cls : ''), label);
        b.type = 'button';
        b.addEventListener('click', fn);
        return b;
    }

    function renderMessage(m, tab) {
        var r = $('.riict-mail-read');
        r.innerHTML = '';
        var tools = el('div', 'riict-mail-tools');
        tools.appendChild(btn('←', function () {
            if (tab) closeTab(tab.key);
            else app.classList.remove('show-read');
        }, 'riict-mail-back'));
        tools.appendChild(btn(T.reply, function () { startReply(m, false); }));
        tools.appendChild(btn(T.replyAll, function () { startReply(m, true); }));
        tools.appendChild(btn(T.forward, function () { startForward(m); }));
        var msgKey = tabKeyFor(m.uid, m.source || (tab ? tab.source : realFolder(m.uid)));
        var item = state.items.filter(function (i) { return mkey(i) === msgKey; })[0] || {};
        tools.appendChild(btn(item.flagged ? T.unflag : T.flag, function () {
            setFlag(m.uid, 'flagged', !item.flagged, m.source).then(function () { item.flagged = !item.flagged; renderList(); renderMessage(m, tab); });
        }));
        tools.appendChild(btn(T.unread, function () {
            setFlag(m.uid, 'seen', false, m.source).then(function () { item.seen = false; renderList(); loadFolders(); });
        }));
        tools.appendChild(btn(T.print, function () { printMessage(m); }));
        tools.appendChild(btn(T.saveMail, function () { saveMailDialog(m); }));
        var mv = el('select', 'riict-mail-move');
        var o0 = el('option', null, T.moveTo); o0.value = ''; mv.appendChild(o0);
        folderOptions(mv);
        mv.addEventListener('change', function () { if (mv.value) moveTo([m.uid], mv.value, realSource(m)); });
        tools.appendChild(mv);
        tools.appendChild(btn(T.savePost, function () { savePostDialog(m); }));
        if (!tab) tools.appendChild(btn(T.openTab, function () { openMessage(m.uid, false, true, m.source); }));
        tools.appendChild(btn(T['delete'], function () { deleteMsg(m.uid, m.source); }, 'is-danger'));
        r.appendChild(tools);

        var head = el('div', 'riict-mail-head');
        head.appendChild(el('h2', 'riict-mail-subject', m.subject || T.noSubject));
        var dl = el('dl', 'riict-mail-meta');
        [[T.from, (m.from || []).map(addr).join(', ')], [T.to, (m.to || []).map(addr).join(', ')], [T.cc, (m.cc || []).map(addr).join(', ')], [T.date, dateLong(m.date)]].forEach(function (p) {
            if (!p[1]) return;
            dl.appendChild(el('dt', null, p[0]));
            dl.appendChild(el('dd', null, p[1]));
        });
        head.appendChild(dl);
        r.appendChild(head);

        var remote = tab ? tab.remote : state.remote;
        if (m.has_remote && !remote) {
            var note = el('div', 'riict-mail-remote');
            note.appendChild(el('span', null, T.showImages + ' '));
            note.appendChild(btn(T.loadImages, function () { openMessage(m.uid, true, !!tab, m.source); }, 'riict-mail-link'));
            r.appendChild(note);
        }

        if (m.attachments && m.attachments.length) {
            var al = el('div', 'riict-mail-atts');
            m.attachments.forEach(function (a) {
                var box = el('div', 'riict-mail-att');
                var link = el('a', 'riict-mail-att-name', '📎 ' + a.name);
                link.href = attUrl(m.folder, m.uid, a.part, /^(image\/|application\/pdf|text\/plain)/.test(a.type));
                link.target = '_blank';
                link.rel = 'noopener';
                box.appendChild(link);
                box.appendChild(el('span', 'riict-mail-att-size', size(a.size)));
                var dlb = el('a', 'riict-mail-link', T.download); dlb.href = attUrl(m.folder, m.uid, a.part, false);
                box.appendChild(dlb);
                box.appendChild(btn(T.saveAtt, function () { saveAttachment(m, a); }, 'riict-mail-link'));
                al.appendChild(box);
            });
            r.appendChild(al);
        }

        var frame = el('iframe', 'riict-mail-frame');
        frame.setAttribute('sandbox', 'allow-same-origin allow-popups allow-popups-to-escape-sandbox');
        frame.setAttribute('referrerpolicy', 'no-referrer');
        frame.title = m.subject || '';
        var img = remote ? 'data: https: http:' : 'data:';
        frame.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8">' +
            '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src ' + img + '; style-src \'unsafe-inline\'; font-src data:">' +
            '<base target="_blank"><style>html,body{margin:0;padding:0}body{padding:14px 16px;font:14px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1c1d21;word-wrap:break-word;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%}blockquote{margin:0 0 0 .8em;padding-left:.8em;border-left:3px solid #cbd5e1;color:#475569}pre{white-space:pre-wrap}</style>' +
            '</head><body>' + m.html + '</body></html>';
        frame.addEventListener('load', function () {
            try {
                var doc = frame.contentDocument;
                var h = Math.max(doc.body.scrollHeight, doc.documentElement.scrollHeight);
                frame.style.height = Math.min(Math.max(h + 20, 160), 20000) + 'px';
            } catch (e) { frame.style.height = '600px'; }
        });
        r.appendChild(frame);
    }

    function setFlag(uid, flag, on, source) {
        return api('flag', null, 'POST', { folder: state.folder, source: source || realFolder(uid), uids: [uid], flag: flag, on: on ? 1 : 0 }).catch(function (e) { toast(e.message, true); });
    }

    function moveTo(uids, target, source) {
        var from = source || (uids.length ? realFolder(uids[0]) : state.folder);
        var groups = {};
        groups[from] = uids;
        return moveGroups(groups, target);
    }

    function moveGroups(groups, target) {
        var keys = Object.keys(groups).filter(function (k) { return groups[k] && groups[k].length; });
        if (!keys.length) return Promise.resolve();
        var tabKeys = [], moved = {}, undoGroups = {}, total = 0;
        keys.forEach(function (src) {
            undoGroups[src] = groups[src].slice();
            total += groups[src].length;
            groups[src].forEach(function (uid) {
                var key = tabKeyFor(uid, src);
                tabKeys.push(key);
                moved[key] = true;
            });
        });
        var msgids = groupMessageIds(groups);
        var fromVirtual = isVirtual(state.folder) ? state.folder : '';
        var targetVirtual = isVirtual(target);
        var canUndo = targetVirtual || hasAllMessageIds(groups, msgids);
        return Promise.all(keys.map(function (src) {
            return api('move', null, 'POST', { folder: state.folder, source: src, uids: groups[src], target: target });
        })).then(function () {
            clearSelection(false);
            if (state.paneMsg && moved[tabKeyFor(state.paneMsg.uid, state.paneMsg.source || state.paneMsg.folder || state.folder)]) state.paneMsg = null;
            var hadTab = !!state.tab;
            removeTabsByKeys(tabKeys);
            if (!hadTab && state.uid && moved[tabKeyFor(state.uid, realFolder(state.uid))]) {
                state.uid = 0;
                if (!state.tabs.length) { showEmpty(); app.classList.remove('show-read'); }
            }
            loadList(true); loadFolders();
            saveTabs();
            var text = fmt(T.movedTo, total, folderLabelByName(target));
            if (canUndo) {
                toast(text, false, null, {
                    label: T.undo,
                    run: function () {
                        return undoMove({ groups: undoGroups, msgids: msgids, target: target, targetVirtual: targetVirtual, fromVirtual: fromVirtual });
                    }
                });
            } else {
                toast(text);
            }
        }).catch(function (e) { toast(e.message, true); });
    }

    function moveRequest(folder, source, target, uids, msgids) {
        var body = { folder: folder, source: source, target: target };
        if (msgids && msgids.length) body.msgids = msgids;
        else body.uids = uids;
        return api('move', null, 'POST', body);
    }

    function undoMove(op) {
        var chain = Promise.resolve();
        Object.keys(op.groups).forEach(function (src) {
            var uids = op.groups[src];
            var ids = op.msgids[src] || [];
            if (op.targetVirtual) {
                if (op.fromVirtual) {
                    chain = chain.then(function () { return moveRequest(src, src, op.fromVirtual, uids, ids); });
                } else {
                    chain = chain.then(function () {
                        return api('unassign', null, 'POST', { folder: src, source: src, uids: uids });
                    });
                }
            } else {
                chain = chain.then(function () { return moveRequest(op.target, op.target, src, uids, ids); });
                if (op.fromVirtual) {
                    chain = chain.then(function () { return moveRequest(src, src, op.fromVirtual, uids, ids); });
                }
            }
        });
        return chain.then(function () {
            loadList(true);
            loadFolders();
            toast(T.undoDone);
        }).catch(function (e) {
            toast(e.message, true);
            loadList(true);
            loadFolders();
        });
    }

    function moveSelection(target) {
        var groups = selectedGroups();
        if (!Object.keys(groups).length) return;
        moveGroups(groups, target);
    }

    function deleteSelection() {
        var items = selectedItems();
        if (!items.length) return;
        if (state.special === 'trash' && !window.confirm(T.confirmDelMulti)) return;
        var groups = selectedGroups();
        var msgids = groupMessageIds(groups);
        var fromVirtual = isVirtual(state.folder) ? state.folder : '';
        var keys = Object.keys(groups);
        var gone = {}, tabKeys = [];
        items.forEach(function (m) { gone[mkey(m)] = true; tabKeys.push(mkey(m)); });
        Promise.all(keys.map(function (src) {
            return api('delete', null, 'POST', { folder: state.folder, source: src, uids: groups[src] });
        })).then(function (results) {
            if (state.paneMsg && gone[tabKeyFor(state.paneMsg.uid, state.paneMsg.source || state.paneMsg.folder || state.folder)]) state.paneMsg = null;
            state.items = state.items.filter(function (m) { return !gone[mkey(m)]; });
            state.total = Math.max(0, state.total - items.length);
            clearSelection(false);
            removeTabsByKeys(tabKeys);
            if (!state.tab && !state.paneMsg) { state.uid = 0; showEmpty(); app.classList.remove('show-read'); }
            renderList();
            loadFolders();
            saveTabs();
            var undoGroups = {}, undoIds = {}, trash = '', undoCount = 0;
            keys.forEach(function (src, i) {
                var res = results[i] || {};
                if (!res.trash || !msgids[src] || msgids[src].length !== groups[src].length) return;
                if (!trash) trash = res.trash;
                undoGroups[src] = groups[src].slice();
                undoIds[src] = msgids[src].slice();
                undoCount += groups[src].length;
            });
            if (undoCount && trash) {
                toast(fmt(T.movedTo, undoCount, folderLabelByName(trash)), false, null, {
                    label: T.undo,
                    run: function () {
                        return undoDelete({ groups: undoGroups, msgids: undoIds, trash: trash, fromVirtual: fromVirtual });
                    }
                });
            } else {
                toast(T.deletedForever);
            }
        }).catch(function (e) { toast(e.message, true); });
    }

    function deleteMsg(uid, source) {
        if (state.special === 'trash' && !window.confirm(T.confirmDel)) return;
        var src = source || realFolder(uid);
        var key = tabKeyFor(uid, src);
        var mid = knownMessageId(uid, src);
        var fromVirtual = isVirtual(state.folder) ? state.folder : '';
        api('delete', null, 'POST', { folder: state.folder, source: src, uids: [uid] }).then(function (res) {
            var idx = -1;
            state.items.forEach(function (m, i) { if (mkey(m) === key) idx = i; });
            var next = state.items[idx + 1] || state.items[idx - 1];
            if (state.paneMsg && tabKeyFor(state.paneMsg.uid, state.paneMsg.source || state.paneMsg.folder || state.folder) === key) state.paneMsg = null;
            state.items = state.items.filter(function (m) { return mkey(m) !== key; });
            state.total = Math.max(0, state.total - 1);
            var wasTab = state.tab === key;
            removeTabsByKeys([key]);
            renderList();
            if (!wasTab && state.uid === uid && !state.tab) {
                state.uid = 0;
                if (next) openMessage(next.uid, false, false, realSource(next));
                else { showEmpty(); app.classList.remove('show-read'); }
            }
            loadFolders();
            saveTabs();
            if (res && res.trash) {
                var text = fmt(T.movedTo, 1, folderLabelByName(res.trash));
                if (mid) {
                    var undoGroups = {};
                    var undoIds = {};
                    undoGroups[src] = [uid];
                    undoIds[src] = [mid];
                    toast(text, false, null, {
                        label: T.undo,
                        run: function () {
                            return undoDelete({ groups: undoGroups, msgids: undoIds, trash: res.trash, fromVirtual: fromVirtual });
                        }
                    });
                } else {
                    toast(text);
                }
            } else {
                toast(T.deletedForever);
            }
        }).catch(function (e) { toast(e.message, true); });
    }

    function undoDelete(op) {
        var chain = Promise.resolve();
        Object.keys(op.groups).forEach(function (src) {
            var uids = op.groups[src];
            var ids = op.msgids[src] || [];
            chain = chain.then(function () { return moveRequest(op.trash, op.trash, src, uids, ids); });
            if (op.fromVirtual) {
                chain = chain.then(function () { return moveRequest(src, src, op.fromVirtual, uids, ids); });
            }
        });
        return chain.then(function () {
            loadList(true);
            loadFolders();
            toast(T.undoDone);
        }).catch(function (e) {
            toast(e.message, true);
            loadList(true);
            loadFolders();
        });
    }

    /* ------------------------------------------------------------------
     * Dialog (file store picker, save as post)
     * ------------------------------------------------------------------ */
    function dialog() {
        // every dialog gets its own layer, so a picker can open above the "save as post" dialog
        var d = el('div', 'riict-mail-dialog');
        d.setAttribute('role', 'dialog');
        d.setAttribute('aria-modal', 'true');
        var box = el('div', 'riict-mail-dialog-box');
        d.appendChild(box);
        app.appendChild(d);
        function close() { d.remove(); document.removeEventListener('keydown', onKey); }
        function onKey(e) { if (e.key === 'Escape') close(); }
        document.addEventListener('keydown', onKey);
        d.onclick = function (e) { if (e.target === d) close(); };
        return { box: box, close: close };
    }

    /**
     * File store browser. mode "files": pick files (callback gets paths);
     * mode "folder": pick a folder (callback gets the path).
     */
    function storePicker(mode, done) {
        var dlg = dialog();
        var title = el('h3', null, mode === 'files' ? T.storeTitle : T.storeFolder);
        var crumbs = el('div', 'riict-mail-crumbs');
        var list = el('div', 'riict-mail-store');
        var foot = el('div', 'riict-mail-dialog-foot');
        var picked = {};
        var current = '';
        var ok = btn(mode === 'files' ? T.add : T.storeHere, function () {
            if (mode === 'files') { var p = Object.keys(picked); if (p.length) { done(p); dlg.close(); } }
            else if (current) { done(current); dlg.close(); }
        }, 'is-primary');
        foot.appendChild(ok);
        foot.appendChild(btn(T.cancel, dlg.close));
        dlg.box.appendChild(title); dlg.box.appendChild(crumbs); dlg.box.appendChild(list); dlg.box.appendChild(foot);

        function go(path) {
            list.innerHTML = '<div class="riict-mail-loading">' + esc(T.loading) + '</div>';
            api('store', { path: path }).then(function (res) {
                current = res.path;
                crumbs.innerHTML = '';
                var root = btn('📂 ' + T.storeRoot, function () { go(''); }, 'riict-mail-link');
                crumbs.appendChild(root);
                if (res.path) crumbs.appendChild(el('span', null, ' / ' + res.path));
                if (res.parent !== null && res.path) {
                    crumbs.appendChild(btn(T.storeUp, function () { go(res.parent); }, 'riict-mail-link'));
                }
                ok.disabled = mode === 'folder' ? !res.path : false;
                list.innerHTML = '';
                res.items.forEach(function (it) {
                    if (mode === 'folder' && !it.dir) return;
                    var row = el('label', 'riict-mail-store-row');
                    if (it.dir) {
                        row.appendChild(el('span', null, '📁 '));
                        var a = btn(it.name, function () { go(it.path); }, 'riict-mail-link');
                        row.appendChild(a);
                    } else {
                        var cb = el('input'); cb.type = 'checkbox'; cb.checked = !!picked[it.path];
                        cb.addEventListener('change', function () { if (cb.checked) picked[it.path] = it; else delete picked[it.path]; });
                        row.appendChild(cb);
                        row.appendChild(el('span', null, ' 📄 ' + it.name + ' '));
                        row.appendChild(el('small', null, size(it.size)));
                    }
                    list.appendChild(row);
                });
                if (!list.children.length) list.appendChild(el('div', 'riict-mail-loading', '—'));
            }).catch(function (e) { list.innerHTML = ''; toast(e.message, true); });
        }
        go('');
    }

    function saveAttachment(m, a) {
        storePicker('folder', function (folder) {
            api('save-attachment', null, 'POST', { folder: m.folder, uid: m.uid, part: a.part, target: folder }).then(function (res) {
                toast('', false, esc(fmt(T.saved, res.path)) + ' <a href="' + esc(res.url) + '">' + esc(T.open) + '</a>');
            }).catch(function (e) { toast(e.message, true); });
        });
    }

    function saveMailDialog(m) {
        storePicker('folder', function (folder) {
            api('save-message', null, 'POST', { folder: m.folder, uid: m.uid, target: folder }).then(function (res) {
                toast(fmt(T.saved, folder + ' (' + res.count + ')'));
            }).catch(function (e) { toast(e.message, true); });
        });
    }

    function newFolderDialog() {
        var dlg = dialog();
        dlg.box.appendChild(el('h3', null, T.folderCreate));
        var form = el('form', 'riict-mail-postform');
        form.onsubmit = function (e) { e.preventDefault(); };
        var label = el('label', 'riict-mail-field');
        label.appendChild(el('span', null, T.folderParent));
        var parent = el('select');
        var opt0 = el('option', null, T.folderRoot); opt0.value = ''; parent.appendChild(opt0);
        state.folders.forEach(function (f) {
            if (f.special !== 'virtual') return;
            var o = el('option', null, f.label); o.value = f.name.slice(8); parent.appendChild(o);
        });
        label.appendChild(parent);
        form.appendChild(label);
        var label2 = el('label', 'riict-mail-field');
        label2.appendChild(el('span', null, T.folderName));
        var name = el('input'); name.maxLength = 60; label2.appendChild(name); form.appendChild(label2);
        var foot = el('div', 'riict-mail-dialog-foot');
        foot.appendChild(btn(T.save, function () {
            if (!name.value.trim()) { toast(T.folderRootName, true); return; }
            api('folder-create', null, 'POST', { parent: parent.value, name: name.value.trim() }).then(function () {
                dlg.close();
                loadFolders();
            }).catch(function (e) { toast(e.message, true); });
        }, 'is-primary'));
        foot.appendChild(btn(T.cancel, dlg.close));
        form.appendChild(foot);
        dlg.box.appendChild(form);
        name.focus();
    }

    function savePostDialog(m) {
        var dlg = dialog();
        var f = el('form', 'riict-mail-postform');
        f.onsubmit = function (e) { e.preventDefault(); };
        f.appendChild(el('h3', null, T.postTitle));
        function field(label, input) {
            var l = el('label', 'riict-mail-field');
            l.appendChild(el('span', null, label));
            l.appendChild(input);
            f.appendChild(l);
            return input;
        }
        var title = field(T.title, el('input')); title.value = m.subject || '';
        function sel(opts, value) {
            var s = el('select');
            opts.forEach(function (o) { var op = el('option', null, o[1]); op.value = o[0]; s.appendChild(op); });
            s.value = value || '';
            return s;
        }
        var art = field(T.type, sel([['', T.none]].concat(D.arten || []), ''));
        var abt = field(T.department, sel([['', T.none]].concat(D.abts || []), D.userAbt || ''));
        var vis = field(T.visibility, sel([['alle', T.visAll], ['abteilung', T.visAbt], ['privat', T.visPrivate]], 'alle'));
        var attFolder = '';
        if (m.attachments && m.attachments.length) {
            var row = el('div', 'riict-mail-field');
            var cb = el('input'); cb.type = 'checkbox';
            var lab = el('label'); lab.appendChild(cb); lab.appendChild(document.createTextNode(' ' + T.attToStore));
            var chosen = el('span', 'riict-mail-chosen', '');
            var choose = btn('📂 …', function () {
                storePicker('folder', function (p) { attFolder = p; chosen.textContent = ' ' + p; cb.checked = true; });
            }, 'riict-mail-link');
            row.appendChild(lab); row.appendChild(choose); row.appendChild(chosen);
            f.appendChild(row);
            f._cb = cb;
        }
        var foot = el('div', 'riict-mail-dialog-foot');
        foot.appendChild(btn(T.save, function () {
            var body = { folder: m.folder, uid: m.uid, title: title.value, art: art.value, abteilung: abt.value, zugriff: vis.value };
            if (f._cb && f._cb.checked && attFolder) body.att_folder = attFolder;
            api('save-post', null, 'POST', body).then(function (res) {
                dlg.close();
                toast('', false, esc(T.postSaved) + ' <a href="' + esc(res.url) + '">' + esc(T.open) + '</a>');
            }).catch(function (e) { toast(e.message, true); });
        }, 'is-primary'));
        foot.appendChild(btn(T.cancel, dlg.close));
        f.appendChild(foot);
        dlg.box.appendChild(f);
        title.focus();
    }

    /* ------------------------------------------------------------------
     * Absence note (vacation)
     * ------------------------------------------------------------------ */
    function vacationDialog() {
        var v = D.vacation && typeof D.vacation === 'object' ? D.vacation : {};
        var dlg = dialog();
        var f = el('form', 'riict-mail-postform');
        f.onsubmit = function (e) { e.preventDefault(); };
        f.appendChild(el('h3', null, T.vacTitle));
        var on = el('label', 'riict-mail-field riict-mail-check-label');
        var cb = el('input'); cb.type = 'checkbox'; cb.checked = !!v.active;
        on.appendChild(cb);
        on.appendChild(document.createTextNode(' ' + T.vacActive));
        f.appendChild(on);
        function field(labelText, input) {
            var l = el('label', 'riict-mail-field');
            l.appendChild(el('span', null, labelText));
            l.appendChild(input);
            f.appendChild(l);
            return input;
        }
        var from = el('input'); from.type = 'date'; from.value = v.from || '';
        field(T.vacFrom, from);
        var until = el('input'); until.type = 'date'; until.value = v.until || '';
        field(T.vacUntil, until);
        var subject = el('input'); subject.value = v.subject || '';
        field(T.vacSubject, subject);
        var text = el('textarea', 'riict-mail-vac-text'); text.rows = 6; text.value = v.text || '';
        field(T.vacText, text);
        f.appendChild(el('p', 'riict-mail-vac-hint', T.vacHint));
        var foot = el('div', 'riict-mail-dialog-foot');
        foot.appendChild(btn(T.save, function () {
            api('vacation', null, 'POST', {
                active: cb.checked ? 1 : 0,
                from: from.value,
                until: until.value,
                subject: subject.value.trim(),
                text: text.value
            }).then(function (res) {
                D.vacation = { active: res.active, from: res.from, until: res.until, subject: res.subject, text: res.text, running: res.running };
                var vacBtn = app.querySelector('.riict-mail-vacation-btn');
                if (vacBtn) vacBtn.classList.toggle('is-active', !!res.running);
                dlg.close();
                toast(T.vacSaved);
            }).catch(function (e) { toast(e.message, true); });
        }, 'is-primary'));
        foot.appendChild(btn(T.cancel, dlg.close));
        f.appendChild(foot);
        dlg.box.appendChild(f);
        subject.focus();
    }

    /* ------------------------------------------------------------------
     * Compose
     * ------------------------------------------------------------------ */
    function editorApi() {
        var root = app.querySelector('.riict-mail-editor .fpb-app');
        return root && root.fpbApi ? root.fpbApi : null;
    }
    function editorField() {
        return app.querySelector('.riict-mail-editor textarea');
    }
    function textWidget(html) {
        return '<div class="fpb-widget" data-type="text"><div class="fpb-widget-content"><div class="fpb-w-text">' + html + '</div></div></div>';
    }
    function setBody(html) {
        var ed = editorApi();
        if (ed) ed.setHtml(html);
        else if (editorField()) editorField().value = html;
    }
    /* ---------- signature (own text or a template) ---------- */
    var sigCache = {};
    var sigChoice = '';
    function sigDefault() {
        if (D.sigTpl) return String(D.sigTpl);
        return D.sigOwn ? '-1' : 'none';
    }
    function sigBlock(html) {
        return '<div class="riict-mail-sig">' + (html ? '<p><br></p>' + html : '') + '</div>';
    }
    function signature() {
        // the default signature of the mailbox is part of the page data
        return sigBlock(sigChoice === 'none' ? '' : (sigCache[sigChoice] !== undefined ? sigCache[sigChoice] : D.signature));
    }
    function sigHtml(value) {
        if (value === 'none') return Promise.resolve('');
        if (sigCache[value] !== undefined) return Promise.resolve(sigCache[value]);
        return api('signature', { tpl: value }).then(function (r) { sigCache[value] = r.html || ''; return sigCache[value]; });
    }
    function setSignature(value) {
        sigChoice = value;
        sigHtml(value).then(function (html) {
            var page = app.querySelector('.riict-mail-editor .fpb-page');
            if (!page) return;
            var box = page.querySelector('.riict-mail-sig');
            if (!box) {
                var txt = page.querySelector('.fpb-w-text');
                if (!txt) return;
                box = document.createElement('div');
                box.className = 'riict-mail-sig';
                txt.appendChild(box);
            }
            box.innerHTML = html ? '<p><br></p>' + html : '';
            var ed = editorApi();
            if (ed) ed.sync();
        }).catch(function (e) { toast(e.message, true); });
    }
    function resetSigSelect() {
        sigChoice = sigDefault();
        sigCache[sigDefault()] = D.signature || '';
        var s = $('.riict-mail-sigsel');
        if (s) s.value = sigChoice;
    }

    function openCompose(title) {
        var c = $('.riict-mail-compose');
        $('.riict-mail-compose-title').textContent = title || T.newMail;
        c.hidden = false;
        document.documentElement.classList.add('riict-mail-composing');
        renderAttachList();
        compose.dirty = false;
        compose.draftSnapshot = snapshotOf(draftFields());
        startDraftTimer();
        setTimeout(function () {
            var to = $('.riict-mail-compose input[name="to"]');
            if (to && !to.value) to.focus();
            else {
                var ed = app.querySelector('.riict-mail-editor .fpb-w-text');
                if (ed) ed.focus();
            }
        }, 50);
    }

    function resetCompose() {
        compose.files = []; compose.store = []; compose.fwd = []; compose.fwdUid = 0; compose.fwdFolder = '';
        compose.inReplyTo = ''; compose.references = ''; compose.replyUid = 0; compose.replyFolder = '';
        compose.draftId = ''; compose.draftSnapshot = '';
        ['to', 'cc', 'bcc', 'subject'].forEach(function (n) { var i = $('.riict-mail-compose [name="' + n + '"]'); if (i) i.value = ''; });
        $('.riict-mail-bcc').hidden = true;
        $('.riict-mail-template').value = '';
        resetSigSelect();
        $('.riict-mail-status').textContent = '';
    }

    function closeCompose(force) {
        // unsent content is kept as a draft (Gmail-like), nothing is lost silently
        if (!force && hasComposeContent()) saveDraft(true);
        $('.riict-mail-compose').hidden = true;
        document.documentElement.classList.remove('riict-mail-composing');
        stopDraftTimer();
    }

    function draftFields() {
        var form = $('.riict-mail-compose-form');
        if (!form) return null;
        var ed = editorApi();
        if (ed) ed.sync();
        return {
            to: form.querySelector('[name="to"]').value.trim(),
            cc: form.querySelector('[name="cc"]').value.trim(),
            bcc: form.querySelector('[name="bcc"]').value.trim(),
            subject: form.querySelector('[name="subject"]').value.trim(),
            html: editorField() ? editorField().value : ''
        };
    }
    function snapshotOf(f) {
        return f ? f.to + '\u0001' + f.cc + '\u0001' + f.bcc + '\u0001' + f.subject + '\u0001' + f.html : '';
    }
    function hasComposeContent() {
        var f = draftFields();
        if (!f) return false;
        return !!(f.to || f.cc || f.bcc || f.subject || f.html.replace(/<[^>]*>|&nbsp;|\s|​/g, ''));
    }
    function draftChanged() {
        var f = draftFields();
        if (!f) return false;
        var snap = snapshotOf(f);
        if (snap === compose.draftSnapshot) return false;
        compose.draftSnapshot = snap;
        return true;
    }

    function saveDraft(silent) {
        var f = draftFields();
        if (!f) return;
        api('draft-save', null, 'POST', {
            draft_id: compose.draftId || '',
            to: f.to, cc: f.cc, bcc: f.bcc, subject: f.subject, html: f.html
        }).then(function (res) {
            compose.draftId = res.id || compose.draftId;
            compose.draftSnapshot = snapshotOf(draftFields());
            var status = $('.riict-mail-status');
            if (!silent) {
                var now = new Date(), time = '';
                try { time = now.toLocaleTimeString(D.locale, { hour: '2-digit', minute: '2-digit' }); }
                catch (e) { time = now.toLocaleTimeString(); }
                toast(fmt(T.draftAt, time));
                if (status && (compose.files.length || compose.store.length || compose.fwd.length)) status.textContent = T.draftNoAtt;
            } else if (status && !compose.files.length && !compose.store.length && !compose.fwd.length) {
                status.textContent = '';
            }
            if (state.special === 'drafts') loadList(true);
        }).catch(function (e) { if (!silent) toast(e.message, true); });
    }

    function startDraftTimer() {
        stopDraftTimer();
        compose.draftTimer = setInterval(function () {
            if (!composeOpen()) { stopDraftTimer(); return; }
            if (hasComposeContent() && draftChanged()) saveDraft(true);
        }, 45000);
    }
    function stopDraftTimer() {
        if (compose.draftTimer) { clearInterval(compose.draftTimer); compose.draftTimer = null; }
    }

    function openDraft(m) {
        api('draft', { folder: state.folder, source: realSource(m), uid: m.uid }).then(function (d) {
            resetCompose();
            var form = $('.riict-mail-compose-form');
            form.querySelector('[name="to"]').value = (d.to || []).map(addr).join(', ');
            form.querySelector('[name="cc"]').value = (d.cc || []).map(addr).join(', ');
            if (d.bcc && d.bcc.length) {
                $('.riict-mail-bcc').hidden = false;
                form.querySelector('[name="bcc"]').value = d.bcc.map(addr).join(', ');
            }
            form.querySelector('[name="subject"]').value = d.subject || '';
            setBody(d.html || '<p><br></p>');
            compose.draftId = d.draft_id || '';
            openCompose(T.draftEdit);
        }).catch(function (e) { toast(e.message, true); });
    }

    function startNew() {
        resetCompose();
        setBody(textWidget('<p><br></p>' + signature()));
        openCompose(T.newMail);
    }

    function quoteHtml(m) {
        var html = String(m.html || '').replace(/<style[\s\S]*?<\/style>/gi, '');
        var who = (m.from && m.from[0]) ? addr(m.from[0]) : '';
        return '<p>' + esc(fmt(T.wrote, dateLong(m.date), who)) + '</p><blockquote style="margin:0 0 0 .8em;padding-left:.8em;border-left:3px solid #cbd5e1">' + html + '</blockquote>';
    }

    function startReply(m, all) {
        resetCompose();
        var me = (D.email || '').toLowerCase();
        var to = (m.reply_to && m.reply_to.length ? m.reply_to : m.from) || [];
        var cc = [];
        if (all) {
            (m.to || []).concat(m.cc || []).forEach(function (a) {
                if (a.email.toLowerCase() !== me && !to.some(function (t) { return t.email.toLowerCase() === a.email.toLowerCase(); })) cc.push(a);
            });
        }
        $('.riict-mail-compose [name="to"]').value = to.map(addr).join(', ');
        $('.riict-mail-compose [name="cc"]').value = cc.map(addr).join(', ');
        var subj = m.subject || '';
        $('.riict-mail-compose [name="subject"]').value = /^(re|aw|antw):/i.test(subj) ? subj : 'Re: ' + subj;
        compose.inReplyTo = m.message_id;
        compose.references = m.references;
        compose.replyUid = m.uid;
        compose.replyFolder = m.folder;
        setBody(textWidget('<p><br></p>' + signature() + '<p><br></p>' + quoteHtml(m)));
        openCompose(T.replyTitle);
    }

    function startForward(m) {
        resetCompose();
        var subj = m.subject || '';
        $('.riict-mail-compose [name="subject"]').value = /^(fwd?|wg):/i.test(subj) ? subj : 'Fwd: ' + subj;
        compose.fwd = (m.attachments || []).slice();
        compose.fwdUid = m.uid;
        compose.fwdFolder = m.folder;
        var head = '<p>' + esc(T.fwdHeader) + '<br>' + esc(T.from) + ': ' + esc((m.from || []).map(addr).join(', ')) + '<br>' +
            esc(T.date) + ': ' + esc(dateLong(m.date)) + '<br>' + esc(T.to) + ': ' + esc((m.to || []).map(addr).join(', ')) + '<br>' +
            'Subject: ' + esc(subj) + '</p>';
        setBody(textWidget('<p><br></p>' + signature() + '<p><br></p>' + head + String(m.html || '').replace(/<style[\s\S]*?<\/style>/gi, '')));
        openCompose(T.fwdTitle);
    }

    function renderAttachList() {
        var ul = $('.riict-mail-attach-list');
        ul.innerHTML = '';
        function item(label, sz, remove) {
            var li = el('li');
            li.appendChild(el('span', null, label));
            if (sz) li.appendChild(el('small', null, ' ' + size(sz)));
            var x = btn('✕', function () { remove(); renderAttachList(); }, 'riict-mail-link');
            x.title = T.remove;
            li.appendChild(x);
            ul.appendChild(li);
        }
        compose.files.forEach(function (f, i) { item('📎 ' + f.name, f.size, function () { compose.files.splice(i, 1); }); });
        compose.store.forEach(function (p, i) { item('📂 ' + p.split('/').pop() + ' (' + T.fromStore + ')', 0, function () { compose.store.splice(i, 1); }); });
        compose.fwd.forEach(function (a, i) { item('↪ ' + a.name, a.size, function () { compose.fwd.splice(i, 1); }); });
    }

    function loadTemplate(id) {
        if (!id) return;
        api('template', { id: id }).then(function (t) {
            var field = editorField();
            var current = field ? field.value.replace(/<[^>]*>|&nbsp;|\s|​/g, '') : '';
            var sigText = (sigChoice === 'none' ? '' : (sigCache[sigChoice] || '')).replace(/<[^>]*>|&nbsp;|\s/g, '');
            if (current && current !== sigText && !window.confirm(T.tplReplace)) return;
            setBody(t.html + textWidget(signature()));
            var subj = $('.riict-mail-compose [name="subject"]');
            if (subj && !subj.value) subj.value = t.title;
            compose.dirty = true;
        }).catch(function (e) { toast(e.message, true); });
    }

    function send() {
        var form = $('.riict-mail-compose-form');
        var to = form.querySelector('[name="to"]').value.trim();
        var cc = form.querySelector('[name="cc"]').value.trim();
        var bcc = form.querySelector('[name="bcc"]').value.trim();
        var subject = form.querySelector('[name="subject"]').value.trim();
        if (!to && !cc && !bcc) { toast(T.needTo, true); return; }
        if (!subject && !window.confirm(T.noSubjectAsk)) return;
        var ed = editorApi();
        if (ed) ed.sync();
        var fd = new FormData();
        fd.append('to', to); fd.append('cc', cc); fd.append('bcc', bcc); fd.append('subject', subject);
        fd.append('html', editorField() ? editorField().value : '');
        compose.files.forEach(function (f) { fd.append('files[]', f, f.name); });
        compose.store.forEach(function (p) { fd.append('store[]', p); });
        if (compose.fwdUid && compose.fwd.length) {
            fd.append('fwd_uid', compose.fwdUid); fd.append('fwd_folder', compose.fwdFolder);
            compose.fwd.forEach(function (a) { fd.append('fwd_parts[]', a.part); });
        }
        if (compose.inReplyTo) { fd.append('in_reply_to', compose.inReplyTo); fd.append('references', compose.references || ''); }
        if (compose.replyUid) { fd.append('reply_uid', compose.replyUid); fd.append('reply_folder', compose.replyFolder); }
        if (compose.draftId) fd.append('draft_id', compose.draftId);
        var status = $('.riict-mail-status');
        var sendBtn = app.querySelector('[data-act="send"]');
        status.textContent = T.sending;
        sendBtn.disabled = true;
        api('send', null, 'POST', fd).then(function (res) {
            sendBtn.disabled = false;
            status.textContent = '';
            closeCompose(true);
            compose.draftId = '';
            compose.draftSnapshot = '';
            toast(T.sent_ok + (res.note ? ' (' + res.note + ')' : ''));
            if (compose.replyUid) {
                var it = state.items.filter(function (i) { return i.uid === compose.replyUid; })[0];
                if (it) { it.answered = true; renderList(); }
            }
            if (state.special === 'sent' || state.special === 'drafts') loadList(true);
            loadFolders();
        }).catch(function (e) {
            sendBtn.disabled = false;
            status.textContent = '';
            toast(e.message, true);
        });
    }

    /* ------------------------------------------------------------------
     * Start
     * ------------------------------------------------------------------ */
    /* ------------------------------------------------------------------
     * Mailbox form (mail page and admin panel): server choice, signature
     * ------------------------------------------------------------------ */
    function initBoxForms() {
        document.querySelectorAll('.riict-mail-boxform').forEach(function (form) {
            var srv = form.querySelector('#riict_mail_server');
            var manual = form.querySelector('.riict-mail-manual');
            if (srv && manual) {
                var apply = function (fill) {
                    var v = srv.value;
                    manual.hidden = v === 'central' || v === 'auto';
                    var p = (D.presets || {})[v];
                    if (p && fill) {
                        ['imap_host', 'imap_port', 'imap_sec', 'smtp_host', 'smtp_port', 'smtp_sec'].forEach(function (k) {
                            var f = form.querySelector('[name="riict_mail_' + k + '"]');
                            if (f) f.value = p[k];
                        });
                    }
                };
                srv.addEventListener('change', function () { apply(true); });
                apply(false);
            }
            var sig = form.querySelector('#riict_mail_sig_tpl');
            var own = form.querySelector('.riict-mail-sig-own');
            if (sig && own) sig.addEventListener('change', function () { own.hidden = sig.value !== '0'; });
        });
    }

    function init() {
        initBoxForms();
        app = document.getElementById('riict-mail');
        if (!app || !D.rest) return;
        loadStoredContacts();
        var vacBtn = app.querySelector('.riict-mail-vacation-btn');
        if (vacBtn && D.vacation && D.vacation.running) vacBtn.classList.add('is-active');
        var boxSel = app.querySelector('.riict-mail-boxes');
        if (boxSel) boxSel.addEventListener('change', function () { window.location.href = boxSel.value; });
        // signature choice in the compose window
        var sigSel = $('.riict-mail-sigsel');
        if (sigSel) {
            var add = function (v, label) { var o = el('option', null, label); o.value = v; sigSel.appendChild(o); };
            add('none', T.sigNone);
            if (D.sigOwn) add('-1', T.sigOwn);
            (D.sigs || []).forEach(function (s) { add(String(s[0]), fmt(T.sigTpl, s[1])); });
            sigSel.addEventListener('change', function () { setSignature(sigSel.value); compose.dirty = true; });
            resetSigSelect();
        }
        var e0 = app.querySelector('.riict-mail-empty');
        emptyText = e0 ? e0.textContent : '';

        // templates
        var sel = $('.riict-mail-template');
        var groups = {};
        (D.templates || []).forEach(function (t) {
            var g = t.group || '';
            if (!groups[g]) {
                groups[g] = g ? el('optgroup') : sel;
                if (g) { groups[g].label = g; sel.appendChild(groups[g]); }
            }
            var o = el('option', null, t.title); o.value = t.id; groups[g].appendChild(o);
        });
        sel.addEventListener('change', function () { loadTemplate(sel.value); });

        app.addEventListener('click', function (e) {
            var a = e.target.closest('[data-act]');
            if (!a) return;
            var act = a.getAttribute('data-act');
            if (act === 'compose') startNew();
            else if (act === 'refresh') { loadFolders(); loadList(true); }
            else if (act === 'close-compose') closeCompose(false);
            else if (act === 'send') send();
            else if (act === 'save-draft') saveDraft(false);
            else if (act === 'vacation') vacationDialog();
            else if (act === 'show-bcc') $('.riict-mail-bcc').hidden = false;
            else if (act === 'attach-upload') $('.riict-mail-files').click();
            else if (act === 'attach-store') storePicker('files', function (paths) {
                paths.forEach(function (p) { if (compose.store.indexOf(p) === -1) compose.store.push(p); });
                compose.dirty = true;
                renderAttachList();
            });
        });
        $('.riict-mail-files').addEventListener('change', function (e) {
            Array.prototype.forEach.call(e.target.files, function (f) {
                if (D.maxUpload && f.size > D.maxUpload) { toast(T.tooBig + ' ' + f.name, true); return; }
                compose.files.push(f);
            });
            e.target.value = '';
            compose.dirty = true;
            renderAttachList();
        });
        // drop files onto the compose window
        var cw = $('.riict-mail-compose');
        cw.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1 && !e.target.closest('.fpb-app')) e.preventDefault(); });
        cw.addEventListener('drop', function (e) {
            if (!e.dataTransfer || !e.dataTransfer.files.length || e.target.closest('.fpb-app')) return;
            e.preventDefault();
            Array.prototype.forEach.call(e.dataTransfer.files, function (f) { compose.files.push(f); });
            renderAttachList();
        });
        cw.addEventListener('input', function () { compose.dirty = true; });

        var search = $('.riict-mail-search');
        var st = null;
        search.addEventListener('input', function () {
            clearTimeout(st);
            st = setTimeout(function () { state.q = search.value.trim(); state.page = 1; loadList(); }, 450);
        });

        var all = app.querySelector('.riict-mail-all');
        if (all) all.addEventListener('change', function () {
            state.scope = all.checked ? 'all' : '';
            state.page = 1;
            loadList();
        });

        // mailto: links open the compose window with recipient and subject
        document.addEventListener('click', function (e) {
            var a = e.target && e.target.closest ? e.target.closest('a') : null;
            if (!a) return;
            var href = a.getAttribute('href') || '';
            if (!/^mailto:/i.test(href)) return;
            e.preventDefault();
            var parts = href.slice(7).split('?');
            var to = decodeURIComponent(parts[0] || '').trim();
            var cc = '', subject = '', bodyText = '';
            (parts[1] || '').split('&').forEach(function (kv) {
                var p = kv.split('=');
                var k = decodeURIComponent(p[0] || '').toLowerCase();
                var v = decodeURIComponent((p[1] || '').replace(/\+/g, ' '));
                if (k === 'cc') cc = v;
                else if (k === 'subject') subject = v;
                else if (k === 'body') bodyText = v;
            });
            resetCompose();
            var form = $('.riict-mail-compose-form');
            form.querySelector('[name="to"]').value = to;
            if (cc) form.querySelector('[name="cc"]').value = cc;
            if (subject) form.querySelector('[name="subject"]').value = subject;
            setBody(textWidget('<p><br></p>' + signature() + (bodyText ? '<p>' + esc(bodyText).replace(/\n/g, '<br>') + '</p>' : '')));
            openCompose(T.newMail);
        });

        document.addEventListener('keydown', function (e) {
            if (composeOpen() || dialogOpen()) return;
            var typing = isTypingTarget(e.target);
            if ((e.ctrlKey || e.metaKey) && !e.altKey && String(e.key).toLowerCase() === 'z') {
                if (!typing && lastUndo) {
                    e.preventDefault();
                    var undo = lastUndo;
                    hideToast();
                    undo();
                }
                return;
            }
            if (typing || e.ctrlKey || e.metaKey || e.altKey) return;
            if (e.repeat && e.key !== 'j' && e.key !== 'k') return;

            if (e.key === 'Delete') {
                if (Object.keys(state.selected).length) { e.preventDefault(); deleteSelection(); return; }
                var open = state.tab ? findTab(state.tab) : null;
                if (open) { e.preventDefault(); deleteMsg(open.uid, open.source); return; }
                if (state.paneMsg) { e.preventDefault(); deleteMsg(state.paneMsg.uid, state.paneMsg.source); return; }
                if (state.uid) { e.preventDefault(); deleteMsg(state.uid, realFolder(state.uid)); }
                return;
            }
            if (e.key === '/') {
                e.preventDefault();
                var search = $('.riict-mail-search');
                if (search) { search.focus(); search.select(); }
                return;
            }
            if (e.key === 'u') {
                e.preventDefault();
                state.unread = !state.unread;
                state.page = 1;
                loadList();
                return;
            }
            if (e.key === 'p') {
                e.preventDefault();
                printMessage(currentMessage());
                return;
            }
            if (e.key === 'j' || e.key === 'k') {
                e.preventDefault();
                navigateMessage(e.key === 'j' ? 1 : -1);
                return;
            }
            if (e.key === 'e') {
                e.preventDefault();
                archiveCurrent();
                return;
            }
            var m = currentMessage();
            if (!m) return;
            if (e.key === 'r') { e.preventDefault(); startReply(m, false); }
            else if (e.key === 'a') { e.preventDefault(); startReply(m, true); }
            else if (e.key === 'f') { e.preventDefault(); startForward(m); }
        });

        // keep the list fresh
        setInterval(function () {
            if (document.visibilityState === 'visible' && $('.riict-mail-compose').hidden) { loadFolders(); if (state.page === 1 && !state.q) loadList(true); }
        }, 120000);

        // A link from the account card can open one specific new message.
        if (D.startFolder) state.folder = D.startFolder;
        else if (!D.startUid) {
            // Restore the last folder so tabs opened there come back after a reload.
            var stored = readTabState();
            if (stored && stored.folder) state.folder = stored.folder;
        }
        loadFolders().then(function () {
            var current = state.folders.filter(function (f) { return f.name === state.folder; })[0];
            if (!current) {
                state.folder = 'INBOX';
                state.special = 'inbox';
            } else {
                state.special = current.special || 'inbox';
            }
            renderFolders();
            return loadList();
        }).then(function () {
            var restored = restoreTabs(state.folder);
            if (restored) {
                if (D.startUid) {
                    state.tab = '';
                    renderTabs();
                } else if (restored.tab && findTab(restored.tab)) {
                    activateTab(restored.tab);
                    return;
                } else if (restored.pane && restored.pane.uid) {
                    renderTabs();
                    openMessage(restored.pane.uid, false, false, restored.pane.source || state.folder);
                    return;
                } else {
                    renderTabs();
                }
            }
            if (D.startUid) openMessage(D.startUid);
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
