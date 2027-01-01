// Guest reviewers' pages. Everything works without it; this adds feedback and motion.
(() => {
    const root = document.documentElement;
    const $ = (s) => document.querySelector(s);

    // Password: capitals and dashes appear by themselves while typing or pasting.
    const code = $('[data-code]');
    if (code) {
        const tidy = () => {
            const atEnd = code.selectionStart === code.value.length;
            const plain = code.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12);
            const shown = plain.replace(/(.{4})(?=.)/g, '$1-');
            if (atEnd && shown !== code.value) code.value = shown;
        };
        code.addEventListener('input', tidy);
    }

    // Cards rise in one after another.
    const cards = document.querySelectorAll('[data-rise]');
    if (cards.length && 'IntersectionObserver' in window) {
        root.classList.add('moving');
        const seen = new IntersectionObserver((entries) => {
            entries.filter((e) => e.isIntersecting).forEach((e, i) => {
                e.target.style.setProperty('--wait', `${Math.min(i, 6) * 0.06}s`);
                e.target.classList.add('is-in');
                seen.unobserve(e.target);
            });
        }, { rootMargin: '0px 0px -5% 0px' });
        cards.forEach((c) => seen.observe(c));
    }
    // The headline you click grows into the headline of the next page.
    document.addEventListener('click', (event) => {
        const title = event.target.closest('[data-story]')?.querySelector('strong');
        if (title) title.style.viewTransitionName = 'story';
    });

    const left = $('[data-countdown]');
    if (left) {
        const tick = () => {
            const minutes = Math.max(0, Math.floor((left.dataset.countdown * 1000 - Date.now()) / 60000));
            const hours = Math.floor(minutes / 60);
            left.textContent = hours >= 48
                ? left.dataset.days.replace('{d}', Math.floor(hours / 24)).replace('{h}', hours % 24)
                : left.dataset.left.replace('{h}', hours).replace('{m}', minutes % 60);
            if (!minutes) location.reload();
        };
        if (left.dataset.countdown * 1000 > Date.now() + 60000) { tick(); setInterval(tick, 30000); }
    }

    const line = $('.read-line');
    const article = $('article');
    if (line && article) {
        const read = () => {
            const box = article.getBoundingClientRect();
            const part = (innerHeight - box.top) / Math.max(1, box.height);
            line.style.setProperty('--read', Math.max(0, Math.min(1, part)).toFixed(3));
        };
        addEventListener('scroll', read, { passive: true });
        addEventListener('resize', read);
        read();
    }

    const verdict = $('[data-verdict-form]');
    const edit = $('[data-edit-form]');
    let leaving = false;
    if (verdict) {
        const note = verdict.elements.note;
        const tick = verdict.querySelector('[data-tick]');
        const key = `mt_guest_note:${location.pathname}`;
        const sync = () => {
            const picked = verdict.elements.verdict.value;
            note.required = picked === 'fix';
            if (tick) { tick.hidden = picked !== 'published'; tick.querySelector('input').required = picked === 'published'; }
        };
        verdict.addEventListener('change', sync);
        sync();
        // A half-written comment survives a closed tab.
        try {
            if (!note.value) note.value = sessionStorage.getItem(key) || '';
            note.addEventListener('input', () => sessionStorage.setItem(key, note.value));
            verdict.addEventListener('submit', () => sessionStorage.removeItem(key));
        } catch (e) { /* storage is off */ }
    }
    if (edit) {
        const changed = () => [...edit.querySelectorAll('textarea')].some((t) => t.value !== t.defaultValue);
        addEventListener('beforeunload', (event) => { if (!leaving && changed()) event.preventDefault(); });
        // Sending the verdict would lose unsaved edits: show them first.
        verdict?.addEventListener('submit', (event) => {
            if (changed()) {
                event.preventDefault();
                event.stopImmediatePropagation();
                edit.closest('details').open = true;
                const save = edit.querySelector('button');
                save.scrollIntoView({ block: 'center', behavior: 'smooth' });
                save.focus({ preventScroll: true });
            }
        }, true);
    }
    document.querySelectorAll('[data-busy-form]').forEach((form) => form.addEventListener('submit', (event) => {
        const button = form.querySelector('[data-busy]');
        if (button.getAttribute('aria-busy') === 'true') { event.preventDefault(); return; }
        leaving = true;
        button.dataset.idle = button.textContent;
        button.setAttribute('aria-busy', 'true');
        button.textContent = form.elements.verdict?.value === 'published' ? button.dataset.busyPublish : button.dataset.busy;
    }));
    addEventListener('pageshow', () => {
        leaving = false;
        document.querySelectorAll('[aria-busy=true]').forEach((b) => { b.removeAttribute('aria-busy'); b.textContent = b.dataset.idle; });
    });
})();
