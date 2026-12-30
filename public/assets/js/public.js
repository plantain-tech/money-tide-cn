/* Public site interactions (the admin uses app.js only). */
{
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const root = document.documentElement;
const kept = (key) => { try { return localStorage.getItem(key); } catch (e) { return null; } };
const keep = (key, value) => { try { localStorage.setItem(key, value); } catch (e) { /* storage is off */ } };

/* Motion: layout.php sets the first state; the footer switch overrides the device's setting */
const calm = () => root.classList.contains('calm');
const showMotion = (on) => {
    root.classList.toggle('calm', !on);
    $$('[data-motion-switch]').forEach((b) => { b.hidden = false; b.setAttribute('aria-checked', on); });
    root.dispatchEvent(new Event('mt:motion'));
};
const setMotion = (on) => { keep('mt_motion', on ? 'on' : 'off'); showMotion(on); };
$$('[data-motion-switch]').forEach((b) => b.addEventListener('click', () => setMotion(calm())));
const lessMotion = matchMedia('(prefers-reduced-motion:reduce)');
if (lessMotion.addEventListener) lessMotion.addEventListener('change', () => { if (!kept('mt_motion')) showMotion(!lessMotion.matches); });
showMotion(!calm());

/* Entrance, number count-up */
const count = (el) => {
    const to = Number(el.dataset.n);
    if (calm() || !to) return;
    const start = performance.now();
    const step = (t) => {
        const p = Math.min(1, Math.max(0, (t - start) / 1100));
        el.textContent = Math.round(to * (1 - (1 - p) ** 3));
        if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
};
const show = (el) => {
    el.classList.add('on');
    $$('[data-n]', el).forEach(count);
};
const seen = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => entries.forEach((x) => {
    if (x.isIntersecting) { seen.unobserve(x.target); show(x.target); }
}), { rootMargin: '0px 0px -6% 0px' }) : null;
$$('.rv').forEach((el) => (seen ? seen.observe(el) : show(el)));
// The reader's time zone, so the newsletter arrives in their morning (src/reader_timezone.php)
try {
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (zone) {
        document.cookie = `mt_tz=${encodeURIComponent(zone)};path=/;max-age=31536000;samesite=lax`;
        const pick = $('[data-detect-tz]');
        if (pick) {
            if (![...pick.options].some((o) => o.value === zone)) pick.add(new Option(`当地时间（${zone.split('/').pop().replace(/_/g, ' ')}）`, zone), 0);
            pick.value = zone;
        }
    }
} catch (e) { /* no zone: Beijing time */ }
window.mtReady = true; // see the script in layout.php's <head>

/* Market strip: drifts on its own, slows to a stop under the mouse, can be thrown with a finger or the mouse */
const strip = $('[data-market-strip]');
if (strip) {
    const view = strip.parentElement, items = [...strip.children], copies = items.map(() => []);
    const speed = root.classList.contains('tv') ? 32 : 46; // pixels a second, the same on every screen
    let width = 0, x = 0, v = 0, glide = 0, last = 0, frame = 0, held = null, resting = false, inView = true, dragged = false;
    let playing = !calm() && kept('mt_strip') !== 'off';

    // Enough copies to fill any screen, so the loop never shows a gap
    const addSet = () => items.forEach((li, i) => {
        const c = li.cloneNode(true);
        c.removeAttribute('data-market-item');
        c.setAttribute('aria-hidden', 'true');
        $('a', c).tabIndex = -1;
        copies[i].push(c);
        strip.append(c);
    });
    const fit = () => {
        width = copies[0][0].getBoundingClientRect().left - items[0].getBoundingClientRect().left;
        while (width > 0 && (copies[0].length) * width < view.clientWidth && copies[0].length < 8) addSet();
    };
    addSet();
    fit();
    items.forEach((li, i) => new MutationObserver(() => copies[i].forEach((c) => { c.innerHTML = li.innerHTML; $('a', c).tabIndex = -1; }))
        .observe(li, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'title'] }));
    if ('ResizeObserver' in window) { const size = new ResizeObserver(fit); size.observe(view); size.observe(strip); }

    const goal = () => (playing && !held && !resting ? -speed : 0);
    const draw = () => {
        if (width > 0) x = (x % width - width) % width; // stay within one set
        view.classList.toggle('start', !x);
        strip.style.transform = `translate3d(${x}px,0,0)`;
    };
    const step = (now) => {
        const s = Math.min(50, now - last) / 1000;
        last = now;
        if (!held) {
            v += (goal() - v) * (1 - Math.exp(-s * 4));
            const g = glide * (1 - Math.exp(-s * 9));
            glide -= g;
            x += v * s + g;
        }
        draw();
        frame = inView && !document.hidden && (held || goal() || Math.abs(v) > 1 || Math.abs(glide) > .5) ? requestAnimationFrame(step) : 0;
    };
    const wake = () => { if (!frame) { last = performance.now(); frame = requestAnimationFrame(step); } };

    view.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') resting = true; });
    view.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') { resting = false; wake(); } });
    view.addEventListener('pointerdown', (e) => {
        if (e.button) return;
        held = { id: e.pointerId, from: e.clientX, at: x, px: e.clientX, t: e.timeStamp, v: 0 };
        dragged = false; glide = 0;
        wake();
    });
    view.addEventListener('pointermove', (e) => {
        if (!held || e.pointerId !== held.id) return;
        const moved = e.clientX - held.from;
        if (!dragged) {
            if (Math.abs(moved) < 6) return;
            dragged = true;
            view.classList.add('held');
            view.setPointerCapture(e.pointerId);
        }
        x = held.at + moved;
        const ms = e.timeStamp - held.t;
        if (ms > 0) { held.v = held.v * .7 + (e.clientX - held.px) / ms * 1000 * .3; held.px = e.clientX; held.t = e.timeStamp; }
    });
    const release = (e) => {
        if (!held || e.pointerId !== held.id) return;
        // Let go while still: no throw
        v = dragged && !calm() && e.timeStamp - held.t < 80 ? Math.max(-2600, Math.min(2600, held.v)) : 0;
        held = null;
        view.classList.remove('held');
        wake();
    };
    addEventListener('pointerup', release);
    addEventListener('pointercancel', release);
    view.addEventListener('click', (e) => { if (dragged) { e.preventDefault(); e.stopPropagation(); dragged = false; } }, true);
    view.addEventListener('dragstart', (e) => e.preventDefault());
    view.addEventListener('wheel', (e) => {
        if (Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return;
        e.preventDefault();
        x -= e.deltaX;
        wake();
    }, { passive: false });
    // Keyboard and TV remote: bring the chosen market into view
    view.addEventListener('scroll', () => { view.scrollLeft = 0; });
    view.addEventListener('focusin', (e) => {
        if (!e.target.matches(':focus-visible')) return;
        resting = true;
        view.scrollLeft = 0; // the browser may just have scrolled here by itself
        const a = e.target.getBoundingClientRect(), b = view.getBoundingClientRect(), edge = Math.min(60, b.width / 8);
        const by = a.left < b.left + edge ? b.left + edge - a.left : a.right > b.right - edge ? b.right - edge - a.right : 0;
        if (calm()) x += by; else glide = by;
        wake();
    });
    view.addEventListener('focusout', () => { resting = view.matches(':hover'); wake(); });

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'tick-play';
    button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path class="p" d="M8 5v14l11-7z"/><path class="s" d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>';
    const paint = () => {
        strip.parentElement.parentElement.classList.toggle('is-playing', playing);
        button.setAttribute('aria-label', playing ? '暂停行情滚动' : '播放行情滚动');
        button.title = playing ? '暂停' : '播放';
    };
    button.addEventListener('click', () => {
        playing = !playing;
        keep('mt_strip', playing ? 'on' : 'off');
        if (playing && calm()) { setMotion(true); toast('动画效果已打开，可在页面底部关闭'); }
        resting = false;
        paint();
        wake();
    });
    view.after(button);
    root.addEventListener('mt:motion', () => { playing = !calm() && kept('mt_strip') !== 'off'; paint(); wake(); });
    document.addEventListener('visibilitychange', wake);
    if ('IntersectionObserver' in window) new IntersectionObserver((e) => { inView = e[0].isIntersecting; if (inView) wake(); }).observe(view);
    paint();
    wake();
}

/* Back to top: the ring fills as the page is read; the trip up eases, and any scroll or key stops it */
const top = $('[data-back-to-top]');
if (top) {
    let asked = 0, trip = 0;
    const read = () => { asked = 0; top.style.setProperty('--read', Math.min(1, scrollY / Math.max(1, root.scrollHeight - innerHeight)).toFixed(3)); };
    const ask = () => { if (!asked) asked = requestAnimationFrame(read); };
    addEventListener('scroll', ask, { passive: true });
    addEventListener('resize', ask, { passive: true });
    read();
    const stop = () => { cancelAnimationFrame(trip); trip = 0; top.classList.remove('go'); };
    ['wheel', 'touchstart', 'keydown'].forEach((name) => addEventListener(name, () => trip && stop(), { passive: true }));
    top.addEventListener('click', () => {
        const from = scrollY, begin = performance.now(), ms = Math.min(1100, 420 + Math.sqrt(from) * 9);
        if (calm()) { scrollTo({ top: 0, behavior: 'instant' }); return; }
        stop();
        top.classList.add('go');
        const move = (now) => {
            const p = Math.min(1, Math.max(0, (now - begin) / ms)), eased = p < .5 ? 4 * p ** 3 : 1 - (2 - 2 * p) ** 3 / 2;
            scrollTo({ top: from * (1 - eased), behavior: 'instant' });
            trip = p < 1 ? requestAnimationFrame(move) : 0;
            if (!trip) top.classList.remove('go');
        };
        trip = requestAnimationFrame(move);
    });
}

/*
 * Live prices and market mood. One small request feeds the strip and every mood
 * badge; only what changed is touched, nothing runs while the tab is hidden, and
 * a failure leaves the last numbers in place without affecting the page.
 */
(() => {
    const badges = $$('[data-mood]'), panel = $('[data-mood-panel]');
    if (!strip && !badges.length) return;
    const text = (el, value) => { if (el && el.textContent !== value) { el.textContent = value; return true; } return false; };
    const swap = (el, prefix, value) => { [...el.classList].forEach((c) => { if (c.startsWith(prefix) && c !== prefix + value) el.classList.remove(c); }); el.classList.add(prefix + value); };
    const replay = (el, name) => { el.classList.remove(name); void el.offsetWidth; el.classList.add(name); };

    const prices = (data) => Object.entries(data).forEach(([key, m]) => {
        const item = strip && $('[data-market-item="' + key + '"]', strip);
        if (!item || !m) return;
        const change = $('[data-market-change]', item), price = $('[data-market-price]', item), closed = $('[data-market-closed]', item);
        const line = `${m.change || ''} ${m.pct || ''}`.trim(), mark = m.dir > 0 ? '▲' : m.dir < 0 ? '▼' : '';
        if (change.textContent !== mark + line) {
            change.textContent = '';
            if (mark) { const arrow = document.createElement('span'); arrow.className = 'ticker-arrow'; arrow.setAttribute('aria-hidden', 'true'); arrow.textContent = mark; change.append(arrow); }
            change.append(line);
            const good = key === 'vix' ? -m.dir : m.dir; // a rising VIX is bad news
            change.className = good > 0 ? 'is-up' : good < 0 ? 'is-down' : '';
        }
        if (closed.hidden === !!m.closed) closed.hidden = !m.closed;
        const title = (key === 'vix' ? 'VIX 上涨代表市场更紧张，所以涨为红、跌为绿。' : '') + `数据截至北京时间 ${m.asof}，点击查看实时行情（Yahoo Finance）`;
        if (m.asof && $('a', item).title !== title) $('a', item).title = title;
        if (text(price, m.price || '—')) replay(price, 'market-flash');
    });

    // Each digit is a strip of 0–9 that rolls to its place.
    const roll = (box, value, from) => {
        const digits = [...String(value)], old = String(from).padStart(digits.length, '0').slice(-digits.length);
        if (box.children.length !== digits.length) {
            box.textContent = '';
            digits.forEach((_, i) => { const wheel = document.createElement('i'); wheel.append(document.createElement('u')); wheel.firstChild.textContent = '0\n1\n2\n3\n4\n5\n6\n7\n8\n9'; wheel.style.setProperty('--v', old[i]); box.append(wheel); });
            void box.offsetWidth; // start from the old number
        }
        digits.forEach((digit, i) => box.children[i].style.setProperty('--v', digit));
    };
    const stamp = (seconds) => {
        const el = panel && $('[data-mood-time]', panel);
        if (!el || !seconds) return;
        const at = new Date(seconds * 1000), two = (n) => String(n).padStart(2, '0');
        text(el, '数据截至 ' + (at.toDateString() === new Date().toDateString() ? '' : `${at.getMonth() + 1}月${at.getDate()}日 `) + two(at.getHours()) + ':' + two(at.getMinutes()));
    };
    let score = badges.length ? Number($('[data-mood-score]', badges[0]).textContent) : 0;
    const mood = (m) => {
        const moved = m.score - score;
        badges.forEach((badge) => {
            swap(badge, 't-', m.tone);
            swap(badge, 's-', m.state);
            if (moved) { roll($('[data-mood-score]', badge), m.score, score); replay(badge, moved > 0 ? 'rise' : 'fall'); badge.classList.remove(moved > 0 ? 'fall' : 'rise'); }
            if (text($('[data-mood-label]', badge), m.label)) replay($('[data-mood-label]', badge), 'swap');
            badge.setAttribute('aria-label', `今日市场情绪 ${m.score}，${m.label}`);
        });
        score = m.score;
        if (!panel) return;
        swap(panel, 's-', m.state);
        text($('[data-mood-note]', panel), m.note);
        stamp(m.time);
        panel.style.setProperty('--s', m.score);
        $$('[data-mood-part]', panel).forEach((row) => {
            const part = m.parts[row.dataset.moodPart];
            row.hidden = part === undefined;
            if (row.hidden) return;
            row.style.setProperty('--p', part / 25);
            row.classList.toggle('is-up', part > 0);
            row.classList.toggle('is-down', part < 0);
            if (text($('b', row), (part < 0 ? '-' : '+') + Math.abs(part).toFixed(1) + ' 分')) replay($('b', row), 'market-flash');
            const fact = (m.facts || {})[row.dataset.moodPart];
            if (fact) {
                const [before, move, after] = $('small', row).children;
                text(before, fact[0]);
                text(move, fact[1]);
                move.className = fact[2];
                text(after, fact[3]);
            }
        });
        if (moved) {
            const delta = $('[data-mood-delta]', panel);
            delta.textContent = (moved > 0 ? '+' : '') + moved;
            delta.className = moved > 0 ? 'is-up' : 'is-down';
            replay(delta, 'go');
        }
        replay($('.gauge', panel), 'hit'); // a light passes over the dial each time new data arrives
    };

    let due, asked = 0, every = 60, failed = 0;
    const ask = async () => {
        clearTimeout(due);
        if (document.hidden) return;
        asked = Date.now();
        const stop = new AbortController(), limit = setTimeout(() => stop.abort(), 15000);
        try {
            const response = await fetch('/api/market-snapshot', { headers: { Accept: 'application/json' }, signal: stop.signal });
            if (!response.ok) throw new Error(response.status);
            const fresh = await response.json();
            failed = 0;
            every = Math.min(300, Math.max(15, Number(fresh.next) || 60));
            prices(fresh.data || {});
            if (fresh.mood && badges.length) mood(fresh.mood);
        } catch (error) {
            failed++;
            if (failed === 3) {
                [...badges, ...(panel ? [panel] : [])].forEach((el) => swap(el, 's-', 'closed'));
                if (panel) text($('[data-mood-note]', panel), '暂时没有更新');
            }
        }
        clearTimeout(limit);
        clearTimeout(due);
        due = setTimeout(ask, (failed ? Math.min(300, 10 * 2 ** failed) : every) * 1000); // after a failure: 20 s, 40 s, 80 s …
    };
    if (panel) stamp(Number($('[data-mood-time]', panel).dataset.moodTime));
    document.addEventListener('visibilitychange', () => {
        clearTimeout(due);
        if (!document.hidden) due = setTimeout(ask, Math.max(0, asked + 15000 - Date.now()));
    });
    // After the page itself has finished loading.
    const start = () => ('requestIdleCallback' in window ? requestIdleCallback(ask, { timeout: 2000 }) : setTimeout(ask, 300));
    if (document.readyState === 'complete') start(); else addEventListener('load', start, { once: true });
})();

/* Short message at the bottom of the screen */
let timer;
const toast = (text, link) => {
    let box = $('.toast');
    if (!box) { box = document.createElement('div'); box.className = 'toast'; box.setAttribute('role', 'status'); document.body.append(box); }
    box.textContent = text;
    if (link) { const a = document.createElement('a'); a.href = link[1]; a.textContent = link[0]; box.append(a); }
    requestAnimationFrame(() => box.classList.add('on'));
    clearTimeout(timer);
    timer = setTimeout(() => box.classList.remove('on'), 3800);
};

/* Save an article to the reader's account */
const save = async (button) => {
    if (!document.body.dataset.reader) { toast('登录后可以收藏文章', ['去登录', '/account/login']); return; }
    const slug = button.dataset.save;
    const same = $$('[data-save]').filter((b) => b.dataset.save === slug);
    const paint = (on) => same.forEach((b) => { b.setAttribute('aria-pressed', on); const t = $('[data-save-text]', b); if (t) t.textContent = on ? '已收藏' : '收藏'; });
    const before = button.getAttribute('aria-pressed') === 'true';
    paint(!before);
    try {
        const response = await fetch('/account/bookmarks/toggle', { method: 'POST', headers: { Accept: 'application/json' }, body: new URLSearchParams({ slug }) });
        const result = await response.json();
        if (!result.ok) throw new Error(result.message);
        paint(!!result.saved);
        toast(result.saved ? '已收藏' : '已取消收藏', result.saved ? ['查看收藏', '/account/saved'] : null);
    } catch (error) { paint(before); toast('没有保存成功，请再试一次'); }
};

/* Channel picker and summary tabs: one visible panel per group */
const pick = (button) => {
    const group = button.closest('[data-tabs]');
    $$('[data-tab]', group).forEach((b) => b.setAttribute(b.getAttribute('role') === 'tab' ? 'aria-selected' : 'aria-pressed', b === button));
    $$('[data-panel="' + group.dataset.tabs + '"]').forEach((p) => {
        p.hidden = p.dataset.key !== button.dataset.tab;
        if (!p.hidden) $$('.rv', p).forEach((c) => { c.classList.remove('rv'); c.classList.add('swap'); });
    });
};

/* Signals page: one channel at a time; /signals#tech opens filtered */
const filter = $('[data-filter]');
if (filter) {
    const only = (key) => {
        $$('[data-only]', filter).forEach((b) => b.setAttribute('aria-pressed', b.dataset.only === key));
        $$('[data-channel]').forEach((row) => { row.hidden = !!key && row.dataset.channel !== key; });
        $$('[data-group]').forEach((g) => {
            const n = $$('[data-channel]:not([hidden])', g).length;
            g.hidden = !n;
            const label = $('.head p', g);
            if (label) label.textContent = `共 ${n} 篇`;
        });
    };
    filter.addEventListener('click', (e) => { const b = e.target.closest('[data-only]'); if (b) only(b.dataset.only); });
    const start = $$('[data-only]', filter).find((b) => b.dataset.only && b.dataset.only === location.hash.slice(1));
    if (start) only(start.dataset.only);
}

/* 北美生活: show one country and channel; /life#ca and /life#tax open filtered */
const life = $('[data-life]');
if (life && $('[data-life-pick]', life)) {
    const chosen = { region: '', channel: '' };
    const paint = () => {
        const fits = (el) => (!chosen.region || [chosen.region, 'both'].includes(el.dataset.region));
        let shown = 0;
        $$('[data-story]', life).forEach((el) => {
            const on = fits(el) && (!chosen.channel || el.dataset.channel === chosen.channel);
            if (on && el.hidden) $$('.rv', el).forEach((c) => { c.classList.remove('rv'); c.classList.add('swap'); });
            el.hidden = !on;
            shown += on;
        });
        $$('.dl [data-region]', life).forEach((el) => { el.hidden = !fits(el); });
        $('[data-life-none]', life).hidden = shown > 0;
        $$('[data-life-pick]', life).forEach((group) => $$('[data-value]', group).forEach((b) => b.setAttribute('aria-pressed', b.dataset.value === chosen[group.dataset.lifePick])));
    };
    life.addEventListener('click', (e) => {
        const b = e.target.closest('[data-value]');
        if (b) { chosen[b.closest('[data-life-pick]').dataset.lifePick] = b.dataset.value; paint(); }
    });
    const start = $$('[data-value]', life).find((b) => b.dataset.value && b.dataset.value === location.hash.slice(1));
    if (start) { chosen[start.closest('[data-life-pick]').dataset.lifePick] = start.dataset.value; paint(); }
}

/* Steps on a guide: ticks stay in this browser */
const guide = $('[data-guide]');
if (guide) {
    const boxes = $$('[data-step]', guide), key = 'mt_guide_' + guide.dataset.guide;
    const paint = () => {
        const done = boxes.filter((b) => b.checked).length;
        $('[data-guide-count]', guide).textContent = done === boxes.length ? '全部完成' : `已完成 ${done} / ${boxes.length}`;
        guide.style.setProperty('--done', done / boxes.length);
    };
    if (boxes.length) {
        try { const kept = JSON.parse(localStorage.getItem(key) || '[]'); boxes.forEach((b) => { b.checked = kept.includes(b.dataset.step); }); } catch (e) { /* storage is off */ }
        guide.addEventListener('change', () => {
            paint();
            try { localStorage.setItem(key, JSON.stringify(boxes.filter((b) => b.checked).map((b) => b.dataset.step))); } catch (e) { /* storage is off */ }
        });
        paint();
    }
}

const menu = $('.menu'), nav = $('.nav'), find = $('dialog.find');
document.addEventListener('click', (e) => {
    const hit = (s) => e.target.closest(s);
    let el;
    if ((el = hit('[data-save]'))) { e.preventDefault(); save(el); }
    if ((el = hit('[data-tab]'))) { e.preventDefault(); pick(el); }
    if ((el = hit('[data-more-button]'))) {
        const more = el.closest('p').previousElementSibling;
        more.hidden = false;
        $$('.rv', more).forEach(show);
        const first = $('a', more);
        if (first) first.focus({ preventScroll: true });
        el.closest('p').remove();
    }
    if (find && hit('[data-search]')) { e.preventDefault(); find.showModal(); $('input', find).focus(); }
    if (find && e.target === find) find.close();
    if (menu && hit('.menu')) {
        const open = nav.classList.toggle('open');
        menu.setAttribute('aria-expanded', open);
        document.documentElement.classList.toggle('menu-open', open);
    }
    $$('.drop[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
});

/* Search as you type; Enter opens the full results page */
if (find) {
    const input = $('input', find), list = $('ul', find), hint = $('.hint', find);
    let wait, latest = 0;
    input.addEventListener('input', () => {
        clearTimeout(wait);
        const q = input.value.trim(), run = ++latest;
        if (!q) { list.textContent = ''; hint.textContent = '输入公司、话题或关键词'; return; }
        wait = setTimeout(async () => {
            try {
                const response = await fetch('/api/search?q=' + encodeURIComponent(q));
                const rows = (await response.json()).items || [];
                if (run !== latest) return;
                list.textContent = '';
                list.append(...rows.map((row) => {
                    const li = document.createElement('li'), a = document.createElement('a'), img = document.createElement('img'), t = document.createElement('span');
                    a.href = row.url; img.src = row.image; img.alt = ''; t.textContent = row.title;
                    a.append(img, t); li.append(a); return li;
                }));
                hint.textContent = rows.length ? '按回车查看全部结果' : '没有找到相关文章，换个词试试';
            } catch (error) { hint.textContent = '按回车搜索'; }
        }, 260);
    });
}

/* Leaving for the payment page: show it's working, and ignore a second click */
document.addEventListener('submit', (e) => {
    const b = $('[data-busy]', e.target);
    if (!b) return;
    if (b.classList.contains('is-busy')) { e.preventDefault(); return; }
    b.classList.add('is-busy');
    b.setAttribute('aria-busy', 'true');
});
// The browser's back button can bring the page back exactly as it was left.
addEventListener('pageshow', () => $$('[data-busy].is-busy').forEach((b) => { b.classList.remove('is-busy'); b.removeAttribute('aria-busy'); }));

/* Clock, countdown, reading progress */
const tick = () => {
    const now = new Date();
    $$('[data-now]').forEach((el) => { el.textContent = `${now.getMonth() + 1}月${now.getDate()}日 周${'日一二三四五六'[now.getDay()]} ${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`; });
    $$('[data-until]').forEach((el) => {
        const hours = Math.max(0, new Date(el.dataset.until) - now) / 36e5;
        $('[data-days]', el).textContent = Math.floor(hours / 24);
        $('[data-hours]', el).textContent = Math.floor(hours % 24);
    });
    // Dates in North America: count in calendar days on New York's clock, like the server.
    const parts = (d) => Date.UTC(...d.split('-').map((n, i) => (i === 1 ? n - 1 : +n)));
    const today = parts(new Intl.DateTimeFormat('en-CA', { timeZone: 'America/New_York', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now));
    $$('[data-left]').forEach((el) => {
        const days = Math.round((parts(el.dataset.left) - today) / 864e5), text = days < 0 ? '已截止' : days === 0 ? '<b>今天</b>截止' : `还剩 <b>${days}</b> 天`;
        if (el.innerHTML !== text) el.innerHTML = text;
    });
};
tick();
setInterval(tick, 30000);
const progress = $('.prog');
if (progress) addEventListener('scroll', () => {
    const h = document.documentElement;
    progress.style.transform = `scaleX(${h.scrollTop / Math.max(1, h.scrollHeight - h.clientHeight)})`;
}, { passive: true });
}
