<?php
$pageTitle = '今日利好与利空 - 钱潮 Money Tide';
$pageDescription = '过去24小时的财经新闻，按利好、中性、利空整理，每条附一句理由。';
$canonicalPath = 'signals';
$groups = [1 => [], -1 => [], 0 => []];
foreach ($signals as $row) {
    $groups[$row['mood']][] = $row;
}
$names = [1 => '利好', -1 => '利空', 0 => '中性'];
$present = array_intersect_key(array_column($categories, 'name', 'slug'), array_fill_keys(array_column($signals, 'category'), true));
?>
<?= ui_page_head('今日利好与利空', '过去24小时的新闻，仅供参考，不构成投资建议。') ?>
<div class="body-pad sig">
    <?php if ($present): ?>
        <div class="chips" data-filter role="group" aria-label="按频道筛选">
            <button class="chip" type="button" data-only="" aria-pressed="true">全部</button>
            <?php foreach ($present as $slug => $name): ?><button class="chip" type="button" data-only="<?= e((string) $slug) ?>" aria-pressed="false"><?= e((string) $name) ?></button><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($groups as $mood => $rows): ?>
        <?php if (!$rows) { continue; } ?>
        <section data-group>
            <?= ui_head($names[$mood], '共 ' . count($rows) . ' 篇') ?>
            <div class="rows">
                <?php foreach ($rows as $row): ?>
                    <article class="row" data-channel="<?= e($row['category']) ?>">
                        <div>
                            <h3><a href="<?= e(url('article/' . $row['slug'])) ?>"><?= e($row['title']) ?></a></h3>
                            <?php if ($row['reason'] !== ''): ?><p><?= e($row['reason']) ?></p><?php endif; ?>
                            <small><?= e($row['category_name']) ?>，<?= time_ago_html($row['published_at_full']) ?></small>
                        </div>
                        <?= ui_picture($row['hero_image'], $row['mood']) ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if (!$signals): ?><?= ui_empty('今天的新闻还在整理', '新文章发布后，利好与利空会出现在这里。') ?><?php endif; ?>
</div>
