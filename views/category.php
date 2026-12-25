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
<?= ui_page_head((string) $category['name'], (string) $category['summary']) ?>
<div class="body-pad">
    <div class="chips" aria-label="频道">
        <?php foreach ($categories as $c): ?><a class="chip" href="<?= e(url('category/' . $c['slug'])) ?>"<?= $c['slug'] === $category['slug'] ? ' aria-current="page"' : '' ?>><?= e($c['name']) ?></a><?php endforeach; ?>
    </div>
    <?= $articles ? ui_grid($articles, 18, true) : ui_empty('这个频道还没有文章', '发布后，相关内容会自动出现在这里。') ?>
</div>
