<?php
$pageTitle = $query !== '' ? '搜索：' . $query . ' - 钱潮 Money Tide' : '搜索 - 钱潮 Money Tide';
$pageDescription = '搜索钱潮 Money Tide 的市场、商业、科技、加密、政策、全球、理财和出海文章。';
$canonicalPath = 'search';
?>
<?= ui_page_head('搜索') ?>
<div class="body-pad">
    <form class="big-search" method="get" action="<?= e(url('search')) ?>">
        <input type="search" name="q" value="<?= e($query) ?>" placeholder="英伟达、美联储、比特币、出海" aria-label="搜索文章" autofocus>
        <button class="btn" type="submit">搜索</button>
    </form>
    <?php if ($query !== '' && $results): ?>
        <?= ui_head('“' . $query . '”的搜索结果', '找到 ' . count($results) . ' 篇') ?>
        <div class="hits">
            <?php foreach ($results as $article): ?>
                <article class="row">
                    <div>
                        <h3><a href="<?= e(url('article/' . $article['slug'])) ?>"><?= search_highlight((string) $article['title'], $query) ?></a></h3>
                        <p><?= search_highlight((string) ($article['dek'] ?: $article['brief']), $query) ?></p>
                        <small><?= e($article['category_name']) ?>，<?= time_ago_html($article['published_at_full'] ?? $article['published_at']) ?></small>
                    </div>
                    <?= ui_picture((string) $article['hero_image']) ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <?php if ($query !== ''): ?><?= ui_empty('没有找到“' . $query . '”', '换一个关键词，或者看看下面的文章和话题。') ?><?php endif; ?>
        <?php if ($popularTags): ?>
            <section><?= ui_head('热门话题') ?><div class="tag-list"><?php foreach ($popularTags as $tag): ?><a class="topic-chip" href="<?= e(url('tag/' . $tag['slug'])) ?>"><?= e($tag['name']) ?></a><?php endforeach; ?></div></section>
        <?php endif; ?>
        <?php if ($fallbackArticles): ?><section><?= ui_head('最新文章') ?><?= ui_grid($fallbackArticles) ?></section><?php endif; ?>
    <?php endif; ?>
</div>
