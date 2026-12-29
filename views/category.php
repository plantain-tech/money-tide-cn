<?php
$pageTitle = seo_title($category['name']);
$pageDescription = seo_description((string) ($category['summary'] ?? ''), '钱潮 Money Tide 分类频道。');
$canonicalPath = 'category/' . $category['slug'];
$ogImage = category_fallback_image((string) $category['slug']);
$schema = [
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    'name' => $category['name'],
    'description' => $pageDescription,
    'url' => canonical_url($canonicalPath),
    'inLanguage' => 'zh-CN',
];
?>
<?php $isLife = is_life_channel((string) $category['slug']); ?>
<?= ui_page_head((string) $category['name'], (string) $category['summary']) ?>
<div class="body-pad">
    <?php if ($isLife): ?><?= ui_life_tiles((string) $category['slug']) ?><?php else: ?>
    <div class="chips" aria-label="频道">
        <?php foreach (split_channels($categories)[0] as $c): ?><a class="chip" href="<?= e(url('category/' . $c['slug'])) ?>"<?= $c['slug'] === $category['slug'] ? ' aria-current="page"' : '' ?>><?= e($c['name']) ?></a><?php endforeach; ?><a class="chip" href="<?= e(url('life')) ?>">北美生活</a>
    </div>
    <?php endif; ?>
    <?php if ($articles): ?><?= ui_grid($articles, 18, true) ?>
    <?php elseif ($isLife): ?>
        <?= ui_empty('第一篇正在审核', '这个频道刚开，每篇都由编辑核对后再发布。先看看接下来的重要日期。') ?>
        <div class="dl-only"><?= ui_deadlines(life_deadlines(6)) ?></div>
    <?php else: ?><?= ui_empty('这个频道还没有文章', '发布后，相关内容会自动出现在这里。') ?><?php endif; ?>
</div>
