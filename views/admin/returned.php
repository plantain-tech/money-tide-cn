<?php
$pageTitle = '已退回的稿件 - 钱潮 Money Tide';
$catName = array_column($adminCategories, 'name', 'slug');
$link = static function (array $change) use ($filters): string {
    $params = array_filter(array_merge($filters, $change), static fn ($v): bool => $v !== '' && $v !== 1);
    return url('admin/returned') . ($params ? '?' . http_build_query($params) : '');
};
$filtered = $filters['q'] !== '' || $filters['channel'] !== '';
$page = $returned['page'];
$pages = $returned['pages'];
$near = array_values(array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], static fn (int $n): bool => $n >= 1 && $n <= $pages)));
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>已退回的稿件</h1>
            <p>你退回的和到期没处理的稿件都在这里，不会删除，也不会发布。恢复后回到审稿台，重新计时。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('admin/review-queue')) ?>">返回审稿台</a>
        </div>
    </div>

    <nav class="admin-tabs" aria-label="谁退回的">
        <?php foreach (['' => '全部', 'you' => '你退回的', 'auto' => '到期自动退回'] as $value => $label): ?>
            <a class="admin-tab <?= $filters['by'] === $value ? 'is-active' : '' ?>" href="<?= e($link(['by' => $value])) ?>"<?= $filters['by'] === $value ? ' aria-current="page"' : '' ?>><span><?= e($label) ?></span><small><?= number_format($returned['counts'][$value]) ?></small></a>
        <?php endforeach; ?>
    </nav>

    <form class="returned-find" method="get" action="<?= e(url('admin/returned')) ?>" role="search">
        <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="搜索标题，例如：英伟达" aria-label="搜索标题或副标题">
        <select name="channel" aria-label="频道">
            <option value="">全部频道</option>
            <?php foreach ($adminCategories as $category): ?><option value="<?= e((string) $category['slug']) ?>"<?= $filters['channel'] === $category['slug'] ? ' selected' : '' ?>><?= e((string) $category['name']) ?></option><?php endforeach; ?>
        </select>
        <input type="hidden" name="by" value="<?= e($filters['by']) ?>">
        <button class="button" type="submit">搜索</button>
        <?php if ($filtered): ?><a class="ghost-link" href="<?= e($link(['q' => '', 'channel' => ''])) ?>">清除</a><?php endif; ?>
    </form>

    <?php if ($returned['rows']): ?>
        <p class="returned-count" role="status"><?= $filtered ? '找到' : '共' ?> <?= number_format($returned['total']) ?> 篇<?= $pages > 1 ? '，第 ' . $page . ' 页，共 ' . $pages . ' 页' : '' ?></p>
        <ul class="desk-list"><?php foreach ($returned['rows'] as $item): ?><?php require __DIR__ . '/partials/returned-item.php'; ?><?php endforeach; ?></ul>
        <?php if ($pages > 1): ?>
            <nav class="returned-pages" aria-label="翻页">
                <?php if ($page > 1): ?><a href="<?= e($link(['page' => $page - 1])) ?>" rel="prev">上一页</a><?php endif; ?>
                <?php foreach ($near as $i => $n): ?><?php if ($i > 0 && $n > $near[$i - 1] + 1): ?><span aria-hidden="true">…</span><?php endif; ?><a href="<?= e($link(['page' => $n])) ?>"<?= $n === $page ? ' aria-current="page"' : '' ?> aria-label="第 <?= $n ?> 页"><?= $n ?></a><?php endforeach; ?>
                <?php if ($page < $pages): ?><a href="<?= e($link(['page' => $page + 1])) ?>" rel="next">下一页</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state"><strong><?= $filtered || $filters['by'] !== '' ? '没有符合条件的稿件' : '还没有退回的稿件' ?></strong><p><?= $filtered ? '换一个词，或清除筛选再看。' : '你退回的和到期没处理的稿件会出现在这里。' ?></p></div>
    <?php endif; ?>
</section>
