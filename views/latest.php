<?php
$pageTitle = '最新 - 钱潮 Money Tide';
$pageDescription = '市场、科技、商业、政策和北美生活的最新中文文章。';
?>
<?= ui_page_head('最新文章', '每4小时更新一次') ?>
<div class="body-pad">
    <div class="chips" aria-label="频道">
        <?php [$finance, $life] = split_channels($categories); ?>
        <?php foreach (array_merge([['slug' => '', 'name' => '北美生活']], $finance, $life) as $c): ?><a class="chip" href="<?= e(url($c['slug'] === '' ? 'life' : 'category/' . $c['slug'])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
    </div>
    <?= $articles ? ui_grid($articles, 18, true) : ui_empty('还没有文章', '发布后会按时间顺序显示在这里。') ?>
</div>
