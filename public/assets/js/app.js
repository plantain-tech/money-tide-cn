document.querySelectorAll('[data-newsletter-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const formData = new FormData(form);
        const email = formData.get('email');
        const button = form.querySelector('button[type="submit"]');
        if (!email || !button) {
            return;
        }

        const originalText = button.textContent;
        button.textContent = '提交中';
        button.disabled = true;

        try {
            const response = await fetch(form.getAttribute('action') || '/api/newsletter/subscribe', {
                method: 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                },
            });
            const result = await response.json();

            button.textContent = result.ok ? '已加入' : originalText;
            button.disabled = result.ok;
            form.setAttribute('data-submitted', result.ok ? 'true' : 'false');
            if (result.ok) {
                window.localStorage.setItem('moneyTideSubscribed', 'true');
                window.localStorage.setItem('moneyTideReferralUrl', result.referral_url || '');
                document.querySelectorAll('[data-newsletter-slidein]').forEach((panel) => {
                    panel.hidden = true;
                    panel.classList.remove('is-visible');
                });
            }
            showFormMessage(form, result.message || (result.ok ? '订阅成功。' : '订阅失败。'), result.ok);
        } catch (error) {
            button.textContent = originalText;
            button.disabled = false;
            showFormMessage(form, '网络暂时不可用，请稍后再试。', false);
        }
    });
});

const referralCode = new URLSearchParams(window.location.search).get('ref') || window.localStorage.getItem('moneyTideReferralCode') || '';
if (referralCode) {
    window.localStorage.setItem('moneyTideReferralCode', referralCode);
    document.querySelectorAll('[data-referral-input]').forEach((input) => {
        input.value = referralCode;
    });
}

const newsletterSlidein = document.querySelector('[data-newsletter-slidein]');
if (newsletterSlidein && window.localStorage.getItem('moneyTideSubscribed') !== 'true' && window.localStorage.getItem('moneyTideSlideinDismissed') !== 'true') {
    const showSlidein = () => {
        newsletterSlidein.hidden = false;
        window.setTimeout(() => newsletterSlidein.classList.add('is-visible'), 40);
    };
    window.setTimeout(showSlidein, 5200);
    window.addEventListener('scroll', () => {
        if (window.scrollY > 820 && newsletterSlidein.hidden) {
            showSlidein();
        }
    }, { passive: true });
}

document.querySelectorAll('[data-newsletter-slidein-close]').forEach((button) => {
    button.addEventListener('click', () => {
        window.localStorage.setItem('moneyTideSlideinDismissed', 'true');
        const panel = button.closest('[data-newsletter-slidein]');
        if (panel) {
            panel.classList.remove('is-visible');
            window.setTimeout(() => {
                panel.hidden = true;
            }, 220);
        }
    });
});

document.querySelectorAll('[data-ai-draft-form]').forEach((form) => {
    let submitted = false;

    form.addEventListener('submit', (event) => {
        if (submitted) {
            return;
        }

        event.preventDefault();
        submitted = true;
        startAiGenerationProgress(form);

        window.setTimeout(() => {
            HTMLFormElement.prototype.submit.call(form);
        }, 260);
    });
});

const revealElements = document.querySelectorAll('.reveal-on-scroll');
if ('IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                revealObserver.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12 });

    revealElements.forEach((element) => revealObserver.observe(element));
} else {
    revealElements.forEach((element) => element.classList.add('is-visible'));
}

const backToTopButton = document.querySelector('[data-back-to-top]');
if (backToTopButton) {
    const updateBackToTop = () => {
        backToTopButton.classList.toggle('is-visible', window.scrollY > 520);
    };

    backToTopButton.addEventListener('click', () => {
        if (!document.documentElement.classList.contains('js')) window.scrollTo({ top: 0, behavior: 'smooth' }); // public pages: public.js
    });
    window.addEventListener('scroll', updateBackToTop, { passive: true });
    updateBackToTop();
}

document.querySelectorAll('[data-share-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        const url = button.getAttribute('data-share-copy') || window.location.href;
        const originalText = button.textContent;

        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(url);
            } else {
                const input = document.createElement('input');
                input.value = url;
                input.setAttribute('readonly', '');
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();
                document.execCommand('copy');
                document.body.removeChild(input);
            }
            button.textContent = '已复制';
            button.classList.add('is-copied');
            recordPublicEvent('share_copy', button.getAttribute('data-share-slug') || '', 'copy-link');
            window.setTimeout(() => {
                button.textContent = originalText;
                button.classList.remove('is-copied');
            }, 1800);
        } catch (error) {
            button.textContent = '复制失败';
            window.setTimeout(() => {
                button.textContent = originalText;
            }, 1800);
        }
    });
});

document.querySelectorAll('[data-share-event]').forEach((link) => {
    link.addEventListener('click', () => {
        recordPublicEvent('article_share', link.getAttribute('data-share-event') || '', link.textContent || 'share');
    });
});

// 60秒看懂 copy button (public article page)
document.querySelectorAll('[data-shortformat-copy]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const card = btn.closest('.short-format-card');
        const textarea = card ? card.querySelector('[data-shortformat-text]') : null;
        const text = textarea ? textarea.value : '';
        if (!text) return;
        const done = () => {
            const original = btn.textContent;
            btn.textContent = '已复制 ✓';
            window.setTimeout(() => { btn.textContent = original; }, 1600);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, () => { legacyCopy(text); done(); });
        } else {
            legacyCopy(text);
            done();
        }
    });
});

function legacyCopy(text) {
    const input = document.createElement('textarea');
    input.value = text;
    input.style.position = 'fixed';
    input.style.opacity = '0';
    document.body.appendChild(input);
    input.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(input);
}

const completionMarker = document.querySelector('[data-article-complete]');
if (completionMarker && 'IntersectionObserver' in window) {
    let completed = false;
    const completeObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!completed && entry.isIntersecting) {
                completed = true;
                recordPublicEvent('article_complete', completionMarker.getAttribute('data-article-complete') || '', 'scroll-depth');
                completeObserver.disconnect();
            }
        });
    }, { threshold: 0.2 });
    completeObserver.observe(completionMarker);
}

function recordPublicEvent(eventType, slug, source) {
    try {
        const body = new URLSearchParams();
        body.set('event_type', eventType);
        body.set('slug', slug || '');
        body.set('source', source || 'public');
        body.set('path', window.location.pathname.replace(/^\//, ''));
        if (navigator.sendBeacon) {
            navigator.sendBeacon('/api/analytics/event', body);
            return;
        }
        fetch('/api/analytics/event', {
            method: 'POST',
            body,
            headers: { Accept: 'application/json' },
            keepalive: true,
        }).catch(() => {});
    } catch (error) {
    }
}

// Sponsor / affiliate clicks (left and middle button); the link itself stays direct.
['click', 'auxclick'].forEach((type) => {
    document.addEventListener(type, (event) => {
        const link = event.target.closest ? event.target.closest('a[data-ad-click]') : null;
        if (!link || event.button > 1) {
            return;
        }
        const match = window.location.pathname.match(/^\/article\/([^/]+)/);
        recordPublicEvent(link.getAttribute('data-ad-click'), match ? decodeURIComponent(match[1]) : '', link.getAttribute('data-ad-label') || '');
    });
});

document.querySelectorAll('[data-reaction-bar]').forEach((bar) => {
    const articleId = bar.getAttribute('data-article-id') || '';
    const slug = bar.getAttribute('data-slug') || '';
    const foot = bar.querySelector('[data-reaction-foot]');
    bar.querySelectorAll('.reaction-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            if (chip.classList.contains('is-loading')) {
                return;
            }
            const reaction = chip.getAttribute('data-reaction') || '';
            chip.classList.add('is-loading');
            const body = new URLSearchParams();
            body.set('article_id', articleId);
            body.set('reaction', reaction);
            body.set('slug', slug);
            fetch('/api/article/react', {
                method: 'POST',
                body,
                headers: { Accept: 'application/json' },
            })
                .then((response) => response.json())
                .then((data) => {
                    chip.classList.remove('is-loading');
                    if (!data || !data.ok) {
                        return;
                    }
                    const counts = data.counts || {};
                    bar.querySelectorAll('.reaction-chip').forEach((node) => {
                        const key = node.getAttribute('data-reaction') || '';
                        const countEl = node.querySelector('[data-reaction-count]');
                        if (countEl && Object.prototype.hasOwnProperty.call(counts, key)) {
                            countEl.textContent = String(counts[key]);
                        }
                    });
                    if (data.active) {
                        chip.classList.add('is-active');
                        chip.setAttribute('aria-pressed', 'true');
                        chip.classList.remove('reaction-pop');
                        void chip.offsetWidth;
                        chip.classList.add('reaction-pop');
                        if (foot) {
                            foot.hidden = false;
                        }
                    } else {
                        chip.classList.remove('is-active');
                        chip.setAttribute('aria-pressed', 'false');
                    }
                })
                .catch(() => {
                    chip.classList.remove('is-loading');
                });
        });
    });
});

function startAiGenerationProgress(form) {
    const panel = form.querySelector('[data-ai-generation-panel]');
    const bar = form.querySelector('[data-ai-generation-bar]');
    const progressbar = form.querySelector('[data-ai-generation-progressbar]');
    const percent = form.querySelector('[data-ai-generation-percent]');
    const step = form.querySelector('[data-ai-generation-step]');
    const time = form.querySelector('[data-ai-generation-time]');
    const button = form.querySelector('[data-ai-generate-button]');

    if (!panel || !bar || !progressbar || !percent || !step || !time) {
        return;
    }

    const steps = [
        [8, 'Reading source links and building the editorial brief.'],
        [24, 'Extracting the market angle and reader context.'],
        [42, 'Asking the section bot to draft the story structure.'],
        [63, 'Writing headline, dek, brief and article body.'],
        [78, 'Adding source notes, risk notes and newsletter copy.'],
        [91, 'Saving the generated draft for editor review.'],
        [96, 'Almost done. Waiting for the AI response to finish.'],
    ];
    const startedAt = Date.now();
    let current = 0;

    panel.hidden = false;
    form.classList.add('is-generating');
    form.setAttribute('aria-busy', 'true');
    if (button) {
        button.disabled = true;
        button.textContent = 'Generating...';
    }

    const tick = () => {
        const elapsedSeconds = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
        const target = fallbackAiStep(steps, elapsedSeconds);
        const ceiling = elapsedSeconds < 8 ? 72 : elapsedSeconds < 18 ? 88 : 96;
        current = Math.min(ceiling, Math.max(current + 1, Math.round((elapsedSeconds / 24) * 96), target[0]));

        bar.style.width = `${current}%`;
        progressbar.setAttribute('aria-valuenow', String(current));
        percent.textContent = `${current}%`;
        step.textContent = target[1];
        time.textContent = `${elapsedSeconds}s elapsed`;

        window.setTimeout(tick, 850);
    };

    tick();
}

function fallbackAiStep(steps, elapsedSeconds) {
    let current = steps[0];
    steps.forEach((item) => {
        if (elapsedSeconds >= item[0] / 3) {
            current = item;
        }
    });
    return current;
}

function showFormMessage(form, message, isSuccess) {
    let element = form.querySelector('[data-form-message]');
    if (!element) {
        element = document.createElement('p');
        element.setAttribute('data-form-message', '');
        element.className = 'form-message';
        form.appendChild(element);
    }

    element.textContent = message;
    element.classList.toggle('form-message-success', isSuccess);
    element.classList.toggle('form-message-error', !isSuccess);
}

/* =============================================================
   Modal confirmation dialog (replaces window.confirm)
   ============================================================= */
(function () {
    let backdrop;
    let titleEl;
    let bodyEl;
    let iconEl;
    let confirmBtn;
    let cancelBtn;
    let modalEl;
    let lastFocus = null;
    let pending = null;

    function ensureModal() {
        if (backdrop) return;
        backdrop = document.createElement('div');
        backdrop.className = 'mt-modal-backdrop';
        backdrop.setAttribute('role', 'dialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.setAttribute('aria-labelledby', 'mt-modal-title');
        backdrop.innerHTML = '\n<div class="mt-modal" tabindex="-1">\n  <div class="mt-modal-header">\n    <div class="mt-modal-icon" aria-hidden="true">?</div>\n    <h2 class="mt-modal-title" id="mt-modal-title"></h2>\n  </div>\n  <div class="mt-modal-body" id="mt-modal-body"></div>\n  <div class="mt-modal-footer">\n    <button type="button" class="button button-small button-ghost button-cancel"></button>\n    <button type="button" class="button button-small button-confirm"></button>\n  </div>\n</div>';
        document.body.appendChild(backdrop);
        modalEl = backdrop.querySelector('.mt-modal');
        iconEl = backdrop.querySelector('.mt-modal-icon');
        titleEl = backdrop.querySelector('.mt-modal-title');
        bodyEl = backdrop.querySelector('.mt-modal-body');
        confirmBtn = backdrop.querySelector('.button-confirm');
        cancelBtn = backdrop.querySelector('.button-cancel');

        confirmBtn.addEventListener('click', () => resolve(true));
        cancelBtn.addEventListener('click', () => resolve(false));
        backdrop.addEventListener('click', (event) => {
            if (event.target === backdrop) resolve(false);
        });
        document.addEventListener('keydown', (event) => {
            if (!backdrop.classList.contains('is-open')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                resolve(false);
            } else if (event.key === 'Enter' && event.target !== cancelBtn) {
                event.preventDefault();
                resolve(true);
            }
        });
    }

    function resolve(value) {
        if (!pending) return;
        const cb = pending;
        pending = null;
        backdrop.classList.remove('is-open');
        modalEl.classList.remove('is-danger', 'is-broadcast', 'is-info');
        if (lastFocus && typeof lastFocus.focus === 'function') {
            try { lastFocus.focus(); } catch (_) {}
        }
        lastFocus = null;
        cb(value);
    }

    function openModal(options) {
        ensureModal();
        const variant = options.variant || 'info';
        modalEl.classList.add('is-' + variant);

        const iconChar = variant === 'danger' ? '!' : variant === 'broadcast' ? '↑' : '?';
        iconEl.textContent = iconChar;

        titleEl.textContent = options.title || (variant === 'danger' ? '确认删除' : '请确认');

        bodyEl.innerHTML = '';
        const main = document.createElement('p');
        main.textContent = options.message || '';
        bodyEl.appendChild(main);
        if (options.sub) {
            const sub = document.createElement('p');
            sub.className = 'mt-modal-sub';
            sub.textContent = options.sub;
            bodyEl.appendChild(sub);
        }

        confirmBtn.textContent = options.confirmLabel || (variant === 'danger' ? '删除' : '确认');
        cancelBtn.textContent = options.cancelLabel || '取消';

        lastFocus = document.activeElement;
        backdrop.classList.add('is-open');

        return new Promise((res) => {
            pending = res;
            requestAnimationFrame(() => {
                (variant === 'danger' ? cancelBtn : confirmBtn).focus();
            });
        });
    }

    function parseDataset(button) {
        const ds = button.dataset;
        return {
            message: ds.confirm || '',
            sub: ds.confirmSub || '',
            title: ds.confirmTitle || '',
            variant: ds.confirmVariant || 'info',
            confirmLabel: ds.confirmConfirm || '',
            cancelLabel: ds.confirmCancel || '',
        };
    }

    function bindButton(button) {
        if (button.dataset.confirmBound === '1') return;
        button.dataset.confirmBound = '1';
        button.addEventListener('click', async (event) => {
            if (button.dataset.confirmBypass === '1') {
                button.dataset.confirmBypass = '0';
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            const choice = await openModal(parseDataset(button));
            if (!choice) return;
            button.dataset.confirmBypass = '1';
            // Re-trigger the original behavior — submit form or link nav.
            const form = button.form;
            if (form && (button.type === 'submit' || !button.type)) {
                if (button.name) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = button.name;
                    hidden.value = button.value || '';
                    hidden.setAttribute('data-confirm-temp', '1');
                    form.appendChild(hidden);
                }
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            } else if (button.tagName === 'A' && button.href) {
                window.location.href = button.href;
            } else {
                button.click();
            }
        });
    }

    function init() {
        document.querySelectorAll('[data-confirm]').forEach(bindButton);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Expose for ad-hoc programmatic use.
    window.moneyTideConfirm = openModal;
})();

/* =============================================================
   AI generation progress modal (non-dismissible).
   Any form with data-ai-progress shows a blocking modal on submit
   and lets the form post naturally. The modal stays visible until
   the server responds and the page navigates.
   ============================================================= */
(function () {
    var backdrop;
    var titleEl;
    var statusEl;
    var timerEl;
    var stepEl;
    var footEl;
    var startedAt = 0;
    var stepInterval = null;
    var timerInterval = null;
    var blockKeyHandler;
    var defaultPhases = [
        '正在加载模板和上下文',
        '正在调用 AI 模型',
        '模型正在生成内容',
        '正在结构化返回结果',
        '正在保存到数据库',
        '即将刷新页面',
    ];

    function ensureModal() {
        if (backdrop) return;
        backdrop = document.createElement('div');
        backdrop.className = 'mt-ai-progress-backdrop';
        backdrop.setAttribute('role', 'dialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.setAttribute('aria-labelledby', 'mt-ai-progress-title');
        backdrop.innerHTML = '\n<div class="mt-ai-progress-modal">\n  <div class="mt-ai-progress-head">\n    <p class="eyebrow">AI 生成中</p>\n    <h2 id="mt-ai-progress-title">AI 正在工作</h2>\n  </div>\n  <div class="mt-ai-progress-body">\n    <p class="mt-ai-progress-status" id="mt-ai-progress-status"></p>\n    <div class="mt-ai-progress-bar" role="progressbar" aria-valuetext="processing"></div>\n    <div class="mt-ai-progress-meta">\n      <span id="mt-ai-progress-step">processing</span>\n      <span class="mt-ai-timer" id="mt-ai-progress-timer">0s</span>\n    </div>\n  </div>\n  <div class="mt-ai-progress-foot" id="mt-ai-progress-foot">\n    请勿关闭页面或后退。AI 调用通常需要 20–90 秒，完成后会自动跳转。\n  </div>\n</div>';
        document.body.appendChild(backdrop);
        titleEl = backdrop.querySelector('#mt-ai-progress-title');
        statusEl = backdrop.querySelector('#mt-ai-progress-status');
        timerEl = backdrop.querySelector('#mt-ai-progress-timer');
        stepEl = backdrop.querySelector('#mt-ai-progress-step');
        footEl = backdrop.querySelector('#mt-ai-progress-foot');

        // Block Escape entirely while progress modal is open.
        blockKeyHandler = function (event) {
            if (!backdrop.classList.contains('is-open')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
            }
        };
        document.addEventListener('keydown', blockKeyHandler, true);

        // Block backdrop clicks — they do nothing.
        backdrop.addEventListener('click', function (event) {
            event.stopPropagation();
        });
    }

    function fmtElapsed(seconds) {
        if (seconds < 60) return seconds + 's';
        var m = Math.floor(seconds / 60);
        var s = seconds % 60;
        return m + 'm ' + (s < 10 ? '0' + s : s) + 's';
    }

    function setStatus(text) {
        if (!statusEl) return;
        statusEl.classList.add('is-changing');
        setTimeout(function () {
            statusEl.textContent = text;
            statusEl.classList.remove('is-changing');
        }, 140);
    }

    function startProgress(options) {
        ensureModal();
        var opts = options || {};
        titleEl.textContent = opts.title || 'AI 正在工作';
        var phases = opts.phases && opts.phases.length ? opts.phases : defaultPhases;
        statusEl.textContent = phases[0];
        stepEl.textContent = '1 / ' + phases.length;
        timerEl.textContent = '0s';
        footEl.textContent = opts.foot || '请勿关闭页面或后退。AI 调用通常需要 20–90 秒，完成后会自动跳转。';
        startedAt = Date.now();
        backdrop.classList.add('is-open');

        var phaseIndex = 0;
        // Rotate through phases on a slow, slightly-jittered cadence.
        var phaseDurations = [3000, 6000, 12000, 12000, 6000, 99999];
        var scheduleNextPhase = function () {
            if (phaseIndex >= phases.length - 1) return;
            var jitter = (Math.random() * 1200) - 400;
            stepInterval = setTimeout(function () {
                phaseIndex++;
                setStatus(phases[phaseIndex]);
                stepEl.textContent = (phaseIndex + 1) + ' / ' + phases.length;
                scheduleNextPhase();
            }, (phaseDurations[phaseIndex] || 6000) + jitter);
        };
        scheduleNextPhase();

        timerInterval = setInterval(function () {
            var elapsed = Math.floor((Date.now() - startedAt) / 1000);
            timerEl.textContent = fmtElapsed(elapsed);
            // After 90s, soften the footer copy.
            if (elapsed === 90) {
                footEl.textContent = '比平常稍慢一些，AI 服务偶尔需要更长时间。请继续等待，不要刷新或后退。';
            }
            if (elapsed === 180) {
                footEl.textContent = 'AI 还在处理。如果一直停在这里，可以打开新标签页查看 /admin/diagnostics。';
            }
        }, 1000);

        // Prevent user from navigating away accidentally.
        window.addEventListener('beforeunload', noop);
    }

    function noop() {}

    function bindForm(form) {
        if (form.dataset.aiProgressBound === '1') return;
        form.dataset.aiProgressBound = '1';
        form.addEventListener('submit', function () {
            var opts = {
                title: form.getAttribute('data-ai-progress-title') || 'AI 正在工作',
                foot: form.getAttribute('data-ai-progress-foot') || '',
            };
            var phasesAttr = form.getAttribute('data-ai-progress-phases');
            if (phasesAttr) {
                try {
                    var parsed = JSON.parse(phasesAttr);
                    if (Array.isArray(parsed) && parsed.length) opts.phases = parsed;
                } catch (_) {}
            }
            startProgress(opts);

            // Disable every submit button in the form so users can't double-fire.
            form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])').forEach(function (btn) {
                btn.disabled = true;
                btn.setAttribute('aria-busy', 'true');
            });
            // Let the form post normally — modal stays until page navigation completes.
        }, false);
    }

    function init() {
        document.querySelectorAll('form[data-ai-progress]').forEach(bindForm);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.moneyTideAiProgress = startProgress;
})();



// Week 8 Day 4: lazy image fade-in observer
if ('IntersectionObserver' in window) {
    var lazyImgObserver = new IntersectionObserver(function(entries) {
        entries.forEach(function(entry) {
            if (entry.isIntersecting) {
                var img = entry.target;
                img.classList.add('is-loaded');
                lazyImgObserver.unobserve(img);
            }
        });
    }, { rootMargin: '200px' });
    document.querySelectorAll('img[loading="lazy"]').forEach(function(img) {
        if (img.complete) {
            img.classList.add('is-loaded');
        } else {
            img.addEventListener('load', function() { img.classList.add('is-loaded'); });
            lazyImgObserver.observe(img);
        }
    });
}

// Sprint 1 D9.1: news fetch button — show spinner on submit (full RSS pull can take ~20s)
document.querySelectorAll('[data-news-fetch]').forEach(function(form) {
    form.addEventListener('submit', function() {
        var btn = form.querySelector('[data-news-fetch-btn]');
        if (!btn) return;
        var label = btn.querySelector('.news-fetch-label');
        var spinner = btn.querySelector('.news-fetch-spinner');
        if (label) label.textContent = btn.getAttribute('data-loading-label') || '抓取中…';
        if (spinner) spinner.hidden = false;
        btn.classList.add('is-loading');
        btn.disabled = true;
        // Re-enable as a safety net if navigation is blocked for any reason.
        setTimeout(function() { btn.disabled = false; }, 60000);
    });
});

// Sprint 1 D9.6: autopilot master toggle — flip in place (AJAX) with animation,
// no page reload. Falls back to the normal form POST if JS is unavailable.
document.querySelectorAll('[data-autopilot-toggle]').forEach(function(btn) {
    btn.addEventListener('click', function(event) {
        event.preventDefault();
        if (btn.dataset.busy === '1') return;
        btn.dataset.busy = '1';
        btn.classList.add('is-switching');
        fetch('/admin/autopilot/toggle', { method: 'POST', headers: { Accept: 'application/json' } })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.dataset.busy = '0';
                btn.classList.remove('is-switching');
                if (!d || !d.ok) return;
                var on = !!d.enabled;
                var master = document.querySelector('[data-autopilot-master]');

                btn.classList.toggle('is-on', on);
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                var lbl = btn.querySelector('.autopilot-toggle-label');
                if (lbl) lbl.textContent = on ? 'ON' : 'OFF';

                if (master) {
                    master.classList.toggle('is-on', on);
                    master.classList.toggle('is-off', !on);
                    master.classList.remove('ap-flash');
                    void master.offsetWidth; // restart animation
                    master.classList.add('ap-flash');
                }
                var t = document.querySelector('[data-ap-title]');
                if (t) t.textContent = d.title;
                var ds = document.querySelector('[data-ap-desc]');
                if (ds) ds.textContent = d.desc;

                var hint = document.querySelector('[data-ap-hint]');
                if (hint) {
                    hint.textContent = d.hint;
                    hint.hidden = false;
                    hint.classList.toggle('ap-hint-on', on);
                    hint.classList.toggle('ap-hint-off', !on);
                    hint.classList.remove('ap-hint-show');
                    void hint.offsetWidth;
                    hint.classList.add('ap-hint-show');
                }
            })
            .catch(function() {
                btn.dataset.busy = '0';
                btn.classList.remove('is-switching');
            });
    });
});

// Day 9·7 — Autonomous engine control room (week9 finale) interactions.
(function () {
    var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Count-up animation for [data-countup] (readiness %, dry-run stage numbers).
    function countUp(el) {
        var target = parseInt(el.getAttribute('data-countup'), 10) || 0;
        if (prefersReduced || target === 0) { el.textContent = String(target); return; }
        var start = null, dur = 900;
        function step(ts) {
            if (start === null) start = ts;
            var p = Math.min((ts - start) / dur, 1);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = String(Math.round(eased * target));
            if (p < 1) requestAnimationFrame(step);
            else el.textContent = String(target);
        }
        requestAnimationFrame(step);
    }
    function runCountUps(scope) {
        (scope || document).querySelectorAll('[data-countup]').forEach(function (el) {
            if (el.dataset.counted === '1') return;
            el.dataset.counted = '1';
            countUp(el);
        });
    }
    // Run when visible (IntersectionObserver) so numbers animate as you scroll in.
    if ('IntersectionObserver' in window && !prefersReduced) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) { countUp(en.target); en.target.dataset.counted = '1'; io.unobserve(en.target); }
            });
        }, { threshold: 0.4 });
        document.querySelectorAll('[data-countup]').forEach(function (el) {
            if (el.dataset.counted !== '1') io.observe(el);
        });
    } else {
        runCountUps(document);
    }

    // Threshold slider: live bubble that tracks the thumb.
    var range = document.querySelector('[data-threshold-range]');
    var bubble = document.querySelector('[data-threshold-bubble]');
    if (range && bubble) {
        var positionBubble = function () {
            var min = parseFloat(range.min) || 50;
            var max = parseFloat(range.max) || 100;
            var val = parseFloat(range.value);
            var pct = (val - min) / (max - min);
            bubble.textContent = String(val);
            // 24px thumb -> offset so the bubble stays over the thumb center.
            var width = range.offsetWidth;
            bubble.style.left = (pct * (width - 24) + 12) + 'px';
        };
        range.addEventListener('input', positionBubble);
        window.addEventListener('resize', positionBubble);
        positionBubble();
    }

    // Scroll a fresh dry-run result into view for the demo.
    var dryrun = document.querySelector('[data-dryrun]');
    if (dryrun && !prefersReduced) {
        dryrun.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
})();

// Day 9 polish — staged pipeline run with a blocking progress modal.
// Splits the long pipeline into short AJAX steps (no host request timeout),
// paces AI calls to dodge free-tier throttling, and shows live progress.
(function () {
    var btn = document.querySelector('[data-run-pipeline]');
    var modal = document.querySelector('[data-run-modal]');
    if (!btn || !modal) return;

    var stepUrl = btn.getAttribute('data-step-url');
    var fill = modal.querySelector('[data-run-fill]');
    var pctEl = modal.querySelector('[data-run-percent]');
    var stepCountEl = modal.querySelector('[data-run-stepcount]');
    var detailEl = modal.querySelector('[data-run-detail]');
    var titleEl = modal.querySelector('[data-run-title]');
    var subEl = modal.querySelector('[data-run-subtitle]');
    var footEl = modal.querySelector('[data-run-foot]');
    var summaryEl = modal.querySelector('[data-run-summary]');
    var closeBtn = modal.querySelector('[data-run-close]');
    var sparkEl = modal.querySelector('[data-run-spark]');

    var total = 0, done = 0, running = false;
    var stages;

    function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
    function setBar() {
        var p = total > 0 ? Math.round(done / total * 100) : 0;
        if (p > 100) p = 100;
        fill.style.width = p + '%';
        pctEl.textContent = p + '%';
        stepCountEl.textContent = '步骤 ' + done + ' / ' + total;
    }
    function stepState(key, state) {
        var li = modal.querySelector('[data-run-step="' + key + '"]');
        if (!li) return;
        li.classList.remove('is-active', 'is-done', 'is-error');
        if (state) li.classList.add('is-' + state);
        var st = li.querySelector('.run-step-state');
        if (st) st.textContent = state === 'done' ? '✓' : (state === 'error' ? '!' : '');
    }
    function detail(msg) { if (detailEl) detailEl.textContent = msg; }

    function post(payload) {
        return fetch(stepUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status + '（主机可能仍限制了该步骤时长）');
            return res.json();
        });
    }

    function run() {
        if (running) return;
        running = true;
        btn.disabled = true;
        stages = { ingest: {}, cluster: { clusters: 0 }, synthesize: { drafts: 0 }, assess: {}, publish: {}, assemble: {} };
        ['ingest', 'cluster', 'synthesize', 'assess', 'publish'].forEach(function (k) { stepState(k, ''); });
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        if (footEl) footEl.hidden = true;
        if (sparkEl) sparkEl.textContent = '🛰';
        if (titleEl) titleEl.textContent = '正在运行流水线…';
        if (subEl) subEl.textContent = '请稍候，分步执行中，请勿关闭本页。';
        var t0 = Date.now();

        (async function () {
            try {
                detail('正在规划…');
                var plan = await post({ op: 'plan' });
                if (!plan.ok) throw new Error(plan.error || '规划失败');
                var cats = plan.categories || [];
                total = 1 + cats.length + 1 + 1;
                done = 0; setBar();

                stepState('ingest', 'active'); detail('抓取新闻素材…');
                var ing = await post({ op: 'ingest' });
                if (!ing.ok) throw new Error(ing.error || '抓取失败');
                stages.ingest = { new_items: ing.count || 0 };
                detail(ing.detail || ''); done++; setBar(); stepState('ingest', 'done');

                stepState('cluster', 'active');
                for (var i = 0; i < cats.length; i++) {
                    detail('聚类：' + cats[i].name + ' …（' + (i + 1) + '/' + cats.length + '）');
                    var cl = await post({ op: 'cluster', slug: cats[i].slug });
                    if (cl.ok) stages.cluster.clusters += (cl.count || 0);
                    detail('聚类 ' + cats[i].name + '：' + (cl.detail || ''));
                    done++; setBar();
                    if (i < cats.length - 1) await sleep(1200);
                }
                stepState('cluster', 'done');

                stepState('synthesize', 'active'); detail('挑选待写稿选题…');
                var tg = await post({ op: 'synth_targets' });
                var ids = (tg && tg.ids) || [];
                total += ids.length; setBar();
                for (var j = 0; j < ids.length; j++) {
                    detail('AI 写稿 ' + (j + 1) + '/' + ids.length + ' …');
                    var sy = await post({ op: 'synthesize', id: ids[j] });
                    if (sy.created) stages.synthesize.drafts++;
                    detail((sy.detail || '') + '（已写 ' + stages.synthesize.drafts + ' 篇）');
                    done++; setBar();
                    if (j < ids.length - 1) await sleep(1500);
                }
                stepState('synthesize', 'done');

                stepState('assess', 'active'); detail('AI 审核闸门…');
                var as = await post({ op: 'assess' });
                stages.assess = { auto: as.auto || 0, review: as.review || 0 };
                detail(as.detail || ''); done++; setBar(); stepState('assess', 'done');

                stepState('publish', 'active'); detail('发布与早报组装…');
                var pb = await post({ op: 'publish' });
                stages.publish = { articles: pb.articles || 0 };
                stages.assemble = { issues: pb.issues || 0 };
                detail(pb.detail || ''); done++; setBar(); stepState('publish', 'done');

                var elapsed = Math.round((Date.now() - t0) / 1000);
                var fin = await post({ op: 'finish', stages: stages, elapsed: elapsed });
                done = total; setBar();
                if (titleEl) titleEl.textContent = '✅ 运行完成';
                if (subEl) subEl.textContent = '本次运行已记录到「运行记录」。';
                if (sparkEl) sparkEl.textContent = '✅';
                if (summaryEl) summaryEl.textContent = (fin.summary || '') + ' · 用时 ' + elapsed + ' 秒';
                if (footEl) footEl.hidden = false;
            } catch (err) {
                if (titleEl) titleEl.textContent = '⚠️ 运行中断';
                if (subEl) subEl.textContent = '某一步出错，已停止。已完成步骤的进度已保存，可关闭后重试或交给 Cron 续跑。';
                detail('错误：' + (err && err.message ? err.message : err));
                if (sparkEl) sparkEl.textContent = '⚠️';
                var active = modal.querySelector('.run-steps .is-active');
                if (active) { active.classList.remove('is-active'); active.classList.add('is-error'); var s = active.querySelector('.run-step-state'); if (s) s.textContent = '!'; }
                if (footEl) footEl.hidden = false;
            } finally {
                running = false;
                btn.disabled = false;
            }
        })();
    }

    btn.addEventListener('click', run);
    if (closeBtn) closeBtn.addEventListener('click', function () {
        modal.hidden = true;
        document.body.style.overflow = '';
        window.location.reload();
    });
})();

// Staged AI assessment runner (review queue): drives "批量审核" and "重新评估"
// one draft per AJAX call so no single request times out (fixes the 503), with a
// blocking, animated progress modal like the pipeline run.
(function () {
    var modal = document.querySelector('[data-assess-modal]');
    var btns = document.querySelectorAll('[data-assess-run]');
    if (!modal || !btns.length) return;

    var fill = modal.querySelector('[data-run-fill]');
    var pctEl = modal.querySelector('[data-run-percent]');
    var stepCountEl = modal.querySelector('[data-run-stepcount]');
    var detailEl = modal.querySelector('[data-run-detail]');
    var titleEl = modal.querySelector('[data-run-title]');
    var subEl = modal.querySelector('[data-run-subtitle]');
    var footEl = modal.querySelector('[data-run-foot]');
    var summaryEl = modal.querySelector('[data-run-summary]');
    var closeBtn = modal.querySelector('[data-run-close]');
    var sparkEl = modal.querySelector('[data-run-spark]');
    var running = false;

    function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
    function post(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status + '（主机可能限制了该步骤时长）');
            return res.json();
        });
    }
    function setBar(done, total) {
        var p = total > 0 ? Math.round(done / total * 100) : 0;
        if (p > 100) p = 100;
        fill.style.width = p + '%';
        pctEl.textContent = p + '%';
        stepCountEl.textContent = '已评估 ' + done + ' / ' + total;
    }

    function run(btn) {
        if (running) return;
        running = true;
        btns.forEach(function (b) { b.disabled = true; });
        var url = btn.getAttribute('data-step-url');
        var mode = btn.getAttribute('data-mode') || 'new';
        var title = btn.getAttribute('data-title') || 'AI 审核中…';
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        if (footEl) footEl.hidden = true;
        if (sparkEl) sparkEl.textContent = '🔍';
        if (titleEl) titleEl.textContent = title;
        if (subEl) subEl.textContent = '正在逐篇调用 AI 事实核查，请勿关闭本页。';
        if (detailEl) detailEl.textContent = '正在规划…';
        setBar(0, 0);
        var auto = 0, review = 0, failed = 0, t0 = Date.now();

        (async function () {
            try {
                var plan = await post(url, { op: 'plan', mode: mode });
                if (!plan.ok) throw new Error(plan.error || '规划失败');
                var ids = plan.ids || [];
                var total = ids.length;
                setBar(0, total);
                if (total === 0) {
                    if (titleEl) titleEl.textContent = '没有需要处理的草稿';
                    if (sparkEl) sparkEl.textContent = '👍';
                    if (subEl) subEl.textContent = ' ';
                    if (detailEl) detailEl.textContent = mode === 'requeue' ? '没有待重新检查的草稿。' : '没有「已起草未审核」的草稿。';
                    if (summaryEl) summaryEl.textContent = '无需处理。';
                    if (footEl) footEl.hidden = false;
                    return;
                }
                for (var i = 0; i < ids.length; i++) {
                    if (detailEl) detailEl.textContent = '评估草稿 #' + ids[i] + ' …（' + (i + 1) + '/' + total + '）';
                    var r;
                    try { r = await post(url, { op: 'assess', id: ids[i] }); }
                    catch (e) { r = { ok: false, detail: e.message }; }
                    if (r.ok) { (r.recommendation === 'auto_approve') ? auto++ : review++; }
                    else { failed++; }
                    if (detailEl) detailEl.textContent = '#' + ids[i] + '：' + (r.detail || '') + ' · 累计 推荐 ' + auto + ' / 需细看 ' + review;
                    setBar(i + 1, total);
                    if (i < ids.length - 1) await sleep(1500);
                }
                var elapsed = Math.round((Date.now() - t0) / 1000);
                if (titleEl) titleEl.textContent = '✅ 评估完成';
                if (subEl) subEl.textContent = '结果已写入审核台。';
                if (sparkEl) sparkEl.textContent = '✅';
                if (summaryEl) summaryEl.textContent = '推荐 ' + auto + ' · 需细看 ' + review + (failed ? (' · 失败 ' + failed) : '') + ' · 用时 ' + elapsed + ' 秒';
                if (footEl) footEl.hidden = false;
            } catch (err) {
                if (titleEl) titleEl.textContent = '⚠️ 评估中断';
                if (subEl) subEl.textContent = '出错已停止，已完成的进度已保存。';
                if (detailEl) detailEl.textContent = '错误：' + (err && err.message ? err.message : err);
                if (sparkEl) sparkEl.textContent = '⚠️';
                if (footEl) footEl.hidden = false;
            } finally {
                running = false;
                btns.forEach(function (b) { b.disabled = false; });
            }
        })();
    }

    btns.forEach(function (btn) { btn.addEventListener('click', function () { run(btn); }); });
    if (closeBtn) closeBtn.addEventListener('click', function () {
        modal.hidden = true;
        document.body.style.overflow = '';
        window.location.reload();
    });
})();

// Staged cluster/synthesis runner (story-clusters): drives "AI 聚类选题" and
// "批量生成草稿" one item per AJAX call (no host 503), with the same blocking,
// animated progress modal.
(function () {
    var modal = document.querySelector('[data-cluster-modal]');
    var btns = document.querySelectorAll('[data-cluster-run]');
    if (!modal || !btns.length) return;

    var fill = modal.querySelector('[data-run-fill]');
    var pctEl = modal.querySelector('[data-run-percent]');
    var stepCountEl = modal.querySelector('[data-run-stepcount]');
    var detailEl = modal.querySelector('[data-run-detail]');
    var titleEl = modal.querySelector('[data-run-title]');
    var subEl = modal.querySelector('[data-run-subtitle]');
    var footEl = modal.querySelector('[data-run-foot]');
    var summaryEl = modal.querySelector('[data-run-summary]');
    var closeBtn = modal.querySelector('[data-run-close]');
    var sparkEl = modal.querySelector('[data-run-spark]');
    var running = false;

    function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
    function post(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status + '（主机可能限制了该步骤时长）');
            return res.json();
        });
    }
    function setBar(done, total) {
        var p = total > 0 ? Math.round(done / total * 100) : 0;
        if (p > 100) p = 100;
        fill.style.width = p + '%';
        pctEl.textContent = p + '%';
        stepCountEl.textContent = done + ' / ' + total;
    }

    function run(btn) {
        if (running) return;
        running = true;
        btns.forEach(function (b) { b.disabled = true; });
        var url = btn.getAttribute('data-step-url');
        var planOp = btn.getAttribute('data-plan-op');
        var stepOp = btn.getAttribute('data-step-op');
        var noun = btn.getAttribute('data-noun') || '项';
        var spark = btn.getAttribute('data-spark') || '⚙️';
        var title = btn.getAttribute('data-title') || '处理中…';
        // Category may come from a sibling <select> (clustering) or a static attr.
        var slug = btn.getAttribute('data-slug') || '';
        var wrap = btn.closest('[data-cluster-wrap]');
        if (wrap) {
            var sel = wrap.querySelector('select[name="category_slug"]');
            if (sel) slug = sel.value;
        }
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        if (footEl) footEl.hidden = true;
        if (sparkEl) sparkEl.textContent = spark;
        if (titleEl) titleEl.textContent = title;
        if (subEl) subEl.textContent = '正在分步调用 AI，请勿关闭本页。';
        if (detailEl) detailEl.textContent = '正在规划…';
        setBar(0, 0);
        var made = 0, fail = 0, t0 = Date.now();

        (async function () {
            try {
                var plan = await post(url, { op: planOp, slug: slug });
                if (!plan.ok) throw new Error(plan.error || '规划失败');
                var items = plan.items || [];
                var total = items.length;
                setBar(0, total);
                if (total === 0) {
                    if (titleEl) titleEl.textContent = '没有需要处理的项目';
                    if (sparkEl) sparkEl.textContent = '👍';
                    if (subEl) subEl.textContent = ' ';
                    if (detailEl) detailEl.textContent = planOp === 'synth_plan' ? '没有「已选用且未生成草稿」的 cluster。先在下面选用一些 cluster。' : '没有可聚类的栏目。';
                    if (summaryEl) summaryEl.textContent = '无需处理。';
                    if (footEl) footEl.hidden = false;
                    return;
                }
                for (var i = 0; i < items.length; i++) {
                    if (detailEl) detailEl.textContent = items[i].label + ' …（' + (i + 1) + '/' + total + '）';
                    var r;
                    try { r = await post(url, { op: stepOp, key: items[i].key }); }
                    catch (e) { r = { ok: false, detail: e.message }; }
                    if (r.ok) { made += (r.count != null ? r.count : (r.created ? 1 : 0)); }
                    else { fail++; }
                    if (detailEl) detailEl.textContent = items[i].label + '：' + (r.detail || '') + ' · 累计 ' + made + ' ' + noun;
                    setBar(i + 1, total);
                    if (i < items.length - 1) await sleep(1500);
                }
                var elapsed = Math.round((Date.now() - t0) / 1000);
                if (titleEl) titleEl.textContent = '✅ 完成';
                if (subEl) subEl.textContent = '结果已保存。';
                if (sparkEl) sparkEl.textContent = '✅';
                if (summaryEl) summaryEl.textContent = '共 ' + made + ' ' + noun + (fail ? (' · 失败 ' + fail) : '') + ' · 用时 ' + elapsed + ' 秒';
                if (footEl) footEl.hidden = false;
            } catch (err) {
                if (titleEl) titleEl.textContent = '⚠️ 中断';
                if (subEl) subEl.textContent = '出错已停止，已完成的进度已保存。';
                if (detailEl) detailEl.textContent = '错误：' + (err && err.message ? err.message : err);
                if (sparkEl) sparkEl.textContent = '⚠️';
                if (footEl) footEl.hidden = false;
            } finally {
                running = false;
                btns.forEach(function (b) { b.disabled = false; });
            }
        })();
    }

    btns.forEach(function (btn) { btn.addEventListener('click', function () { run(btn); }); });
    if (closeBtn) closeBtn.addEventListener('click', function () {
        modal.hidden = true;
        document.body.style.overflow = '';
        window.location.reload();
    });
})();

// Interstitial (house/sponsor) modal: blocking on open, close unlocks after a
// countdown (Android-app style), with a frequency cap.
(function () {
    var box = document.querySelector('[data-interstitial]');
    if (!box) return;
    var delay = parseInt(box.getAttribute('data-delay') || '8', 10);
    if (isNaN(delay) || delay < 0) delay = 8;
    var freq = box.getAttribute('data-freq') || 'session';
    var KEY = 'mtInterstitialSeen';
    var now = Date.now();

    // Frequency cap: 'always' = every open, 'session' = once per tab session,
    // 'daily' = once per 24h.
    try {
        if (freq === 'session' && sessionStorage.getItem(KEY)) return;
        if (freq === 'daily') {
            var last = parseInt(localStorage.getItem(KEY) || '0', 10);
            if (last && (now - last) < 86400000) return;
        }
    } catch (e) { /* storage blocked — just show it */ }

    var timerEl = box.querySelector('[data-interstitial-timer]');
    var closeBtn = box.querySelector('[data-interstitial-close]');
    var remaining = delay;

    function markSeen() {
        try {
            if (freq === 'session') sessionStorage.setItem(KEY, '1');
            else if (freq === 'daily') localStorage.setItem(KEY, String(now));
        } catch (e) {}
    }
    function dismiss() {
        box.hidden = true;
        document.body.style.overflow = '';
        markSeen();
    }

    // Show, lock the page.
    box.hidden = false;
    document.body.style.overflow = 'hidden';

    if (remaining > 0 && timerEl) {
        timerEl.textContent = String(remaining);
        var iv = setInterval(function () {
            remaining--;
            if (remaining > 0) {
                timerEl.textContent = String(remaining);
            } else {
                clearInterval(iv);
                timerEl.hidden = true;
                if (closeBtn) closeBtn.hidden = false;
            }
        }, 1000);
    } else if (closeBtn) {
        if (timerEl) timerEl.hidden = true;
        closeBtn.hidden = false;
    }

    if (closeBtn) closeBtn.addEventListener('click', dismiss);
    // Closing via the CTA also counts as seen.
    var cta = box.querySelector('.interstitial-cta');
    if (cta) cta.addEventListener('click', markSeen);
})();


/* 新移民理财清单: sign-up button state, saved ticks, filter, progress, print */
(() => {
    const signup = document.querySelector('[data-checklist-signup]');
    if (signup) {
        const button = signup.querySelector('button[type="submit"]');
        const label = button.textContent;
        signup.addEventListener('submit', () => {
            button.disabled = true;
            button.textContent = '正在打开…';
        });
        // Coming back with the browser's Back button must not leave it disabled.
        window.addEventListener('pageshow', () => {
            button.disabled = false;
            button.textContent = label;
        });
    }

    const root = document.querySelector('[data-checklist]');
    if (!root) {
        return;
    }
    // Private browsing can block storage; the page should still work without it.
    const store = {
        get(key) { try { return JSON.parse(window.localStorage.getItem(key)); } catch (error) { return null; } },
        set(key, value) { try { window.localStorage.setItem(key, JSON.stringify(value)); } catch (error) { /* not saved */ } },
    };
    if (root.hasAttribute('data-checklist-welcome')) {
        store.set('moneyTideSubscribed', true);
        const clean = new URL(window.location.href);
        clean.searchParams.delete('welcome');
        window.history.replaceState(null, '', clean);
    }

    const boxes = [...root.querySelectorAll('[data-checklist-item]')];
    const filters = [...root.querySelectorAll('[data-checklist-filter]')];
    const count = root.querySelector('[data-checklist-count]');
    const bar = root.querySelector('[data-checklist-bar]');
    const saved = store.get('mtChecklistDone');
    const done = new Set(Array.isArray(saved) ? saved : []);
    boxes.forEach((box) => { box.checked = done.has(box.value); });

    const refresh = () => {
        const shown = boxes.filter((box) => !box.closest('.nc-item').hidden);
        const ticked = shown.filter((box) => box.checked).length;
        count.textContent = ticked === shown.length ? `全部完成，共 ${shown.length} 件` : `已完成 ${ticked} / ${shown.length}`;
        bar.style.transform = `scaleX(${shown.length ? ticked / shown.length : 0})`;
    };
    const applyFilter = (who) => {
        boxes.forEach((box) => {
            const item = box.closest('.nc-item');
            item.hidden = who !== 'all' && !item.dataset.who.split(' ').includes(who);
        });
        root.querySelectorAll('[data-checklist-group]').forEach((group) => {
            group.hidden = !group.querySelector('.nc-item:not([hidden])');
        });
        filters.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.checklistFilter === who)));
        store.set('mtChecklistWho', who);
        refresh();
    };

    boxes.forEach((box) => box.addEventListener('change', () => {
        box.checked ? done.add(box.value) : done.delete(box.value);
        store.set('mtChecklistDone', [...done]);
        refresh();
    }));
    filters.forEach((button) => button.addEventListener('click', () => applyFilter(button.dataset.checklistFilter)));
    root.querySelector('[data-checklist-print]').addEventListener('click', () => window.print());

    const who = store.get('mtChecklistWho');
    applyFilter(filters.some((button) => button.dataset.checklistFilter === who) ? who : 'all');

    // Keep the progress bar just below the sticky site header.
    const header = document.querySelector('.site-header');
    const place = () => root.style.setProperty('--nc-top', `${header && getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0}px`);
    place();
    window.addEventListener('resize', place);
})();

// Admin tables: size the columns to fit their content, and give each value its column
// name, which shows when rows turn into cards on phones and tablets.
document.querySelectorAll('.is-admin-area [class*="-table-head"], .is-admin-area .digest-log thead tr').forEach(function (head) {
    var names = Array.prototype.map.call(head.children, function (cell) { return cell.textContent.trim(); });
    var isTable = head.tagName === 'TR', wide = {}, tagged = {};
    var rows = Array.prototype.filter.call(isTable ? head.closest('table').querySelectorAll('tbody tr') : head.parentElement.children, function (row) {
        return row !== head && row.children.length === names.length;
    });
    rows.forEach(function (row) {
        Array.prototype.slice.call(row.children).forEach(function (cell, i) {
            if (cell.textContent.trim().length > 26 && names[i] !== '操作') { cell.classList.add('is-wide'); wide[i] = true; }
            if (cell.querySelector('mark') && cell.textContent.trim().length > 9) tagged[i] = true;
            if (i === 0 || names[i] === '操作' || !names[i]) return;
            if (/^(MARK|A|BUTTON|CODE)$/.test(cell.tagName)) {
                var box = document.createElement('div');
                row.replaceChild(box, cell);
                box.appendChild(cell);
                cell = box;
            }
            cell.setAttribute('data-col', names[i]);
        });
    });
    if (!isTable && rows.length) {
        head.parentElement.style.setProperty('--cols', names.map(function (name, i) {
            return i === 0 ? 'minmax(0, 2.4fr)' : (wide[i] ? 'minmax(0, 2fr)' : (name === '操作' || tagged[i] ? '140px' : 'minmax(100px, 0.8fr)'));
        }).join(' '));
    }
});

/* Review page: jump to a flagged sentence, protect unsaved edits, show progress while publishing. */
(function () {
    var form = document.querySelector('[data-review-form]');
    if (!form) return;
    var areas = Array.prototype.slice.call(form.querySelectorAll('textarea'));
    function locate(text) {
        text = (text || '').trim();
        // The check sometimes shortens a sentence, so fall back to its first part.
        var tries = [text, text.split(/[，。；：,;…]/)[0]].filter(function (t) { return t.length > 1; });
        for (var t = 0; t < tries.length; t++) {
            for (var i = 0; i < areas.length; i++) {
                var at = areas[i].value.indexOf(tries[t]);
                if (at >= 0) return { area: areas[i], at: at, length: tries[t].length };
            }
        }
        return null;
    }
    document.querySelectorAll('[data-find]').forEach(function (button) {
        if (!locate(button.getAttribute('data-find'))) { button.hidden = true; return; }
        button.addEventListener('click', function () {
            var hit = locate(button.getAttribute('data-find'));
            if (!hit) { button.textContent = '已改掉'; return; }
            var a = hit.area;
            a.focus({ preventScroll: true });
            a.setSelectionRange(hit.at, hit.at + hit.length);
            a.scrollTop = Math.max(0, a.scrollHeight * (hit.at / Math.max(1, a.value.length)) - a.clientHeight / 2);
            a.scrollIntoView({ block: 'center', behavior: document.documentElement.classList.contains('calm') ? 'auto' : 'smooth' });
        });
    });
    var start = areas.map(function (a) { return a.value; }).join('\u0000'), leaving = false;
    window.addEventListener('beforeunload', function (event) {
        if (!leaving && areas.map(function (a) { return a.value; }).join('\u0000') !== start) { event.preventDefault(); event.returnValue = ''; }
    });
    // 利好 / 利空: fill in what the AI left out, never over the editor's own choice.
    var signalBox = form.querySelector('.review-signal'), note = form.querySelector('[data-signal-note]'), reason = form.querySelector('#f-signal_reason');
    var chosen = function () { return form.querySelector('[name="market_signal"]:checked'); };
    var pickedByHand = false, reasonFor = chosen();
    function fillSignal() {
        signalBox.classList.add('is-filling');
        note.textContent = 'AI 正在填写…';
        var quota = false;
        fetch(signalBox.getAttribute('data-signal-url'), { method: 'POST', credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (data) {
            quota = data.quota;
            var radio = data.signal && form.querySelector('[name="market_signal"][value="' + data.signal + '"]');
            if (radio && !pickedByHand) radio.checked = true;
            if (data.reason && !reason.value.trim() && chosen() === radio) {
                reason.defaultValue = reason.value = data.reason;
                reasonFor = radio;
                reason.classList.add('just-filled');
                start = areas.map(function (a) { return a.defaultValue; }).join('\u0000');
            }
            if (pickedByHand && chosen() !== radio) {
                note.textContent = reason.value.trim() ? '已保留你的选择。' : '已保留你的选择。点「保存改动」，AI 会按它写理由。';
                return;
            }
            if (!chosen() || !reason.value.trim()) throw new Error('empty');
            note.textContent = '已填好，请核对，可以改。';
        }).catch(function () {
            if (quota) { note.textContent = '今天的 AI 额度用完了，请自己填。'; return; }
            note.textContent = 'AI 这次没填好，可以自己填，或 ';
            var again = document.createElement('button');
            again.type = 'button'; again.className = 'find-in-text'; again.textContent = '再试一次';
            again.addEventListener('click', fillSignal);
            note.appendChild(again);
        }).then(function () { signalBox.classList.remove('is-filling'); });
    }
    if (signalBox && note && reason) {
        signalBox.addEventListener('change', function () {
            pickedByHand = true;
            var now = chosen();
            note.textContent = reasonFor && now !== reasonFor && reason.value.trim() && reason.value === reason.defaultValue
                ? '下面的理由是按「' + reasonFor.parentNode.textContent.trim() + '」写的，记得一起改。' : '';
        });
        if (signalBox.hasAttribute('data-signal-url')) fillSignal();
    }
    document.addEventListener('submit', function (event) {
        leaving = true;
        var button = event.submitter;
        if (event.target === form && button) {
            button.setAttribute('aria-busy', 'true');
            button.textContent = button.value === 'publish' ? '正在发布，约半分钟…' : '正在保存…';
        }
    });
    window.addEventListener('pageshow', function (event) { if (event.persisted) location.reload(); });
})();

// Taking content down waits for Telegram and X: show it is working and send the form once.
(() => {
    const form = document.querySelector('.td-form');
    const button = form && form.querySelector('[data-td-go]');
    if (!button) {
        return;
    }
    form.addEventListener('submit', (event) => {
        if (button.hasAttribute('aria-busy')) {
            event.preventDefault();
            return;
        }
        button.setAttribute('aria-busy', 'true');
        button.textContent = '正在撤下…';
    });
    window.addEventListener('pageshow', () => {
        button.removeAttribute('aria-busy');
        button.textContent = '撤下';
    });
})();

// 小红书 file page: openings to pick, the note or the article's own text, checks while typing,
// and unsent edits kept in this browser.
(function () {
    var form = document.querySelector('[data-xhs-form]');
    if (!form) return;
    var one = function (name) { return document.querySelector('[data-xhs-' + name + ']'); };
    var fields = ['title', 'intro', 'text', 'tags'].map(function (name) { return form.elements[name]; });
    var original = fields.map(function (f) { return f.value; });
    var key = 'mtXhs_' + form.getAttribute('data-xhs-form');
    var checks = JSON.parse(form.getAttribute('data-checks')).map(function (c) { return { find: new RegExp(c.find, 'gu'), level: c.level, text: c.text }; });
    var blank = checks[0].find;
    var prepared = JSON.parse(form.getAttribute('data-prepared'));
    var note = prepared.note, flags = prepared.flags; // flags: null = not checked against the rules yet
    var texts = { article: original[2], note: note && note.text || '' }, version = 'article';
    var list = one('flags'), ok = one('ok'), count = one('count'), openings = one('openings'), reviewButton = one('review');

    function show(field, at, length) {
        field.focus();
        field.setSelectionRange(at, at + length);
        field.scrollTop = Math.max(0, field.value.slice(0, at).length / Math.max(1, field.value.length) * field.scrollHeight - field.clientHeight / 2);
    }
    function firstBlank() {
        for (var i = 0; i < fields.length; i++) {
            blank.lastIndex = 0;
            var hit = blank.exec(fields[i].value);
            blank.lastIndex = 0;
            if (hit) return { field: fields[i], at: hit.index, length: hit[0].length };
        }
        return null;
    }
    function addFlag(level, title, why, goText, go) {
        var li = document.createElement('li'), badge = document.createElement('span'), box = document.createElement('span'), name = document.createElement('strong'), small = document.createElement('small'), button = document.createElement('button');
        li.className = 'review-flag sev-' + level;
        badge.className = 'review-flag-badge'; badge.textContent = level === 'high' ? '请改掉' : '看一下';
        box.className = 'review-flag-text'; name.textContent = title; small.textContent = why;
        button.type = 'button'; button.className = 'find-in-text'; button.textContent = goText;
        button.addEventListener('click', go);
        box.append(name, small, button); li.append(badge, box); list.append(li);
    }
    function check() {
        var cut = form.querySelector('[data-xhs-cut]');
        if (cut) cut.hidden = fields[0].value !== fields[0].defaultValue;
        count.textContent = Array.from(fields[0].value).length;
        list.textContent = '';
        var seen = {};
        checks.forEach(function (c) {
            fields.forEach(function (f) {
                Array.from(f.value.matchAll(c.find)).forEach(function (hit) {
                    if (seen[hit[0]]) return;
                    seen[hit[0]] = true;
                    addFlag(c.level, hit[0], c.text, '在稿件里找到它', function () { show(f, hit.index, hit[0].length); });
                });
            });
        });
        (flags || []).forEach(function (flag) { // gone as soon as the words are changed
            var f = fields.filter(function (x) { return x.value.indexOf(flag.quote) >= 0; })[0];
            if (f && !seen[flag.quote]) addFlag(flag.level, flag.quote, flag.why, '在稿件里找到它', function () { show(f, f.value.indexOf(flag.quote), flag.quote.length); });
        });
        if (!fields[1].value.trim()) addFlag('medium', '还没写开场白', '整篇都是 AI 写的，容易被限流。选一个开场白，改成你自己的话。', '去写开场白', function () { fields[1].focus(); });
        var n = list.children.length;
        ok.textContent = n ? '有 ' + n + ' 处要看。' : flags ? '已对照小红书规则，没有发现问题。发布前自己再读一遍。' : '没有发现网址、引流或荐股的说法。';
    }
    var saveTimer;
    // Did the editor change anything, or is this still the AI's own text?
    function touched() {
        return !!(note && note.edited) || fields[2].value !== (version === 'note' && note ? note.text : original[2]) || !!fields[1].value.trim() || fields[0].value !== original[0];
    }
    function keep() {
        texts[version] = fields[2].value;
        try { localStorage.setItem(key, JSON.stringify({ original: original, now: fields.map(function (f) { return f.value; }), version: version, texts: texts, stamp: note && note.stamp || '', mine: touched() || fields[3].value !== original[3] })); } catch (e) { /* storage off */ }
        clearTimeout(saveTimer);
        saveTimer = version === 'note' && note ? setTimeout(save, 1200) : 0;
    }
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden' && (saveTimer || timer)) { clearTimeout(timer); keep(); clearTimeout(saveTimer); save(); }
    });
    // On the site too, so the same text is there in any browser.
    function save() {
        saveTimer = 0;
        if (version !== 'note' || !note) return;
        // Untouched AI text stays the AI's, so the hourly job may still improve it.
        if (!touched()) return;
        ask('save', { title: fields[0].value, intro: fields[1].value, text: fields[2].value }).then(function (r) {
            if (!r.ok) return;
            note.stamp = r.stamp;
            note.edited = true;
            try { var k = JSON.parse(localStorage.getItem(key)); k.stamp = r.stamp; localStorage.setItem(key, JSON.stringify(k)); } catch (e) { /* storage off */ }
            one('saved').textContent = '已自动保存';
        }).catch(function () { /* still in this browser */ });
    }
    var timer;
    form.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { timer = 0; check(); keep(); }, 250);
    });
    function put(field, value) {
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // Which text: the note, or the article as published. Each keeps its own edits.
    function versions(message) {
        document.querySelectorAll('[data-xhs-version]').forEach(function (b) {
            var name = b.getAttribute('data-xhs-version');
            b.setAttribute('aria-pressed', String(name === version));
            b.disabled = name === 'note' && !texts.note;
        });
        if (message !== undefined) one('version-note').textContent = message;
    }
    function use(name) {
        texts[version] = fields[2].value;
        version = name;
        fields[2].value = texts[name];
        versions();
        check();
    }
    document.querySelectorAll('[data-xhs-version]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.getAttribute('data-xhs-version') === version) return;
            use(b.getAttribute('data-xhs-version'));
            keep();
        });
    });

    // Openings: a tap fills the box and selects the part only the editor can write.
    var labels = ['提醒一句', '问一个问题', '讲你的经历'];
    function drawOpenings(items) {
        openings.textContent = '';
        (items || []).forEach(function (text, i) {
            var b = document.createElement('button'), tag = document.createElement('small'), body = document.createElement('span');
            blank.lastIndex = 0;
            tag.textContent = blank.test(text) ? labels[2] : labels[Math.min(i, 1)];
            blank.lastIndex = 0;
            text.split(/(【你[^】]*】)/u).forEach(function (part, j) {
                var piece = document.createElement(j % 2 ? 'mark' : 'span');
                piece.textContent = part;
                body.append(piece);
            });
            b.type = 'button'; b.className = 'xhs-opening'; b.style.animationDelay = i * 70 + 'ms';
            b.setAttribute('aria-pressed', String(fields[1].value.trim() === text));
            b.append(tag, body);
            b.addEventListener('click', function () {
                var before = fields[1].value;
                put(fields[1], text);
                openings.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
                var gap = firstBlank();
                if (gap && gap.field === fields[1]) show(fields[1], gap.at, gap.length); else fields[1].focus();
                if (before.trim() && items.indexOf(before.trim()) < 0) undo(before); else say('已填好，改成你自己的话。');
            });
            openings.append(b);
        });
    }
    function say(text) { one('write-note').textContent = text; }
    function undo(before) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'link-button'; b.textContent = '换回我写的';
        b.addEventListener('click', function () { put(fields[1], before); say('已换回。'); });
        say('已填好。');
        one('write-note').append(' ', b);
    }
    function drawTitles(titles) {
        form.querySelectorAll('[data-xhs-idea]').forEach(function (b) { b.remove(); });
        (titles || []).forEach(function (title) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'xhs-idea'; b.setAttribute('data-xhs-idea', ''); b.textContent = title;
            b.addEventListener('click', function () { put(fields[0], title); fields[0].focus(); });
            one('idea-note').after(b);
        });
    }

    function ask(op, data) {
        return fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, keepalive: op === 'save', body: new URLSearchParams(Object.assign({ op: op }, data || {})) }).then(function (r) { return r.json(); });
    }
    function busy(on) {
        [one('more'), one('rewrite'), reviewButton].forEach(function (b) { b.disabled = on; });
        openings.classList.toggle('is-waiting', on && !openings.querySelector('.xhs-opening'));
    }
    function takeNote(fresh, replace) {
        var before = fields[2].value, edited = version === 'note' && note && (note.edited || before !== note.text);
        var untouched = (replace && version === 'note') || (version === 'note' ? fields[2].value === (note && note.text) : fields[2].value === original[2]);
        note = fresh.note; flags = fresh.flags;
        if (!note) return;
        drawOpenings(note.openings);
        if (note.titles.length) { drawTitles(note.titles); one('idea-note').textContent = '点一个就会填进标题，还可以再改：'; }
        if (!note.text) { versions('笔记版没有通过检查（' + note.why + '），先用原文，或者点「重写笔记版」。'); return; }
        if (untouched) {
            if (version === 'article') texts.article = before;
            version = 'note';
            fields[2].value = texts.note = note.text;
        } else if (version === 'article') {
            texts.note = note.text; // offered, never swapped over the editor's own work
        }
        versions(untouched ? '' : version === 'article' ? '笔记版写好了，点「笔记版」就能看。你改过的正文没有动。' : '');
        check();
        keep();
        if (replace && edited) {
            var back = document.createElement('button');
            back.type = 'button'; back.className = 'link-button'; back.textContent = '换回我改过的';
            back.addEventListener('click', function () { put(fields[2], before); one('version-note').textContent = '已换回。'; });
            one('version-note').textContent = '已重写。';
            one('version-note').append(' ', back);
        }
    }
    function finish(promise, waiting, fail) {
        say(waiting); busy(true);
        return promise.catch(function () { return { ok: false, message: fail || '没有连上 AI，请再试一次。' }; }).then(function (r) { busy(false); return r; });
    }
    function prepare(op) {
        return finish(ask(op), op === 'rewrite' ? '正在重写，大约半分钟…' : '正在准备开场白和笔记版，大约半分钟…').then(function (r) {
            if (r.ok && r.note) takeNote(r, op === 'rewrite');
            say(r.ok ? '' : r.message);
            if (r.ok && !r.flags) review(true);
        });
    }
    // The stored check covers the note as written; after edits, the editor's own text is sent.
    function review(stored) {
        reviewButton.textContent = '正在对照…';
        return finish(stored ? ask('prepare') : ask('review', { title: fields[0].value, intro: fields[1].value, text: fields[2].value }), stored ? '正在对照小红书规则…' : '').then(function (r) {
            reviewButton.textContent = '改完了，重新对照规则';
            say(stored && !r.ok ? r.message : '');
            if (r.ok) { flags = r.flags; check(); } else if (!stored) ok.textContent = r.message;
        });
    }
    one('rewrite').addEventListener('click', function () {
        prepare('rewrite');
    });
    reviewButton.addEventListener('click', function () { review(false); });
    one('more').addEventListener('click', function () {
        finish(ask('openings', { title: fields[0].value, text: fields[2].value }), '正在想，大约十几秒…').then(function (r) {
            say(r.ok ? '' : r.message);
            if (r.ok) drawOpenings(r.openings);
        });
    });
    var ideas = one('ideas');
    ideas.addEventListener('click', function () {
        ideas.disabled = true;
        one('idea-note').textContent = 'AI 正在想，大约十几秒…';
        ask('titles').then(function (r) {
            one('idea-note').textContent = r.ok ? '点一个就会填进标题，还可以再改：' : r.message;
            if (r.ok) drawTitles(r.titles);
        }).catch(function () { one('idea-note').textContent = '没有连上 AI，请再试一次。'; })
            .then(function () { ideas.disabled = false; });
    });

    form.addEventListener('submit', function (event) {
        var gap = firstBlank();
        if (!gap) return;
        event.preventDefault();
        say('先把【你……】换成你自己的经历，或者删掉那句，再下载。');
        show(gap.field, gap.at, gap.length);
    });
    document.querySelectorAll('[data-xhs-copy]').forEach(function (button) {
        var label = button.textContent;
        button.addEventListener('click', function () {
            var field = document.getElementById(button.getAttribute('data-xhs-copy'));
            var text = field.name !== 'tags' ? field.value.trim() : field.value.trim().split(/[\s,，、#＃]+/).filter(Boolean).map(function (t) { return '#' + t; }).join(' ');
            var done = function () { button.textContent = '已复制'; setTimeout(function () { button.textContent = label; }, 1600); };
            navigator.clipboard && navigator.clipboard.writeText ? navigator.clipboard.writeText(text).then(done, function () { show(field, 0, field.value.length); }) : show(field, 0, field.value.length);
        });
    });

    // Start: the note first, unless the editor already changed something here.
    var message, older;
    try {
        var kept = JSON.parse(localStorage.getItem(key) || 'null');
        if (note && note.edited && (!kept || kept.stamp !== note.stamp)) {
            // Saved on the site after this browser's copy: that one counts. Own opening and topics stay if it has none.
            var mine = kept && kept.now[2];
            version = 'note';
            fields[0].value = note.title || fields[0].value;
            fields[1].value = note.intro || (kept ? kept.now[1] : '');
            fields[2].value = note.text;
            if (kept) fields[3].value = kept.now[3];
            if (mine && mine !== note.text && mine !== original[2]) older = mine;
            if (prepared.stale) message = '文章在你修改之后有变动，请再核对一遍。';
        } else if (kept && kept.mine !== false && kept.now.join('\n') !== kept.original.join('\n')) {
            fields.forEach(function (f, i) { f.value = kept.now[i]; });
            version = kept.version || 'article';
            if (kept.texts && kept.texts.note) texts.note = kept.texts.note;
            if (kept.original.join('\n') !== original.join('\n')) message = '文章在你修改之后有变动，请再核对一遍。';
            else if (version === 'article' && kept.now[2] !== kept.original[2] && texts.note) message = '这里是你上次改的正文。笔记版写好了，点「笔记版」可以看。';
            else if (!kept.version && kept.now[2] === kept.original[2] && texts.note) { version = 'note'; fields[2].value = texts.note; }
        } else if (texts.note) {
            version = 'note';
            fields[2].value = texts.note;
        }
    } catch (e) { /* storage off */ }
    if (note) {
        drawOpenings(note.openings);
        if (note.titles.length) { drawTitles(note.titles); one('idea-note').textContent = '点一个就会填进标题，还可以再改：'; }
        if (!note.text) message = '笔记版没有通过检查（' + note.why + '），先用原文，或者点「重写笔记版」。';
    }
    versions(message);
    if (older) {
        var back = document.createElement('button');
        back.type = 'button'; back.className = 'link-button'; back.textContent = '换回这个浏览器里的旧正文';
        back.addEventListener('click', function () { put(fields[2], older); one('version-note').textContent = '已换回。'; });
        one('version-note').textContent = '已换成最新保存的正文。';
        one('version-note').append(' ', back);
    }
    check();
    if (!prepared.posted && !note) prepare('prepare');
    else if (!prepared.posted && !flags) review(true);
})();

// Dashboard AI bar: show the model in use as it changes.
(function () {
    if (!document.querySelector('[data-ai-engine]')) return;
    window.setInterval(function () {
        var bar = document.querySelector('[data-ai-engine]');
        if (document.hidden || !bar) return;
        fetch(bar.dataset.aiEngine, { headers: { Accept: 'text/html' } }).then(function (response) {
            return response.ok && !response.redirected ? response.text() : '';
        }).then(function (html) {
            var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-ai-engine]');
            if (!fresh || fresh.textContent === bar.textContent) return;
            fresh.classList.add('is-changed');
            bar.replaceWith(fresh);
        }).catch(function () { /* try again next minute */ });
    }, 60000);
})();

// 修改密码: tick the rules while typing, and show or hide the text.
(() => {
    const form = document.querySelector('[data-password-form]');
    if (!form) return;
    const { current, new: next, repeat } = form.elements;
    const rule = (name, met) => form.querySelector(`[data-rule="${name}"]`).classList.toggle('is-met', met);
    const check = () => {
        rule('length', [...next.value].length >= Number(form.dataset.min));
        rule('different', next.value !== '' && current.value !== '' && next.value !== current.value);
        rule('same', next.value !== '' && next.value === repeat.value);
    };
    form.addEventListener('input', check);
    form.querySelector('[data-password-show]').addEventListener('change', (event) => {
        [current, next, repeat].forEach((input) => { input.type = event.target.checked ? 'text' : 'password'; });
    });
    check();
})();

// 请人代审: the invitation letter is written in place, and slow buttons say what they are doing.
(() => {
    document.querySelectorAll('[data-busy-form]').forEach((form) => form.addEventListener('submit', () => {
        const button = form.querySelector('[data-busy]');
        button.setAttribute('aria-busy', 'true');
        button.textContent = button.dataset.busy;
    }));
    document.querySelectorAll('[data-open]').forEach((link) => link.addEventListener('click', () => { document.querySelector(link.dataset.open).open = true; }));

    const plan = document.querySelector('[data-plan-form]');
    if (plan) {
        const until = plan.querySelector('[data-plan-to]');
        const sync = () => { until.hidden = plan.elements.days.value !== '0'; until.querySelector('input').required = !until.hidden; };
        plan.addEventListener('change', sync);
        sync();
    }

    const form = document.querySelector('[data-invite-form]');
    if (!form) return;
    const letter = form.querySelector('[data-letter]');
    const send = form.querySelector('[data-send]');
    const write = form.querySelector('[data-write]');
    const note = form.querySelector('[data-write-note]');
    const fields = ['subject', 'zh', 'en'].map((name) => form.elements[name]);
    const picked = (name) => [...form.querySelectorAll(`[name="${name}[]"]:checked`)];
    let writtenFor = '';
    let sending = false;
    const count = () => {
        const people = picked('people').length;
        const items = picked('items').length;
        send.querySelector('[data-send-count]').textContent = people && items ? `发给 ${people} 个人，请他们看 ${items} 篇。` : (people ? '请至少选一篇稿件。' : '请至少选一个人。');
        send.querySelector('button').disabled = !people || !items;
        if (writtenFor && writtenFor !== picked('items').map((i) => i.value).join()) note.textContent = '稿件换过了，可以重新写一封。';
    };
    form.addEventListener('change', count);
    count();
    form.addEventListener('submit', async (event) => {
        if (event.submitter !== write) {
            if (sending) { event.preventDefault(); return; }
            sending = true;
            event.submitter.setAttribute('aria-busy', 'true');
            event.submitter.textContent = event.submitter.dataset.busy;
            return;
        }
        event.preventDefault();
        if (!picked('items').length) { note.textContent = '请先选稿件。'; return; }
        if (write.getAttribute('aria-busy') === 'true') return;
        write.setAttribute('aria-busy', 'true');
        write.textContent = '正在写…';
        note.textContent = 'AI 正在读这几篇稿件，大约 10 到 30 秒。';
        letter.hidden = false;
        letter.classList.add('is-writing');
        try {
            const body = new URLSearchParams(new FormData(form));
            const result = await (await fetch(form.dataset.letterUrl, { method: 'POST', body })).json();
            if (!result.ok) throw new Error('empty');
            fields.forEach((field) => { field.value = result[field.name]; });
            writtenFor = picked('items').map((i) => i.value).join();
            note.textContent = result.ai ? '写好了。请看一遍，可以直接改。' : 'AI 现在没空，先放了一封通用的信，可以直接改。';
            send.hidden = false;
            count();
        } catch (e) {
            note.textContent = '没有写成，请再点一次。';
            if (!fields[1].value) letter.hidden = true;
        }
        letter.classList.remove('is-writing');
        write.removeAttribute('aria-busy');
        write.textContent = '重新写一封';
        write.classList.add('button-ghost');
    });
    window.addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });
})();

// 自动发布: the switch slides in place, the countdown runs, and a rehearsal shows each check as it happens.
(() => {
    const panel = document.querySelector('[data-auto]');
    if (!panel) return;
    const form = panel.querySelector('.ap-switch');
    const body = panel.querySelector('[data-auto-body]');
    const ask = {
        semi: { title: '打开半自动', message: '24 小时没有人发布时，由系统接手？', sub: '它会核查最近 24 小时的新稿，去掉重复的，把通过的一次公开，同时发到已接通的频道。这些文章没有人读过。你或代审人发布任何一篇，就重新计时。', confirmLabel: '打开半自动' },
        full: { title: '打开全自动', message: '以后的新稿不经过你，直接发布？', sub: '每篇会先核查事实、去掉重复，通过后马上公开，同时发到已接通的频道。AI 核查也会漏掉错误。这些文章没有「人工审核」标记，也不会出现在谷歌搜索里。', confirmLabel: '打开全自动' },
    };
    const show = (mode) => {
        panel.dataset.mode = mode;
        form.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.value === mode)));
    };
    const post = async (data) => {
        const reply = await fetch(form.getAttribute('action'), { method: 'POST', body: new URLSearchParams(data) });
        if (!reply.ok) throw new Error(reply.status);
        return reply.json();
    };
    // The free AI is sometimes busy for a moment: ask once more before giving up.
    const attempt = async (id) => {
        const ask = (quick) => post({ action: 'auto-try', id, quick }).catch(() => ({ ok: false, message: '网络中断，这篇没有查完。' }));
        const first = await ask('0');
        return first.ok || first.retry === false ? first : ask('1');
    };
    const say = (text) => {
        const line = document.createElement('p');
        line.className = 'ap-warn';
        line.textContent = text;
        body.querySelector('.ap-now').append(line);
    };

    const tick = () => {
        const due = panel.querySelector('[data-ap-due]');
        if (!due) return;
        const minutes = Math.floor((due.dataset.apDue * 1000 - Date.now()) / 60000);
        if (minutes > 0) due.textContent = minutes >= 60 ? `${Math.floor(minutes / 60)} 小时 ${minutes % 60} 分钟` : `${minutes} 分钟`;
    };
    tick();
    setInterval(tick, 20000);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const mode = event.submitter?.value;
        const before = panel.dataset.mode;
        if (!mode || mode === before || panel.classList.contains('is-saving')) return;
        if (ask[mode] && !(await window.moneyTideConfirm(ask[mode]))) return;
        show(mode);
        panel.classList.add('is-saving');
        try {
            const reply = await post({ action: 'auto-mode', mode, ajax: '1' });
            show(reply.mode);
            body.innerHTML = reply.html;
            body.classList.remove('is-new');
            void body.offsetWidth;
            body.classList.add('is-new');
            tick();
            if (!reply.ok) say(reply.message);
        } catch (e) {
            show(before);
            say('没有保存，请检查网络后再试一次。');
        }
        panel.classList.remove('is-saving');
    });

    const trial = panel.querySelector('[data-auto-try]');
    if (!trial) return;
    const button = trial.querySelector('button');
    const note = trial.querySelector('span');
    const list = trial.querySelector('ol');
    const mark = (item, state, sign, text) => {
        item.className = `is-${state}`;
        item.querySelector('b').textContent = sign;
        item.querySelector('small').textContent = text;
    };
    button.addEventListener('click', async () => {
        button.disabled = true;
        list.hidden = true;
        list.textContent = '';
        note.textContent = '正在和最近的文章比对，约 20 秒…';
        try {
            const start = await attempt(0);
            if (!start.ok) { note.textContent = start.message; button.disabled = false; return; }
            const items = start.drafts.map((draft, i) => {
                const item = document.createElement('li');
                item.style.setProperty('--i', i);
                item.innerHTML = '<b aria-hidden="true"></b><a></a><small>等待核查</small>';
                item.querySelector('a').textContent = draft.title;
                item.querySelector('a').href = draft.url;
                list.append(item);
                return item;
            });
            list.hidden = false;
            let passed = 0;
            for (const [i, draft] of start.drafts.entries()) {
                if (draft.same) { mark(items[i], 'same', '=', `重复，不会发布。和「${draft.same}」讲的是同一件事。`); continue; }
                mark(items[i], 'busy', '', '正在对照原始报道…');
                note.textContent = `正在核查第 ${i + 1} 篇，共 ${start.drafts.length} 篇…`;
                const result = await attempt(draft.id);
                if (!result.ok) mark(items[i], 'same', '?', result.message);
                else if (result.result === 'ok') { passed++; mark(items[i], 'ok', '✓', '通过，可以自动发布。'); }
                else mark(items[i], 'held', '!', `没通过：${result.reason}`);
            }
            note.textContent = `查完了：${start.drafts.length} 篇里有 ${passed} 篇能通过。什么都没有发布。`;
        } catch (e) {
            note.textContent = '没有查完，请过几分钟再试。';
        }
        button.disabled = false;
    });
})();
