<?php $version = static fn (string $f): string => (string) (@filemtime(APP_BASE_PATH . '/public/assets/' . $f) ?: '1'); ?>
<!doctype html>
<html lang="<?= $lang === 'en' ? 'en' : 'zh-CN' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#111111">
    <title><?= e($title ?? $t('审稿 - 钱潮', 'Review desk - Money Tide')) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/brand-mark.png')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/guest.css')) ?>?v=<?= e($version('css/guest.css')) ?>">
</head>
<body class="<?= e($bodyClass ?? '') ?>">
    <a class="skip" href="#main"><?= e($t('跳到正文', 'Skip to content')) ?></a>
    <header class="bar">
        <a class="brand" href="<?= e(url($base)) ?>"><b>钱潮</b><span>Money Tide</span></a>
        <nav aria-label="<?= e($t('语言', 'Language')) ?>">
            <a href="?lang=zh" lang="zh-CN"<?= $lang === 'zh' ? ' aria-current="true"' : '' ?>>中文</a><a href="?lang=en" lang="en"<?= $lang === 'en' ? ' aria-current="true"' : '' ?>>English</a>
        </nav>
        <?php if (!empty($showProgress)): ?><i class="read-line" aria-hidden="true"></i><?php endif; ?>
    </header>
    <main id="main"><?= $content ?></main>
    <script src="<?= e(asset('js/guest.js')) ?>?v=<?= e($version('js/guest.js')) ?>" defer></script>
</body>
</html>
