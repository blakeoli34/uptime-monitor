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

    /* ---------- Bars animate as they scroll into view ---------- */
    function initBarsInView(root) {
        var items = $$('.bars:not(.is-seen), .ribbon:not(.is-seen)', root);
        if (!items.length) return;
        var show = function (el) { el.classList.add('is-seen'); };
        if (reduceMotion || !('IntersectionObserver' in window)) { items.forEach(show); return; }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) { show(entry.target); io.unobserve(entry.target); }
            });
        }, { rootMargin: '0px 0px -30px 0px', threshold: 0.1 });
        items.forEach(function (el) { io.observe(el); });
    }

    /* ---------- Status page rows: a click anywhere opens the service ---------- */
    document.addEventListener('click', function (e) {
        var row = e.target.closest && e.target.closest('.sp-row');
        if (!row || e.defaultPrevented || e.button !== 0 || e.target.closest('a, button, summary')) return;
        var link = $('.sp-row-link', row);
        if (!link) return;
        if (e.metaKey || e.ctrlKey) window.open(link.href, '_blank'); else window.location.href = link.href;
    });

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
                        var activeRange = $('[data-rt-range] .is-active', live);
                        var rangeKey = activeRange && activeRange.getAttribute('data-range');
                        live.classList.add('no-anim');
                        live.innerHTML = fresh.innerHTML;
                        live.className = fresh.className + ' no-anim';
                        $$('[data-rt-chart]', live).forEach(initChart);
                        if (rangeKey) {
                            var again = $('[data-rt-range] [data-range="' + rangeKey + '"]', live);
                            if (again) again.click();
                        }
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

    /* ---------- Toast from JS ---------- */
    function toast(type, message) {
        var wrap = $('.toasts');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.className = 'toasts';
            wrap.setAttribute('role', 'status');
            wrap.setAttribute('aria-live', 'polite');
            document.body.appendChild(wrap);
        }
        var t = document.createElement('div');
        t.className = 'toast toast--' + (type === 'success' ? 'success' : 'danger');
        var body = document.createElement('div');
        body.className = 'toast-body';
        body.textContent = message;
        t.appendChild(body);
        wrap.appendChild(t);
        setTimeout(function () { dismissToast(t); }, 6000);
    }

    function csrfToken() {
        var m = $('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    function postJson(url) {
        return fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken(), 'X-Requested-With': 'fetch' },
            credentials: 'same-origin'
        }).then(function (r) {
            return r.json().catch(function () { return { status: 'error', message: 'Unexpected response (' + r.status + ')' }; });
        });
    }

    function busyButton(btn, on) {
        btn.disabled = on;
        btn.classList.toggle('is-busy', on);
    }

    /* ---------- Check now ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-check-now]');
        if (!btn) return;
        busyButton(btn, true);
        postJson(btn.getAttribute('data-check-now')).then(function (res) {
            if (res.status !== 'success') {
                toast('danger', res.message || 'The check could not run');
                busyButton(btn, false);
                return;
            }
            var d = res.data;
            toast(d.up ? 'success' : 'danger', (d.up ? 'Up' : 'Failed') + ' · ' + d.response_time + ' ms' + (d.error ? ' · ' + d.error : ''));
            setTimeout(function () { window.location.reload(); }, 1400);
        }, function () {
            toast('danger', 'The check could not run');
            busyButton(btn, false);
        });
    });

    /* ---------- Send a test alert ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-test-url]');
        if (!btn) return;
        e.preventDefault();
        busyButton(btn, true);
        postJson(btn.getAttribute('data-test-url')).then(function (res) {
            toast(res.status === 'success' ? 'success' : 'danger', res.message || 'Done');
        }, function () {
            toast('danger', 'Could not reach the server');
        }).then(function () { busyButton(btn, false); });
    });

    /* ---------- Open a <details> form from a link ---------- */
    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-open-details]');
        if (!link) return;
        var d = document.getElementById(link.getAttribute('data-open-details'));
        if (d) {
            d.open = true;
            closeMenus();
            setTimeout(function () {
                var f = $('input:not([type=hidden]), textarea', d);
                if (f) f.focus({ preventScroll: true });
            }, 50);
        }
    });

    /* ---------- Maintenance form ---------- */
    $$('[data-maint-form]').forEach(function (form) {
        var sync = function () {
            var later = form.querySelector('input[name="start_mode"]:checked').value === 'later';
            var custom = form.querySelector('[name="duration_minutes"]').value === '0';
            $$('[data-when="later"]', form).forEach(function (el) { el.hidden = !later; });
            $$('[data-when="custom"]', form).forEach(function (el) { el.hidden = !custom; });
            form.querySelector('[name="starts_at"]').required = later;
            form.querySelector('[name="ends_at"]').required = custom;
        };
        form.addEventListener('change', sync);
        sync();
    });

    /* ---------- Webhook template presets ---------- */
    $$('[data-preset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.getAttribute('data-preset-target'));
            if (!target) return;
            target.value = btn.getAttribute('data-preset');
            target.dispatchEvent(new Event('input', { bubbles: true }));
            target.focus();
        });
    });
    $$('[data-insert]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.getAttribute('data-insert-target'));
            if (!target) return;
            var text = btn.getAttribute('data-insert');
            var s = target.selectionStart, en = target.selectionEnd;
            target.setRangeText(text, s, en, 'end');
            target.focus();
            target.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    /* ---------- Switch that reveals options ---------- */
    $$('[data-toggles]').forEach(function (input) {
        var target = document.getElementById(input.getAttribute('data-toggles'));
        if (!target) return;
        var sync = function () { target.classList.toggle('is-off', !input.checked); };
        input.addEventListener('change', sync);
        sync();
    });

    /* ---------- Password generator ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-generate-password]');
        if (!btn) return;
        var field = document.getElementById(btn.getAttribute('data-generate-password'));
        var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        var bytes = new Uint32Array(16);
        crypto.getRandomValues(bytes);
        var out = '';
        for (var i = 0; i < bytes.length; i++) {
            out += chars[bytes[i] % chars.length];
            if (i === 3 || i === 7 || i === 11) out += '-';
        }
        field.value = out;
        field.focus();
        field.select();
    });

    /* ---------- Response-time chart ---------- */
    var SVGNS = 'http://www.w3.org/2000/svg';
    function svgEl(name, attrs) {
        var el = document.createElementNS(SVGNS, name);
        for (var k in attrs) el.setAttribute(k, attrs[k]);
        return el;
    }

    function initChart(box) {
        var data = [];
        try { data = JSON.parse(box.querySelector('script').textContent) || []; } catch (e) { data = []; }
        var emptyMsg = $('.rt-empty', box);
        var tabs = $$('[data-rt-range] button', box.parentNode);
        var range = '24h';
        var svg = null;
        var hover = null;

        var spans = { '24h': 86400, '7d': 7 * 86400, '30d': 30 * 86400 };
        var buckets = { '24h': 3600, '7d': 3 * 3600, '30d': 12 * 3600 };

        function series() {
            var now = Date.now() / 1000;
            var from = now - spans[range];
            var size = buckets[range];
            var map = {};
            data.forEach(function (p) {
                if (p.t + 3600 <= from) return;
                var key = Math.floor(p.t / size) * size;
                var b = map[key] || (map[key] = { t: key, sum: 0, checks: 0, min: null, max: null, fail: 0 });
                if (p.avg !== null) { b.sum += p.avg * p.checks; b.checks += p.checks; }
                if (p.min !== null) b.min = b.min === null ? p.min : Math.min(b.min, p.min);
                if (p.max !== null) b.max = b.max === null ? p.max : Math.max(b.max, p.max);
                b.fail += p.fail;
            });
            return { from: from, to: now, size: size, points: Object.keys(map).sort().map(function (k) {
                var b = map[k];
                b.avg = b.checks ? Math.round(b.sum / b.checks) : null;
                return b;
            }) };
        }

        function fmtTime(t) {
            var d = new Date(t * 1000);
            var opts = range === '24h' ? { hour: 'numeric', minute: '2-digit' } : { month: 'short', day: 'numeric', hour: 'numeric' };
            return d.toLocaleString([], opts);
        }

        function draw() {
            var s = series();
            if (svg) svg.remove();
            var pts = s.points.filter(function (p) { return p.avg !== null; });
            emptyMsg.hidden = pts.length > 0;
            if (!pts.length) return;

            var W = Math.max(320, box.clientWidth), H = 240, padL = 46, padR = 12, padT = 14, padB = 28;
            var maxY = 0;
            pts.forEach(function (p) { maxY = Math.max(maxY, p.avg, Math.min(p.max || 0, p.avg * 4)); });
            var step = maxY <= 200 ? 50 : maxY <= 600 ? 100 : maxY <= 1500 ? 250 : maxY <= 4000 ? 1000 : 2500;
            maxY = Math.max(step, Math.ceil(maxY * 1.1 / step) * step);
            var x = function (t) { return padL + (t - s.from) / (s.to - s.from) * (W - padL - padR); };
            var y = function (v) { return padT + (1 - Math.min(v, maxY) / maxY) * (H - padT - padB); };

            svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', height: H, role: 'img', 'aria-label': 'Response time chart' });
            var defs = svgEl('defs', {});
            var grad = svgEl('linearGradient', { id: 'rtFill', x1: 0, y1: 0, x2: 0, y2: 1 });
            grad.appendChild(svgEl('stop', { offset: '0%', 'stop-color': 'var(--brand)', 'stop-opacity': '0.28' }));
            grad.appendChild(svgEl('stop', { offset: '100%', 'stop-color': 'var(--brand)', 'stop-opacity': '0' }));
            defs.appendChild(grad);
            svg.appendChild(defs);

            for (var v = 0; v <= maxY; v += step) {
                svg.appendChild(svgEl('line', { x1: padL, x2: W - padR, y1: y(v), y2: y(v), class: 'rt-grid' }));
                var lbl = svgEl('text', { x: padL - 8, y: y(v) + 4, class: 'rt-axis', 'text-anchor': 'end' });
                lbl.textContent = v >= 1000 ? (v / 1000) + 's' : v + 'ms';
                svg.appendChild(lbl);
            }
            var ticks = range === '24h' ? 6 : range === '7d' ? 7 : 6;
            // About one label per 90px so they never overlap on narrow screens.
            ticks = Math.max(2, Math.min(ticks, Math.floor(W / 90)));
            for (var i = 0; i <= ticks; i++) {
                var t = s.from + (s.to - s.from) * i / ticks;
                var tl = svgEl('text', { x: x(t), y: H - 8, class: 'rt-axis', 'text-anchor': i === 0 ? 'start' : i === ticks ? 'end' : 'middle' });
                tl.textContent = i === ticks ? 'Now' : fmtTime(t);
                svg.appendChild(tl);
            }

            var mid = function (p) { return x(p.t + s.size / 2); };
            // Min-max band
            var band = pts.filter(function (p) { return p.min !== null && p.max !== null; });
            if (band.length > 1) {
                var d = band.map(function (p, i) { return (i ? 'L' : 'M') + mid(p) + ' ' + y(p.max); }).join(' ');
                d += ' ' + band.slice().reverse().map(function (p) { return 'L' + mid(p) + ' ' + y(p.min); }).join(' ') + ' Z';
                svg.appendChild(svgEl('path', { d: d, class: 'rt-band' }));
            }
            // Area + line, broken where there is no data
            var segs = [], cur = [];
            pts.forEach(function (p, i) {
                if (i && p.t - pts[i - 1].t > s.size * 1.5) { segs.push(cur); cur = []; }
                cur.push(p);
            });
            segs.push(cur);
            segs.forEach(function (seg) {
                var line = seg.map(function (p, i) { return (i ? 'L' : 'M') + mid(p) + ' ' + y(p.avg); }).join(' ');
                if (seg.length > 1) {
                    svg.appendChild(svgEl('path', { d: line + ' L' + mid(seg[seg.length - 1]) + ' ' + y(0) + ' L' + mid(seg[0]) + ' ' + y(0) + ' Z', fill: 'url(#rtFill)' }));
                }
                svg.appendChild(svgEl('path', { d: line, class: 'rt-line' + (seg.length === 1 ? ' is-single' : '') }));
                if (seg.length === 1) svg.appendChild(svgEl('circle', { cx: mid(seg[0]), cy: y(seg[0].avg), r: 3, class: 'rt-dot' }));
            });
            // Failed checks along the bottom
            s.points.forEach(function (p) {
                if (!p.fail) return;
                var w = Math.max(3, x(p.t + s.size) - x(p.t) - 2);
                svg.appendChild(svgEl('rect', { x: x(p.t) + 1, y: H - padB - 5, width: w, height: 5, rx: 2, class: 'rt-fail' }));
            });

            // Hover
            var guide = svgEl('line', { y1: padT, y2: H - padB, class: 'rt-guide', visibility: 'hidden' });
            var dot = svgEl('circle', { r: 4.5, class: 'rt-hover', visibility: 'hidden' });
            svg.appendChild(guide);
            svg.appendChild(dot);
            var overlay = svgEl('rect', { x: padL, y: 0, width: W - padL - padR, height: H, fill: 'transparent' });
            svg.appendChild(overlay);
            var move = function (ev) {
                var rect = svg.getBoundingClientRect();
                var px = (ev.clientX - rect.left) * (W / rect.width);
                var best = null, dist = Infinity;
                pts.forEach(function (p) { var dd = Math.abs(mid(p) - px); if (dd < dist) { dist = dd; best = p; } });
                if (!best) return;
                guide.setAttribute('x1', mid(best)); guide.setAttribute('x2', mid(best));
                dot.setAttribute('cx', mid(best)); dot.setAttribute('cy', y(best.avg));
                guide.setAttribute('visibility', 'visible'); dot.setAttribute('visibility', 'visible');
                if (!hover) {
                    hover = document.createElement('div');
                    hover.className = 'rt-tip';
                    box.appendChild(hover);
                }
                var end = new Date((best.t + s.size) * 1000);
                hover.innerHTML = '';
                var strong = document.createElement('strong');
                strong.textContent = best.avg + ' ms avg';
                hover.appendChild(strong);
                hover.appendChild(document.createTextNode(fmtTime(best.t) + ' – ' + end.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })));
                var sub = document.createElement('span');
                sub.textContent = 'min ' + best.min + ' · max ' + best.max + (best.fail ? ' · ' + best.fail + ' failed' : '');
                hover.appendChild(sub);
                var left = mid(best) / W * rect.width;
                hover.style.left = Math.max(70, Math.min(rect.width - 70, left)) + 'px';
                hover.classList.add('is-on');
            };
            overlay.addEventListener('mousemove', move);
            overlay.addEventListener('mouseleave', function () {
                guide.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden');
                if (hover) hover.classList.remove('is-on');
            });
            box.insertBefore(svg, box.firstChild);
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                range = tab.getAttribute('data-range');
                tabs.forEach(function (b) {
                    b.classList.toggle('is-active', b === tab);
                    b.setAttribute('aria-pressed', b === tab ? 'true' : 'false');
                });
                draw();
            });
        });
        var raf = null;
        window.addEventListener('resize', function () {
            if (!box.isConnected) return;
            cancelAnimationFrame(raf);
            raf = requestAnimationFrame(draw);
        });
        draw();
    }
    $$('[data-rt-chart]').forEach(initChart);

    /* ---------- Boot ---------- */
    initReveal(document);
    initBarsInView(document);
    initCountUp(document);
    initRings(document);
})();
