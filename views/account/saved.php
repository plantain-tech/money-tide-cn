<?php $pageTitle = '我的收藏 - 钱潮 Money Tide'; ?>
<section class="account-shell">
    <div class="account-card">
        <p class="eyebrow">Reader Library</p>
        <h1>我的收藏</h1>
        <p>再点一次书签，就能取消收藏。</p>
        <nav class="account-menu">
            <a class="button button-ghost" href="<?= e(url('account')) ?>">账户首页</a>
            <a class="button button-ghost" href="<?= e(url('account/preferences')) ?>">偏好设置</a>
        </nav>
    </div>
</section>

<section class="body-pad">
    <?php if ($articles): ?>
        <?= ui_grid($articles, 0, true) ?>
    <?php else: ?>
        <?= ui_empty('还没有收藏文章', '看到想留着的文章，点一下卡片右上角的书签。') ?>
    <?php endif; ?>
</section>

<?php if ($recentArticles): ?>
    <section class="body-pad"><?= ui_head('最近读过') ?><?= ui_grid($recentArticles) ?></section>
<?php endif; ?>
