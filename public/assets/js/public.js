/* Public site interactions (the admin uses app.js only). */
{
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;

/* Entrance, number count-up, mood needle */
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
    $$('[data-left]', el).forEach((g) => { g.style.left = g.dataset.left + '%'; });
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
};
tick();
setInterval(tick, 30000);
const progress = $('.prog');
if (progress) addEventListener('scroll', () => {
    const h = document.documentElement;
    progress.style.transform = `scaleX(${h.scrollTop / Math.max(1, h.scrollHeight - h.clientHeight)})`;
}, { passive: true });
}
