<?php
$pageTitle = '页面未找到 - 钱潮 Money Tide';
$pageDescription = '你访问的页面不存在或已经移动。';
?>
<header class="ptop page-hero">
    <h1>没有找到这个页面</h1>
    <p>它可能已经移动或删除。可以回到首页，或者看看最新文章。</p>
    <div class="hero-actions">
        <a class="button" href="<?= e(url()) ?>">返回首页</a>
        <a class="text-link" href="<?= e(url('latest')) ?>">查看最新文章</a>
    </div>
</header>
