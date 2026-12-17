/**
 * RIICT Intranet – chat tab of [riict_mail] (direct and group chats).
 *
 * Lives inside the mail app; there is no separate shortcode. Contacts and
 * messages come from the REST routes in includes/chat.php. Data:
 * window.RIICT_CHAT_DATA.
 */
(function () {
    'use strict';

    var D = window.RIICT_CHAT_DATA || {};
    var T = D.t || {};
    var app = null;
    var tab = 'mail';
    var users = [];
    var selected = '';
    var messages = [];
    var lastId = 0;
    var draft = '';
    var pendingUploads = [];
    var pendingFiles = [];
    var sending = false;
    var toastTimer = null;

    var state = {
        ready: false
    };

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }
    function $(sel, root) { return (root || app).querySelector(sel); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function fmt(str) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return String(str || '').replace(/%(\d)\$[sd]|%[sd]/g, function (m, n) {
            return n ? args[parseInt(n, 10) - 1] : args[i++];
        });
    }
    function decode(s) {
        var t = document.createElement('textarea');
        t.innerHTML = String(s);
        return t.value;
    }
    function clock(ts) {
        if (!ts) return '';
        try { return new Date(ts * 1000).toLocaleTimeString(D.locale, { hour: '2-digit', minute: '2-digit' }); }
        catch (e) { return ''; }
    }
    function size(n) {
        n = parseInt(n, 10) || 0;
        if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
        if (n >= 1024) return Math.round(n / 1024) + ' KB';
        return n + ' B';
    }
    function user(id) {
        for (var i = 0; i < users.length; i++) if (String(users[i].id) === String(id)) return users[i];
        return null;
    }
    function nameOf(id) {
        var u = user(id);
        if (u) return u.name;
        return String(id).charAt(0) === 'g' ? (T.group || 'Group') : '#' + id;
    }
    function initials(name) {
        return String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0); }).join('').toUpperCase();
    }
    function avatar(u, cls) {
        var box = el('div', cls || 'riict-chat-avatar');
        if (u && u.type === 'group') {
            box.appendChild(document.createTextNode('👥'));
        } else if (u && u.avatar) {
            var img = el('img');
            img.src = u.avatar;
            img.alt = '';
            box.appendChild(img);
        } else {
            box.appendChild(document.createTextNode(initials(u ? u.name : '')));
        }
        return box;
    }

    function toast(text, isError) {
        var t = $('.riict-mail-toast');
        if (!t) { t = el('div', 'riict-mail-toast'); app.appendChild(t); }
        t.className = 'riict-mail-toast' + (isError ? ' is-error' : '');
        t.textContent = text;
        t.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { t.hidden = true; }, isError ? 9000 : 4500);
    }

    function btn(label, fn, cls) {
        var b = el('button', 'riict-mail-btn' + (cls ? ' ' + cls : ''), label);
        b.type = 'button';
        b.addEventListener('click', fn);
        return b;
    }

    function dialog() {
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

    function api(path, params, method, body) {
        var url = D.rest + path;
        params = params || {};
        var qs = Object.keys(params).filter(function (k) {
            return params[k] !== undefined && params[k] !== null && params[k] !== '';
        }).map(function (k) {
            return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
        }).join('&');
        if (qs) url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
        var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': D.nonce } };
        if (body instanceof FormData) {
            opts.body = body;
        } else if (body) {
            opts.body = JSON.stringify(body);
            opts.headers['Content-Type'] = 'application/json';
        }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) throw new Error(decode((j && j.message) || T.error || 'Error'));
                return j;
            });
        });
    }

    function totalUnread() {
        var n = 0;
        users.forEach(function (u) { n += parseInt(u.unread, 10) || 0; });
        return n;
    }

    function updateBadge() {
        var badge = $('.riict-chat-tab-badge');
        if (!badge) return;
        var n = totalUnread();
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.hidden = n === 0;
    }

    /** File store browser: adds selected file paths to the draft. */
    function storePicker(done) {
        var dlg = dialog();
        dlg.box.appendChild(el('h3', null, T.storeTitle));
        var crumbs = el('div', 'riict-mail-crumbs');
        var list = el('div', 'riict-mail-store');
        var foot = el('div', 'riict-mail-dialog-foot');
        var picked = {};
        var ok = btn(T.add, function () {
            var paths = Object.keys(picked);
            if (paths.length) { done(paths); dlg.close(); }
        }, 'is-primary');
        ok.disabled = true;
        foot.appendChild(ok);
        foot.appendChild(btn(T.cancel, dlg.close));
        dlg.box.appendChild(crumbs);
        dlg.box.appendChild(list);
        dlg.box.appendChild(foot);

        function go(path) {
            list.innerHTML = '<div class="riict-mail-loading">' + esc(T.loading) + '</div>';
            api('store', { path: path }).then(function (res) {
                crumbs.innerHTML = '';
                crumbs.appendChild(btn('📂 ' + T.storeRoot, function () { go(''); }, 'riict-mail-link'));
                if (res.path) crumbs.appendChild(el('span', null, ' / ' + res.path));
                if (res.parent !== null && res.path) {
                    crumbs.appendChild(btn(T.storeUp, function () { go(res.parent); }, 'riict-mail-link'));
                }
                list.innerHTML = '';
                (res.items || []).forEach(function (it) {
                    var row = el('div', 'riict-mail-store-row');
                    if (it.dir) {
                        row.appendChild(el('span', null, '📁 '));
                        row.appendChild(btn(it.name, function () { go(it.path); }, 'riict-mail-link'));
                    } else {
                        var lab = el('label', 'riict-chat-store-item');
                        var cb = el('input');
                        cb.type = 'checkbox';
                        cb.checked = !!picked[it.path];
                        cb.addEventListener('change', function () {
                            if (cb.checked) picked[it.path] = it; else delete picked[it.path];
                            ok.disabled = !Object.keys(picked).length;
                        });
                        lab.appendChild(cb);
                        lab.appendChild(document.createTextNode(' 📎 ' + it.name + ' (' + size(it.size) + ')'));
                        row.appendChild(lab);
                    }
                    list.appendChild(row);
                });
                ok.disabled = !Object.keys(picked).length;
            }).catch(function (e) {
                list.innerHTML = '';
                list.appendChild(el('div', 'riict-chat-empty', e.message));
            });
        }
        go('');
    }

    function newGroupDialog() {
        var dlg = dialog();
        dlg.box.appendChild(el('h3', null, T.groupNew));

        var nameLabel = el('label', 'riict-chat-field');
        nameLabel.appendChild(el('span', null, T.groupName));
        var name = el('input');
        name.maxLength = 120;
        nameLabel.appendChild(name);
        dlg.box.appendChild(nameLabel);

        dlg.box.appendChild(el('div', 'riict-chat-members-title', T.groupMembers));
        var list = el('div', 'riict-chat-members');
        users.filter(function (u) {
            return u.type !== 'group' && parseInt(u.id, 10) !== parseInt(D.me, 10);
        }).forEach(function (u) {
            var lab = el('label', 'riict-chat-member');
            var cb = el('input');
            cb.type = 'checkbox';
            cb.value = String(u.id);
            lab.appendChild(cb);
            lab.appendChild(document.createTextNode(' ' + u.name));
            list.appendChild(lab);
        });
        dlg.box.appendChild(list);

        var foot = el('div', 'riict-mail-dialog-foot');
        foot.appendChild(btn(T.groupCreate, function () {
            var groupName = name.value.trim();
            if (!groupName) { toast(T.groupNameNeeded, true); return; }
            var members = [];
            list.querySelectorAll('input:checked').forEach(function (cb) { members.push(cb.value); });
            if (!members.length) { toast(T.groupMemberNeeded, true); return; }
            api('groups', null, 'POST', { name: groupName, members: members }).then(function (res) {
                dlg.close();
                if (res && res.group) {
                    users.push(res.group);
                    renderPeople();
                    openChat(res.group.id);
                }
            }).catch(function (e) { toast(e.message, true); });
        }, 'is-primary'));
        foot.appendChild(btn(T.cancel, dlg.close));
        dlg.box.appendChild(foot);
        name.focus();
    }

    function renderPeople() {
        var list = $('.riict-chat-people-list');
        if (!list) return;
        var head = $('.riict-chat-people-head');
        if (head && !head.querySelector('.riict-chat-group-add')) {
            var add = btn('＋', newGroupDialog, 'riict-chat-group-add');
            add.title = T.groupNew;
            add.setAttribute('aria-label', T.groupNew);
            head.appendChild(add);
        }
        list.innerHTML = '';
        var search = $('.riict-chat-search');
        var q = search ? search.value.trim().toLowerCase() : '';
        var shown = users.filter(function (u) {
            return !q || String(u.name).toLowerCase().indexOf(q) !== -1 || String(u.last || '').toLowerCase().indexOf(q) !== -1;
        });
        shown.sort(function (a, b) {
            var ua = parseInt(a.unread, 10) || 0;
            var ub = parseInt(b.unread, 10) || 0;
            if (ua !== ub) return ub - ua;
            if (a.lastAt !== b.lastAt) return (b.lastAt || 0) - (a.lastAt || 0);
            return String(a.name).localeCompare(String(b.name));
        });
        if (!shown.length) {
            list.appendChild(el('div', 'riict-chat-empty', T.emptyPeople));
            return;
        }
        shown.forEach(function (u) {
            var b = el('button', 'riict-chat-person' + (String(u.id) === String(selected) ? ' is-active' : '') + (u.type === 'group' ? ' is-group' : ''));
            b.type = 'button';
            b.appendChild(avatar(u));
            var body = el('span', 'riict-chat-person-body');
            var top = el('span', 'riict-chat-person-top');
            top.appendChild(el('span', 'riict-chat-person-name', u.name));
            top.appendChild(el('span', 'riict-chat-person-time', clock(u.lastAt)));
            body.appendChild(top);
            var last = u.last || (u.type === 'group' ? fmt(T.groupMembersCount, u.members || 0) : '');
            body.appendChild(el('span', 'riict-chat-person-last', last));
            b.appendChild(body);
            if (u.unread) b.appendChild(el('span', 'riict-mail-badge', String(u.unread)));
            b.addEventListener('click', function () { openChat(u.id); });
            list.appendChild(b);
        });
    }

    function renderMessages() {
        var box = $('.riict-chat-messages');
        if (!box) return;
        box.innerHTML = '';
        if (!messages.length) {
            box.appendChild(el('div', 'riict-chat-empty', T.emptyChat));
            return;
        }
        messages.forEach(function (m) {
            var mine = !!m.mine;
            var row = el('div', 'riict-chat-message' + (mine ? ' is-mine' : ''));
            if (!mine) row.appendChild(avatar(user(m.sender), 'riict-chat-avatar is-small'));
            var bubble = el('div', 'riict-chat-bubble');
            if (!mine) bubble.appendChild(el('div', 'riict-chat-sender', nameOf(m.sender)));
            if (m.text) bubble.appendChild(el('div', 'riict-chat-text', m.text));
            if (m.attachments && m.attachments.length) {
                var al = el('div', 'riict-chat-atts');
                m.attachments.forEach(function (a) {
                    var link = el('a', 'riict-chat-att', '📎 ' + a.name + ' (' + size(a.size) + ')');
                    link.href = a.url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    al.appendChild(link);
                });
                bubble.appendChild(al);
            }
            bubble.appendChild(el('div', 'riict-chat-time', clock(m.created)));
            row.appendChild(bubble);
            box.appendChild(row);
        });
        box.scrollTop = box.scrollHeight;
    }

    function renderChips() {
        var chips = $('.riict-chat-chips');
        if (!chips) return;
        chips.innerHTML = '';
        pendingUploads.forEach(function (f, i) {
            var chip = el('span', 'riict-chat-chip', '📎 ' + f.name);
            var x = btn('×', function () { pendingUploads.splice(i, 1); renderChips(); }, 'riict-chat-chip-x');
            chip.appendChild(x);
            chips.appendChild(chip);
        });
        pendingFiles.forEach(function (p, i) {
            var chip = el('span', 'riict-chat-chip is-store', '📂 ' + p.split('/').pop());
            var x = btn('×', function () { pendingFiles.splice(i, 1); renderChips(); }, 'riict-chat-chip-x');
            chip.appendChild(x);
            chips.appendChild(chip);
        });
        chips.hidden = !pendingUploads.length && !pendingFiles.length;
    }

    function renderThread() {
        var thread = $('.riict-chat-thread');
        if (!thread) return;
        thread.innerHTML = '';
        if (!selected) {
            thread.appendChild(el('div', 'riict-chat-empty', T.emptyChat));
            return;
        }
        var u = user(selected);
        var head = el('div', 'riict-chat-head');
        head.appendChild(avatar(u));
        head.appendChild(el('strong', 'riict-chat-head-name', u ? u.name : nameOf(selected)));
        if (u && u.type === 'group') head.appendChild(el('span', 'riict-chat-head-meta', fmt(T.groupMembersCount, u.members || 0)));
        thread.appendChild(head);

        var box = el('div', 'riict-chat-messages');
        thread.appendChild(box);
        renderMessages();

        var form = el('form', 'riict-chat-form');
        form.onsubmit = function (e) { e.preventDefault(); send(); };
        var chips = el('div', 'riict-chat-chips');
        chips.hidden = true;
        form.appendChild(chips);

        var input = el('textarea', 'riict-chat-input');
        input.rows = 2;
        input.placeholder = T.placeholder;
        input.value = draft;
        input.maxLength = 5000;
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); send(); }
        });

        var fileInput = el('input', 'riict-chat-files');
        fileInput.type = 'file';
        fileInput.multiple = true;
        fileInput.hidden = true;
        fileInput.addEventListener('change', function () {
            for (var i = 0; i < fileInput.files.length; i++) pendingUploads.push(fileInput.files[i]);
            fileInput.value = '';
            renderChips();
        });
        form.appendChild(fileInput);

        var tools = el('div', 'riict-chat-form-tools');
        var fileBtn = btn('📎 ' + T.attachFile, function () { fileInput.click(); }, 'riict-chat-attach');
        var storeBtn = btn('📂 ' + T.attachStore, function () {
            storePicker(function (paths) {
                paths.forEach(function (p) {
                    if (pendingFiles.indexOf(p) === -1) pendingFiles.push(p);
                });
                renderChips();
            });
        }, 'riict-chat-attach');
        tools.appendChild(fileBtn);
        tools.appendChild(storeBtn);
        var sendBtn = el('button', 'riict-mail-btn is-primary riict-chat-send', T.send);
        sendBtn.type = 'submit';
        tools.appendChild(sendBtn);
        form.appendChild(input);
        form.appendChild(tools);
        thread.appendChild(form);
        renderChips();
        input.focus();
    }

    function openChat(id) {
        id = String(id || '');
        if (!id || id === String(D.me)) return;
        selected = id;
        messages = [];
        lastId = 0;
        draft = '';
        pendingUploads = [];
        pendingFiles = [];
        var u = user(id);
        if (u) u.unread = 0;
        updateBadge();
        renderPeople();
        renderThread();
        api('conversation', { conversation: id }).then(function (res) {
            if (selected !== id) return;
            messages = Array.isArray(res.messages) ? res.messages.slice() : [];
            messages.forEach(function (m) { lastId = Math.max(lastId, parseInt(m.id, 10) || 0); });
            renderMessages();
            if (u) { u.unread = 0; updateBadge(); renderPeople(); }
        }).catch(function (e) { toast(e.message, true); });
    }

    function send() {
        if (sending || !selected) return;
        var input = $('.riict-chat-input');
        var text = input ? input.value.trim() : '';
        if (!text && !pendingUploads.length && !pendingFiles.length) { toast(T.needMessage, true); return; }
        if (text.length > 5000) { toast(T.tooLong, true); return; }
        var id = selected;
        sending = true;
        var b = $('.riict-chat-send');
        if (b) b.disabled = true;

        var data = new FormData();
        data.append('conversation', id);
        if (text) data.append('message', text);
        pendingUploads.forEach(function (f) { data.append('files[]', f, f.name); });
        pendingFiles.forEach(function (p) { data.append('store[]', p); });

        api('send', null, 'POST', data).then(function (m) {
            sending = false;
            if (id !== selected) return;
            messages.push(m);
            lastId = Math.max(lastId, parseInt(m.id, 10) || 0);
            draft = '';
            pendingUploads = [];
            pendingFiles = [];
            var u = user(id);
            if (u) {
                u.last = m.text || ((m.attachments && m.attachments[0] && m.attachments[0].name) || '');
                u.lastAt = m.created;
                u.unread = 0;
            }
            renderMessages();
            renderPeople();
            renderThread();
            updateBadge();
        }).catch(function (e) {
            sending = false;
            toast(e.message, true);
        }).then(function () {
            var next = $('.riict-chat-send');
            if (next) next.disabled = false;
        });
    }

    function poll() {
        if (!app || tab !== 'chat' || document.visibilityState !== 'visible') return;
        api('users').then(function (list) {
            if (Array.isArray(list)) {
                users = list;
                renderPeople();
                updateBadge();
            }
        }).catch(function () { /* keep the last known contacts */ });
        if (!selected) return;
        var id = selected;
        api('conversation', { conversation: id, after: lastId, limit: 100 }).then(function (res) {
            if (id !== selected || !Array.isArray(res.messages)) return;
            var added = false;
            res.messages.forEach(function (m) {
                var mid = parseInt(m.id, 10) || 0;
                if (!mid || messages.some(function (old) { return parseInt(old.id, 10) === mid; })) return;
                messages.push(m);
                lastId = Math.max(lastId, mid);
                added = true;
            });
            if (added) renderMessages();
        }).catch(function () { /* the next poll tries again */ });
    }

    function activate(name) {
        tab = name === 'chat' ? 'chat' : 'mail';
        var mailView = $('.riict-mail-view-mail');
        var chatView = $('.riict-mail-view-chat');
        if (mailView) mailView.hidden = tab !== 'mail';
        if (chatView) chatView.hidden = tab !== 'chat';
        app.querySelectorAll('[data-chat-tab]').forEach(function (b) {
            var on = b.getAttribute('data-chat-tab') === tab;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        if (tab === 'chat' && !state.ready) {
            state.ready = true;
            renderPeople();
            if (D.open) openChat(String(D.open));
        }
        if (tab === 'chat') poll();
    }

    function init() {
        app = document.getElementById('riict-mail');
        if (!app || !D.rest) return;
        users = Array.isArray(D.users) ? D.users.slice() : [];
        renderPeople();
        updateBadge();
        app.querySelectorAll('[data-chat-tab]').forEach(function (b) {
            b.addEventListener('click', function () { activate(b.getAttribute('data-chat-tab')); });
        });
        var search = $('.riict-chat-search');
        if (search) search.addEventListener('input', renderPeople);
        setInterval(poll, 15000);
        if (D.open) activate('chat');
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
