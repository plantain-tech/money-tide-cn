<?php
$pageTitle = $pageTitle ?? ($site['name'] ?? '钱潮 Money Tide');
$pageDescription = $pageDescription ?? ($site['description'] ?? '');
$canonicalPath = $canonicalPath ?? trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/', '/');
$canonicalUrl = $canonicalUrl ?? canonical_url($canonicalPath);
$ogType = $ogType ?? 'website';
$ogImage = $ogImage ?? default_og_image();
$schema = $schema ?? [
    '@context' => 'https://schema.org',
    '@type' => 'NewsMediaOrganization',
    'name' => 'Money Tide',
    'alternateName' => '钱潮',
    'url' => canonical_url(),
    'inLanguage' => 'zh-CN',
];
$privatePage = !empty($privatePage); // the address is a secret link: tell no third party about it
$gaMeasurementId = $privatePage ? '' : (string) app_config('analytics.ga_measurement_id', '');
$plausibleDomain = $privatePage ? '' : (string) app_config('analytics.plausible_domain', '');
$currentPath = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/', '/');
// Cache-busting version strings — update automatically when files change on disk.
$cssVersion = @filemtime(APP_BASE_PATH . '/public/assets/css/app.css') ?: '1';
$jsVersion  = @filemtime(APP_BASE_PATH . '/public/assets/js/app.js')  ?: '1';
$isAdminArea = strpos($currentPath, 'admin') === 0;
$publicVersion = static fn (string $file): string => (string) (@filemtime(APP_BASE_PATH . '/public/assets/' . $file) ?: '1');
[$channels, $lifeChannels] = split_channels($categories ?? get_categories());
$readerNow = !$isAdminArea && function_exists('reader_session') ? reader_session() : null;
$isActive = static fn (string $path): string => $currentPath === $path || ($path !== '' && strpos($currentPath, $path . '/') === 0) ? ' class="on" aria-current="page"' : '';
?>
<!doctype html>
<html lang="<?= e($htmlLang ?? 'zh-CN') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <link rel="icon" type="image/png" href="<?= e(asset('img/brand-mark.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('img/brand-mark.png')) ?>">
    <?php if (!empty($noindex)): // not reviewed by a person: readers can open it, search engines should not list it ?><meta name="robots" content="noindex, follow"><?php endif; ?>
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <link rel="alternate" type="application/rss+xml" title="钱潮 Money Tide 最新文章" href="<?= e(canonical_url('feed/all.xml')) ?>">
    <?php if (!empty($category['slug'])): ?>
        <link rel="alternate" type="application/rss+xml" title="钱潮 <?= e((string) $category['name']) ?> RSS" href="<?= e(canonical_url('feed/category/' . $category['slug'] . '.xml')) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="钱潮 Money Tide">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <?php $ogIsDefault = str_contains((string) $ogImage, 'og-money-tide.png'); ?>
    <?php if ($ogIsDefault): ?>
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:type" content="image/png">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($pageDescription) ?>">
    <meta name="twitter:image" content="<?= e($ogImage) ?>">
    <meta name="theme-color" content="<?= $isAdminArea ? '#dcff00' : '#f0f0f4' ?>">
    <?php if ($gaMeasurementId !== ''): ?>
        <link rel="dns-prefetch" href="https://www.googletagmanager.com">
        <link rel="preconnect" href="https://www.googletagmanager.com">
    <?php endif; ?>
    <?php if ($plausibleDomain !== ''): ?>
        <link rel="dns-prefetch" href="https://plausible.io">
    <?php endif; ?>
    <script>if (/\b(smart-?tv|googletv|appletv|hbbtv|web0s|webos|bravia|aft[a-z]+|crkey|viera|roku)\b|tizen.*tv|android tv/i.test(navigator.userAgent)) { document.documentElement.classList.add('tv'); }</script>
    <?php if ($isAdminArea): ?>
        <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=<?= $cssVersion ?>">
    <?php else: // The public site has its own stylesheet; app.css is admin only. ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <?php /* Fonts load in the background: a slow or blocked font server must never hold up the page. */ ?>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&family=Noto+Serif+SC:wght@700;800&display=swap" media="print" onload="this.media='all'">
        <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&family=Noto+Serif+SC:wght@700;800&display=swap"></noscript>
        <link rel="stylesheet" href="<?= e(asset('css/public.css')) ?>?v=<?= e($publicVersion('css/public.css')) ?>">
        <script>
            // Cards fade in only while public.js is running; if it never loads, show them anyway.
            document.documentElement.classList.add('js');
            // Calm = only soft fades. Follows the device's reduced-motion setting until the reader uses the switch in the footer.
            (function () {
                var kept = null;
                try { kept = localStorage.getItem('mt_motion'); } catch (e) { /* storage is off */ }
                if (kept ? kept === 'off' : matchMedia('(prefers-reduced-motion:reduce)').matches) { document.documentElement.classList.add('calm'); }
            })();
            setTimeout(function () { if (!window.mtReady) { document.documentElement.classList.remove('js'); } }, 3000);
        </script>
    <?php endif; ?>
    <script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
    <?php if (!$isAdminArea && adsense_enabled()): // the tag only shows Google who owns the site; it places no ads ?>
        <meta name="google-adsense-account" content="<?= e(monetize_config()['adsense_client']) ?>">
        <?= adsense_page_allowed($currentPath, !empty($noindex)) ? adsense_head_script() : '' ?>
    <?php endif; ?>
    <?php if ($plausibleDomain !== ''): ?>
        <script defer data-domain="<?= e($plausibleDomain) ?>" src="https://plausible.io/js/script.js"></script>
    <?php endif; ?>
    <?php if ($gaMeasurementId !== ''): ?>
        <script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($gaMeasurementId) ?>"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '<?= e($gaMeasurementId) ?>');
        </script>
    <?php endif; ?>
</head>
<body class="<?= $isAdminArea ? 'is-admin-area' : '' ?>"<?= is_array($readerNow) ? ' data-reader="1"' : '' ?>>
    <?php if ($isAdminArea): ?>
        <!-- Admin console bar: no public nav; a clean "view site" guide instead. -->
        <header class="admin-bar">
            <a class="admin-bar-brand" href="<?= e(url('admin')) ?>" aria-label="钱潮 编辑后台">
                <img class="brand-logo" src="<?= e(asset('img/brand-mark.png')) ?>" alt="钱潮 Money Tide" width="34" height="34">
                <span class="brand-mark">钱潮</span>
                <span class="admin-bar-tag">编辑后台</span>
            </a>
            <div class="admin-bar-actions">
                <a class="admin-bar-view" href="<?= e(url()) ?>" target="_blank" rel="noopener" title="在新标签页打开网站首页，便于预览">
                    <span class="admin-bar-view-ic" aria-hidden="true">🏠</span>
                    <span class="admin-bar-view-text">查看网站</span>
                    <span class="admin-bar-view-arrow" aria-hidden="true">↗</span>
                </a>
                <?php if (current_user()): ?><a class="admin-bar-logout ghost-link" href="<?= e(url('admin/logout')) ?>">退出</a><?php endif; ?>
            </div>
        </header>
    <?php else: ?>
        <a class="skip" href="#main">跳到正文</a>
        <header class="top site-header"><div class="wrap">
            <a class="logo" href="<?= e(url()) ?>" aria-label="钱潮 Money Tide 首页"><img src="<?= e(asset('img/brand-mark.png')) ?>" alt="" width="34" height="34">钱潮 <small>Money Tide</small></a>
            <nav class="nav" id="nav" aria-label="主导航">
                <a href="<?= e(url()) ?>"<?= $isActive('') ?>>首页</a>
                <a href="<?= e(url('latest')) ?>"<?= $isActive('latest') ?>>最新</a>
                <a href="<?= e(url('life')) ?>"<?= $isActive('life') ?>>北美生活</a>
                <details class="drop">
                    <summary>频道<?= ui_icon('down') ?></summary>
                    <div>
                        <b>财经</b>
                        <?php foreach ($channels as $navCategory): ?>
                            <a href="<?= e(url('category/' . $navCategory['slug'])) ?>"<?= $isActive('category/' . $navCategory['slug']) ?>><?= e($navCategory['name']) ?></a>
                        <?php endforeach; ?>
                        <b>北美生活</b>
                        <?php foreach ($lifeChannels as $navCategory): ?>
                            <a href="<?= e(url('category/' . $navCategory['slug'])) ?>"<?= $isActive('category/' . $navCategory['slug']) ?>><?= e($navCategory['name']) ?></a>
                        <?php endforeach; ?>
                    </div>
                </details>
                <a href="<?= e(url('newsletter')) ?>"<?= $isActive('newsletter') ?>>早报</a>
                <a href="<?= e(url('topics')) ?>"<?= $isActive('topics') ?>>话题</a>
                <a href="<?= e(url('checklist')) ?>?from=nav"<?= $isActive('checklist') ?>>新移民清单</a>
                <a href="<?= e(url('services')) ?>"<?= $isActive('services') ?>>企业服务</a>
            </nav>
            <div class="right">
                <?= ui_mood_chip(true) ?>
                <span class="date" data-now></span>
                <a class="ic" href="<?= e(url('search')) ?>" data-search aria-label="搜索"><?= ui_icon('search') ?></a>
                <?php if (is_array($readerNow)): ?>
                    <a class="ic" href="<?= e(url('account')) ?>" aria-label="我的账号"><?= ui_icon('user') ?></a>
                <?php else: ?>
                    <a class="login" href="<?= e(url('account/login')) ?>">登录</a>
                    <a class="btn" href="<?= e(url('subscribe')) ?>">免费订阅</a>
                <?php endif; ?>
                <button class="ic menu" type="button" aria-label="菜单" aria-controls="nav" aria-expanded="false"><?= ui_icon('menu') ?></button>
            </div>
        </div></header>
        <?= strpos($currentPath, 'account') === 0 ? '' : ui_market_strip() ?>
    <?php endif; ?>

    <main<?= $isAdminArea ? '' : ' id="main" class="wrap"' ?>>
        <?= $content ?>
    </main>

    <?php if (!$isAdminArea): ?>
        <?php if (!in_array(explode('/', $currentPath)[0], ['subscribe', 'checklist', 'account', 'unsubscribe', 'services'], true)): ?>
            <section class="join" id="join"><div class="wrap">
                <div><h2>每天5分钟，看懂全球市场。</h2><p>免费早报，每天当地时间 <?= e(function_exists('digest_settings') ? (string) digest_settings()['send_time'] : '07:30') ?> 送达。</p></div>
                <form method="post" action="<?= e(url('api/newsletter/subscribe')) ?>" data-newsletter-form>
                    <div class="field"><input type="email" name="email" required autocomplete="email" aria-label="邮箱" placeholder="你的邮箱"><button class="btn" type="submit">免费订阅</button></div>
                    <input type="hidden" name="source" value="footer-band">
                    <input type="hidden" name="ref" value="" data-referral-input>
                    <p class="form-message" data-form-message role="status"></p>
                </form>
            </div></section>
        <?php endif; ?>
        <footer class="site-footer"><div class="wrap">
            <div><b>钱潮 Money Tide</b><p>面向中文读者的全球财经、科技与商业简报，以及美国和加拿大的生活指南。内容仅供参考，不构成投资、税务或法律建议。</p>
                <button class="motion" type="button" role="switch" aria-checked="true" data-motion-switch hidden><i aria-hidden="true"></i>动画效果</button></div>
            <nav aria-label="财经频道"><b>财经</b>
                <?php foreach ($channels as $navCategory): ?><a href="<?= e(url('category/' . $navCategory['slug'])) ?>"><?= e($navCategory['name']) ?></a><?php endforeach; ?>
            </nav>
            <nav aria-label="北美生活"><b>北美生活</b>
                <a href="<?= e(url('life')) ?>">全部指南</a>
                <?php foreach ($lifeChannels as $navCategory): ?><a href="<?= e(url('category/' . $navCategory['slug'])) ?>"><?= e($navCategory['name']) ?></a><?php endforeach; ?>
            </nav>
            <nav aria-label="订阅"><b>订阅</b>
                <a href="<?= e(url('subscribe')) ?>">免费早报</a>
                <a href="<?= e(url('newsletter')) ?>">往期早报</a>
                <a href="<?= e(url('checklist')) ?>">新移民理财清单</a>
                <a href="<?= e(telegram_channel_url()) ?>" target="_blank" rel="noopener">Telegram 频道</a>
                <a href="<?= e(url('feed/all.xml')) ?>">RSS</a>
            </nav>
            <nav aria-label="关于"><b>关于</b>
                <a href="<?= e(url('about')) ?>">关于我们</a>
                <a href="<?= e(url('editorial-standards')) ?>">编辑标准</a>
                <a href="<?= e(url('contact')) ?>">联系我们</a>
                <a href="<?= e(url('advertise')) ?>">广告合作</a>
                <a href="<?= e(url('services')) ?>">企业服务</a>
                <a href="<?= e(url('privacy')) ?>">隐私政策</a>
                <a href="<?= e(url('disclaimer')) ?>">免责声明</a>
                <a href="<?= e(url('copyright')) ?>">版权与撤稿</a>
            </nav>
        </div></footer>
        <dialog class="find" aria-label="搜索">
            <form method="get" action="<?= e(url('search')) ?>"><input type="search" name="q" placeholder="搜索文章、公司或话题" aria-label="搜索文章" autocomplete="off"></form>
            <p class="hint">输入公司、话题或关键词</p>
            <ul></ul>
        </dialog>
    <?php endif; ?>
    <?php if (strpos($currentPath, 'admin') !== 0 && $currentPath !== 'subscribe' && strpos($currentPath, 'checklist') !== 0 && strpos($currentPath, 'account') !== 0 && strpos($currentPath, 'services') !== 0): ?>
        <aside class="newsletter-slidein" data-newsletter-slidein hidden aria-live="polite">
            <button class="slidein-close" type="button" data-newsletter-slidein-close aria-label="关闭订阅提示">×</button>
            <h2>每天 5 分钟，看懂全球市场。</h2>
            <form class="slidein-form" method="post" action="<?= e(url('api/newsletter/subscribe')) ?>" data-newsletter-form>
                <input type="email" name="email" placeholder="你的邮箱" aria-label="邮箱" autocomplete="email" required>
                <input type="hidden" name="source" value="slidein">
                <input type="hidden" name="ref" value="" data-referral-input>
                <div class="slidein-topics">
                    <label><input type="checkbox" name="topics[]" value="markets"> 市场</label>
                    <label><input type="checkbox" name="topics[]" value="tech"> 科技</label>
                    <label><input type="checkbox" name="topics[]" value="life"> 北美生活</label>
                    <small>不选就是全部频道</small>
                </div>
                <button class="button button-small" type="submit">订阅</button>
            </form>
            <a class="slidein-telegram" href="<?= e(telegram_channel_url()) ?>" target="_blank" rel="noopener">也可以在 Telegram 上收到</a>
        </aside>
    <?php endif; ?>
    <?php if ($isAdminArea): ?>
        <button class="back-to-top" type="button" data-back-to-top aria-label="返回顶部">↑</button>
    <?php else: ?>
        <button class="back-to-top" type="button" data-back-to-top aria-label="返回顶部"><svg class="ring" viewBox="0 0 56 56" aria-hidden="true"><circle cx="28" cy="28" r="25"/><circle cx="28" cy="28" r="25" pathLength="1"/></svg><span><?= ui_icon('up') . ui_icon('up') ?></span></button>
    <?php endif; ?>
    <?php // Interstitial (house/sponsor) modal on public article + newsletter pages only.
    if (!$isAdminArea
        && (strpos($currentPath, 'article/') === 0 || strpos($currentPath, 'newsletter') === 0)
        && function_exists('monetize_interstitial_html')): ?>
        <?= monetize_interstitial_html() ?>
    <?php endif; ?>
    <script src="<?= e(asset('js/app.js')) ?>?v=<?= $jsVersion ?>"></script>
    <?php if (!$isAdminArea): ?>
        <script src="<?= e(asset('js/public.js')) ?>?v=<?= e($publicVersion('js/public.js')) ?>"></script>
    <?php endif; ?>
</body>
</html>
