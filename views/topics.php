<?php
$pageTitle = '话题 - 钱潮 Money Tide';
$pageDescription = '按话题浏览钱潮 Money Tide 的最新报道。';
$canonicalPath = 'topics';
?>
<?= ui_page_head('按话题浏览', '文章最多的话题排在前面') ?>
<div class="body-pad">
    <?php if ($tags): ?>
        <div class="tag-list"><?php foreach ($tags as $tag): ?><a class="topic-chip" href="<?= e(url('tag/' . $tag['slug'])) ?>"><strong><?= e($tag['name']) ?></strong><small><?= e((string) $tag['article_count']) ?> 篇</small></a><?php endforeach; ?></div>
    <?php else: ?>
        <?= ui_empty('还没有话题', '文章加上标签后会显示在这里。') ?>
    <?php endif; ?>
</div>
