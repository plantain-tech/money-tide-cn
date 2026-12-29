/* Public site interactions (the admin uses app.js only). */
{
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;

/* Entrance, number count-up */
const count = (el) => {
    const to = Number(el.dataset.n);
    if (calm || !to) return;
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

/* Market strip: a second copy makes the loop seamless and follows live updates */
const strip = $('[data-market-strip]');
if (strip && !calm) {
    const originals = [...strip.children];
    const copies = originals.map((li) => { const c = li.cloneNode(true); c.removeAttribute('data-market-item'); c.setAttribute('aria-hidden', 'true'); $('a', c).tabIndex = -1; return c; });
    strip.append(...copies);
    originals.forEach((li, i) => new MutationObserver(() => { copies[i].innerHTML = li.innerHTML; $('a', copies[i]).tabIndex = -1; })
        .observe(li, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'title'] }));
    strip.classList.add('run');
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
            change.className = m.dir > 0 ? 'is-up' : m.dir < 0 ? 'is-down' : '';
        }
        if (closed.hidden === !!m.closed) closed.hidden = !m.closed;
        const title = `数据截至北京时间 ${m.asof}，点击查看实时行情（Yahoo Finance）`;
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
            if (text($('b', row), (part < 0 ? '-' : '+') + Math.abs(part).toFixed(1))) replay($('b', row), 'market-flash');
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
