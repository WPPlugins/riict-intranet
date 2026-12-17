/**
 * RIICT Intranet – tabs on the page "Settings & documentation".
 *
 * Every <h2 data-riict-tab="…"> starts a section; the following elements
 * (also inside the settings form) belong to it until the next heading.
 * Elements with their own data-riict-tab="a b" belong to the tabs listed.
 * Without JavaScript the whole page stays visible.
 */
(function () {
    'use strict';

    var DATA = window.RIICT_SETTINGS_TABS_DATA || {};
    var KEY = 'riict-settings-tab';

    function init() {
        var wrap = document.querySelector('.riict-settings-wrap');
        var nav = wrap ? wrap.querySelector('.riict-settings-tabs') : null;
        if (!wrap || !nav) return;

        var items = [];
        function walk(container, current) {
            Array.prototype.forEach.call(container.children, function (child) {
                if (child === nav || child.tagName === 'H1' || child.classList.contains('notice')) return;
                if (child.tagName === 'H2' && child.hasAttribute('data-riict-tab')) {
                    current = child.getAttribute('data-riict-tab');
                    items.push({ el: child, tabs: [current] });
                    return;
                }
                if (child.hasAttribute('data-riict-tab')) {
                    items.push({ el: child, tabs: child.getAttribute('data-riict-tab').split(/\s+/) });
                    return;
                }
                if (child.tagName === 'FORM' && child.querySelector('h2[data-riict-tab]')) {
                    current = walk(child, current); // headings inside the form continue after it
                    return;
                }
                if (current) items.push({ el: child, tabs: [current] });
            });
            return current;
        }
        walk(wrap, null);

        var links = nav.querySelectorAll('a[data-tab]');
        function show(tab) {
            var known = false;
            links.forEach(function (a) { if (a.getAttribute('data-tab') === tab) known = true; });
            if (!known) tab = links[0].getAttribute('data-tab');
            items.forEach(function (it) { it.el.style.display = it.tabs.indexOf(tab) === -1 ? 'none' : ''; });
            links.forEach(function (a) { a.classList.toggle('nav-tab-active', a.getAttribute('data-tab') === tab); });
            try { window.sessionStorage.setItem(KEY, tab); } catch (e) { /* storage not available */ }
        }

        links.forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                show(a.getAttribute('data-tab'));
                if (window.history && window.history.replaceState) window.history.replaceState(null, '', '#' + a.getAttribute('data-tab'));
            });
        });

        var start = (window.location.hash || '').replace('#', '');
        if (!start) {
            if (/^(abt|art)_/.test(DATA.saved || '')) start = 'struct';
            else {
                try { start = window.sessionStorage.getItem(KEY) || ''; } catch (e) { start = ''; }
            }
        }
        nav.hidden = false;
        show(start || 'pages');
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
