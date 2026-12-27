<?php
$pageTitle = '标签：' . $tag['name'] . ' - 钱潮 Money Tide';
$pageDescription = '钱潮 Money Tide 中关于 #' . $tag['name'] . ' 的最新文章。';
$canonicalPath = 'tag/' . $tag['slug'];
$noindex = reviewed_article_ids(array_column($articles, 'id')) === [];
?>
<?= ui_page_head((string) $tag['name'], '共 ' . count($articles) . ' 篇文章') ?>
<div class="body-pad">
    <?= $articles ? ui_grid($articles, 18, true) : ui_empty('暂时没有相关文章', '有新文章时会出现在这里。') ?>
    <p class="center"><a class="btn line" href="<?= e(url('topics')) ?>">浏览全部话题</a></p>
</div>
