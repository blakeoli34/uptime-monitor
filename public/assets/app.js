/* Uptime — UI behaviour. No dependencies. */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

    function store(key, value) {
        try {
            if (value === undefined) return localStorage.getItem(key);
            if (value === null) localStorage.removeItem(key); else localStorage.setItem(key, value);
        } catch (e) { return null; }
    }

    /* ---------- Reveal on scroll ---------- */
    function initReveal(root) {
        var items = $$('[data-reveal]:not(.is-in)', root);
        if (!items.length) return;
        if (reduceMotion || !('IntersectionObserver' in window)) {
            items.forEach(function (el) { el.classList.add('is-in'); });
            return;
        }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-in');
                    io.unobserve(entry.target);
                }
            });
        }, { rootMargin: '0px 0px -40px 0px', threshold: 0.05 });
        items.forEach(function (el) { io.observe(el); });
    }

    /* ---------- Count-up numbers ---------- */
    function initCountUp(root) {
        $$('[data-count]', root).forEach(function (el) {
            var target = parseFloat(el.getAttribute('data-count'));
            var decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);
            if (isNaN(target)) return;
            var format = function (v) { return v.toFixed(decimals); };
            if (reduceMotion || document.hidden) { el.textContent = format(target); return; }
            var start = null;
            var duration = 1200 + Math.min(800, target * 4);
            var from = decimals > 0 && target > 90 ? 90 : 0;
            el.textContent = format(from);
            function step(ts) {
                if (start === null) start = ts;
                var p = Math.min(1, (ts - start) / duration);
                var eased = 1 - Math.pow(1 - p, 4);
                el.textContent = format(from + (target - from) * eased);
                if (p < 1) requestAnimationFrame(step);
            }
            setTimeout(function () { requestAnimationFrame(step); }, 150);
            // Background tabs can stall animation frames; always land on the real value.
            setTimeout(function () { el.textContent = format(target); }, duration + 600);
        });
    }

    /* ---------- Donut rings ---------- */
    function initRings(root) {
        $$('[data-ring]', root).forEach(function (svg) {
            var pct = Math.max(0, Math.min(100, parseFloat(svg.getAttribute('data-ring')) || 0));
            var fill = $('.ring-fill', svg);
            var r = parseFloat(fill.getAttribute('r'));
            var c = 2 * Math.PI * r;
            fill.style.strokeDasharray = c;
            fill.style.strokeDashoffset = c;
            requestAnimationFrame(function () {
                setTimeout(function () { fill.style.strokeDashoffset = c * (1 - pct / 100); }, 120);
            });
        });
    }

    /* ---------- Tooltips (delegated) ---------- */
    var tip = null;
    function showTip(target) {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'tip';
            tip.setAttribute('role', 'tooltip');
            document.body.appendChild(tip);
        }
        var title = target.getAttribute('data-tip');
        var sub = target.getAttribute('data-tip-sub');
        tip.innerHTML = '';
        var strong = document.createElement('strong');
        strong.textContent = title;
        tip.appendChild(strong);
        if (sub) tip.appendChild(document.createTextNode(sub));
        var rect = target.getBoundingClientRect();
        var x = rect.left + rect.width / 2;
        x = Math.max(90, Math.min(window.innerWidth - 90, x));
        tip.style.left = x + 'px';
        tip.style.top = rect.top + 'px';
        tip.classList.add('is-on');
    }
    function hideTip() { if (tip) tip.classList.remove('is-on'); }

    document.addEventListener('mouseover', function (e) {
        var t = e.target.closest && e.target.closest('[data-tip]');
        if (t) showTip(t); else hideTip();
    });
    document.addEventListener('focusin', function (e) {
        var t = e.target.closest && e.target.closest('[data-tip]');
        if (t) showTip(t);
    });
    document.addEventListener('focusout', hideTip);
    window.addEventListener('scroll', hideTip, { passive: true });

    /* ---------- Menus ---------- */
    function closeMenus(except) {
        $$('.menu.is-open').forEach(function (m) {
            if (m !== except) {
                m.classList.remove('is-open');
                var btn = m.parentNode.querySelector('[data-menu-toggle]');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }
        });
    }
    document.addEventListener('click', function (e) {
        var toggle = e.target.closest('[data-menu-toggle]');
        if (toggle) {
            e.preventDefault();
            var menu = toggle.parentNode.querySelector('.menu');
            var open = !menu.classList.contains('is-open');
            closeMenus(menu);
            menu.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            return;
        }
        if (!e.target.closest('.menu')) closeMenus();
    });

    /* ---------- Delete confirmation modal ---------- */
    var lastFocus = null;
    function openModal(modal) {
        lastFocus = document.activeElement;
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        var btn = modal.querySelector('[data-close]');
        if (btn) setTimeout(function () { btn.focus(); }, 50);
    }
    function closeModal(modal) {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        if (lastFocus) lastFocus.focus();
    }
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-confirm-delete]');
        if (trigger) {
            e.preventDefault();
            closeMenus();
            var modal = document.getElementById('deleteModal');
            if (!modal) return;
            modal.querySelector('form').action = trigger.getAttribute('data-action');
            var nameEl = modal.querySelector('[data-name]');
            if (nameEl) nameEl.textContent = trigger.getAttribute('data-confirm-delete');
            openModal(modal);
            return;
        }
        var openModalEl = e.target.closest('.modal.is-open');
        if (openModalEl && (e.target.closest('[data-close]') || !e.target.closest('.modal-card'))) {
            closeModal(openModalEl);
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        closeMenus();
        $$('.modal.is-open').forEach(closeModal);
        var shell = $('.shell.nav-open');
        if (shell) shell.classList.remove('nav-open');
    });

    /* ---------- Toasts ---------- */
    function dismissToast(t) {
        t.classList.add('is-leaving');
        setTimeout(function () { t.remove(); }, 400);
    }
    $$('.toast').forEach(function (t) {
        var timer = setTimeout(function () { dismissToast(t); }, 6000);
        var close = t.querySelector('[data-dismiss]');
        if (close) close.addEventListener('click', function () { clearTimeout(timer); dismissToast(t); });
    });

    /* ---------- Sidebar (mobile) ---------- */
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-nav-toggle]')) {
            var shell = $('.shell');
            if (shell) shell.classList.toggle('nav-open');
        }
    });

    /* ---------- Theme: auto (follows system) -> light -> dark ---------- */
    var themeLabels = {
        auto: ['Theme: auto', 'Follows your system'],
        light: ['Theme: light', 'Click for dark'],
        dark: ['Theme: dark', 'Click for auto']
    };
    function themeMode() {
        var t = document.documentElement.getAttribute('data-theme');
        return t === 'light' || t === 'dark' ? t : 'auto';
    }
    function syncThemeIcons() {
        var mode = themeMode();
        $$('[data-theme-toggle]').forEach(function (b) {
            b.setAttribute('data-mode', mode);
            b.setAttribute('aria-label', themeLabels[mode][0]);
            b.setAttribute('data-tip', themeLabels[mode][0]);
            b.setAttribute('data-tip-sub', themeLabels[mode][1]);
        });
    }
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-theme-toggle]')) return;
        var next = { auto: 'light', light: 'dark', dark: 'auto' }[themeMode()];
        if (next === 'auto') {
            document.documentElement.removeAttribute('data-theme');
            store('uptime-theme', 'auto');
        } else {
            document.documentElement.setAttribute('data-theme', next);
            store('uptime-theme', next);
        }
        syncThemeIcons();
    });
    syncThemeIcons();

    /* ---------- Copy to clipboard ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-copy]');
        if (!btn) return;
        e.preventDefault();
        var text = btn.getAttribute('data-copy');
        var done = function () {
            btn.classList.add('is-copied');
            var prev = btn.getAttribute('data-tip');
            btn.setAttribute('data-tip', 'Copied!');
            showTip(btn);
            setTimeout(function () {
                btn.classList.remove('is-copied');
                if (prev) btn.setAttribute('data-tip', prev);
                hideTip();
            }, 1200);
        };
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () {});
    });

    /* ---------- List filtering (monitors) ---------- */
    var filterRoot = $('[data-filter-root]');
    if (filterRoot) {
        var cards = $$('[data-status]', filterRoot);
        var search = $('[data-filter-search]');
        var state = { status: 'all', q: '' };
        var empty = $('[data-filter-empty]');
        var apply = function () {
            var shown = 0;
            cards.forEach(function (card) {
                var okStatus = state.status === 'all' || card.getAttribute('data-status') === state.status;
                var okQuery = !state.q || card.getAttribute('data-search').indexOf(state.q) !== -1;
                var visible = okStatus && okQuery;
                card.classList.toggle('is-hidden', !visible);
                if (visible) shown++;
            });
            if (empty) empty.hidden = shown !== 0;
        };
        $$('[data-filter]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                $$('[data-filter]').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                    b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
                });
                state.status = btn.getAttribute('data-filter');
                apply();
            });
        });
        if (search) {
            search.addEventListener('input', function () {
                state.q = search.value.trim().toLowerCase();
                apply();
            });
        }
    }

    /* ---------- Live status page refresh ---------- */
    var refreshEl = $('[data-refresh]');
    if (refreshEl) {
        var period = parseInt(refreshEl.getAttribute('data-refresh'), 10) || 60;
        var remaining = period;
        var label = $('[data-refresh-label]', refreshEl);
        var prog = $('.prog', refreshEl);
        var circ = 2 * Math.PI * parseFloat(prog.getAttribute('r'));
        prog.style.strokeDasharray = circ;
        var busy = false;

        var render = function () {
            label.textContent = (remaining < 10 ? '0' : '') + remaining + 's';
            prog.style.strokeDashoffset = circ * (1 - remaining / period);
        };

        var refresh = function () {
            if (busy) return;
            busy = true;
            refreshEl.classList.add('is-loading');
            fetch(window.location.href, { headers: { 'X-Requested-With': 'fetch' }, cache: 'no-store' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var fresh = doc.getElementById('live');
                    var live = document.getElementById('live');
                    if (fresh && live) {
                        live.classList.add('no-anim');
                        live.innerHTML = fresh.innerHTML;
                        live.className = fresh.className + ' no-anim';
                    }
                })
                .catch(function () { /* keep showing the last good data */ })
                .then(function () {
                    busy = false;
                    refreshEl.classList.remove('is-loading');
                    remaining = period;
                    render();
                });
        };

        render();
        setInterval(function () {
            if (document.hidden || busy) return;
            remaining = Math.max(0, remaining - 1);
            render();
            if (remaining === 0) refresh();
        }, 1000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && remaining <= 1) refresh();
        });
    }

    /* ---------- Boot ---------- */
    initReveal(document);
    initCountUp(document);
    initRings(document);
})();
