/**
 * RIICT Intranet – core front end (user widget).
 *
 * Global search, notification bell ("new for me") and the keyboard
 * shortcut overlay. Data: window.RIICT_CORE_DATA (includes/core.php).
 */
(function () {
    'use strict';

    var D = window.RIICT_CORE_DATA || {};
    var T = D.t || {};
    if (!D.rest) return;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }
    function esc(s) {
        return String(s === undefined || s === null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function api(path, params, method, body) {
        var url = D.rest + path;
        params = params || {};
        var qs = Object.keys(params).filter(function (k) { return params[k] !== undefined && params[k] !== null && params[k] !== ''; })
            .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
        if (qs) url += '?' + qs;
        var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': D.nonce } };
        if (body) { opts.body = JSON.stringify(body); opts.headers['Content-Type'] = 'application/json'; }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status));
                return j;
            });
        });
    }
    function isTyping(t) {
        if (!t) return false;
        if (t.isContentEditable) return true;
        if (t.nodeName === 'TEXTAREA' || t.nodeName === 'SELECT') return true;
        if (t.nodeName === 'INPUT') return !/^(checkbox|radio|button|submit|reset|file)$/.test((t.type || 'text').toLowerCase());
        return false;
    }

    /* ===================== Global search ===================== */

    var searchInput = document.querySelector('[data-riict-search]');
    var searchPanel = null;
    var searchTimer = null;
    var searchLast = '';

    function ensurePanel() {
        if (searchPanel) return searchPanel;
        searchPanel = el('div', 'riict-search-panel');
        searchPanel.hidden = true;
        searchInput.parentNode.appendChild(searchPanel);
        document.addEventListener('click', function (e) {
            if (!searchPanel.hidden && !searchPanel.contains(e.target) && e.target !== searchInput) searchPanel.hidden = true;
        });
        return searchPanel;
    }

    function renderResults(res) {
        var p = ensurePanel();
        p.innerHTML = '';
        if (!res.groups || !res.groups.length) {
            p.appendChild(el('div', 'riict-search-empty', T.noResults || ''));
            p.hidden = false;
            return;
        }
        res.groups.forEach(function (g) {
            p.appendChild(el('div', 'riict-search-group', g.title));
            g.items.forEach(function (it) {
                var a = el('a', 'riict-search-item');
                a.href = it.url || '#';
                var title = el('span', 'riict-search-item-title', it.title);
                a.appendChild(title);
                if (it.meta) a.appendChild(el('span', 'riict-search-item-meta', it.meta));
                a.addEventListener('click', function () { p.hidden = true; });
                p.appendChild(a);
            });
        });
        p.hidden = false;
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            var q = searchInput.value.trim();
            clearTimeout(searchTimer);
            if (q.length < 2) {
                if (searchPanel) searchPanel.hidden = true;
                searchLast = q;
                return;
            }
            searchTimer = setTimeout(function () {
                if (q === searchLast) return;
                searchLast = q;
                var p = ensurePanel();
                p.innerHTML = '';
                p.appendChild(el('div', 'riict-search-empty', T.searching || ''));
                p.hidden = false;
                api('core/search', { q: q }).then(renderResults).catch(function () {
                    p.innerHTML = '';
                    p.appendChild(el('div', 'riict-search-empty', T.noResults || ''));
                });
            }, 350);
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || !searchPanel || searchPanel.hidden) return;
            var first = searchPanel.querySelector('.riict-search-item');
            if (first) { e.preventDefault(); first.click(); }
        });
        searchInput.addEventListener('focus', function () {
            if (searchInput.value.trim().length >= 2 && searchPanel && searchPanel.innerHTML) searchPanel.hidden = false;
        });
    }

    /* ===================== Notifications ===================== */

    var bell = document.querySelector('[data-riict-bell]');
    var bellPanel = null;
    var bellTimer = null;

    function setBadge(n) {
        if (!bell) return;
        var b = bell.querySelector('.riict-bell-badge');
        if (!b) {
            b = el('span', 'riict-bell-badge');
            bell.appendChild(b);
        }
        b.textContent = n > 99 ? '99+' : String(n);
        b.hidden = !n;
    }

    function renderBell(res) {
        if (!bell) return;
        setBadge(res.badge || 0);
        if (!bellPanel) return;
        var p = bellPanel;
        p.innerHTML = '';
        var has = false;
        if (res.posts && res.posts.length) {
            has = true;
            p.appendChild(el('div', 'riict-bell-group', '📄 ' + (res.chat || res.mail ? res.posts.length + (res.postsMore ? '+' : '') : '')));
            res.posts.forEach(function (post) {
                var a = el('a', 'riict-bell-item');
                a.href = post.url || '#';
                a.appendChild(el('span', 'riict-bell-item-title', post.title));
                if (post.meta) a.appendChild(el('span', 'riict-bell-item-meta', post.meta));
                a.addEventListener('click', function () { p.hidden = true; });
                p.appendChild(a);
            });
            if (res.postsMore) {
                var dash = el('a', 'riict-bell-item riict-bell-more', T.postsMore || '');
                dash.href = (D.urls && D.urls.dashboard) || '#';
                p.appendChild(dash);
            }
        }
        if (res.chat) {
            has = true;
            var c = el('a', 'riict-bell-item');
            c.href = (res.urls && res.urls.chat) || '#';
            c.appendChild(el('span', 'riict-bell-item-title', '💬 ' + res.chat));
            c.appendChild(el('span', 'riict-bell-item-meta', T.chatNew || ''));
            p.appendChild(c);
        }
        if (res.mail) {
            has = true;
            var m = el('a', 'riict-bell-item');
            m.href = (res.urls && res.urls.chat) || '#';
            m.appendChild(el('span', 'riict-bell-item-title', '✉️ ' + res.mail));
            m.appendChild(el('span', 'riict-bell-item-meta', T.mailNew || ''));
            p.appendChild(m);
        }
        if (!has) p.appendChild(el('div', 'riict-search-empty', T.nothingNew || ''));
        var foot = el('div', 'riict-bell-foot');
        var btn = el('button', 'riict-bell-read', T.markRead || '');
        btn.type = 'button';
        btn.addEventListener('click', function () {
            api('core/notifications-read', null, 'POST', {}).then(function () {
                setBadge(0);
                p.hidden = true;
            }).catch(function () { });
        });
        foot.appendChild(btn);
        p.appendChild(foot);
    }

    function loadBell(render) {
        api('core/notifications').then(function (res) {
            if (render) renderBell(res); else setBadge(res.badge || 0);
        }).catch(function () { });
    }

    if (bell) {
        bellPanel = el('div', 'riict-bell-panel');
        bellPanel.hidden = true;
        bell.parentNode.appendChild(bellPanel);
        bell.addEventListener('click', function () {
            bellPanel.hidden = !bellPanel.hidden;
            if (!bellPanel.hidden) loadBell(true);
        });
        document.addEventListener('click', function (e) {
            if (!bellPanel.hidden && !bellPanel.contains(e.target) && !bell.contains(e.target)) bellPanel.hidden = true;
        });
        loadBell(false);
        bellTimer = setInterval(function () {
            if (document.visibilityState === 'visible') loadBell(false);
        }, 90000);
    }

    /* ===================== Keyboard shortcut overlay ===================== */

    var helpBox = null;

    function showHelp() {
        if (helpBox) { helpBox.hidden = false; return; }
        helpBox = el('div', 'riict-kbd-overlay');
        var card = el('div', 'riict-kbd-card');
        card.appendChild(el('h3', null, T.helpTitle || ''));
        var list = el('table', 'riict-kbd-list');
        (T.shortcuts || []).forEach(function (row) {
            var tr = el('tr');
            tr.appendChild(el('td', 'riict-kbd-key', row[0]));
            tr.appendChild(el('td', null, row[1]));
            list.appendChild(tr);
        });
        card.appendChild(list);
        var close = el('button', 'riict-kbd-close', T.helpClose || '✕');
        close.type = 'button';
        close.addEventListener('click', function () { helpBox.hidden = true; });
        card.appendChild(close);
        helpBox.appendChild(card);
        document.body.appendChild(helpBox);
        helpBox.addEventListener('click', function (e) { if (e.target === helpBox) helpBox.hidden = true; });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === '?' && !isTyping(e.target) && !e.ctrlKey && !e.metaKey && !e.altKey) {
            e.preventDefault();
            showHelp();
            return;
        }
        if (e.key === 'Escape' && helpBox && !helpBox.hidden) helpBox.hidden = true;
        if (e.key === 'Escape') {
            if (searchPanel && !searchPanel.hidden) searchPanel.hidden = true;
            if (bellPanel && !bellPanel.hidden) bellPanel.hidden = true;
        }
    });
})();
