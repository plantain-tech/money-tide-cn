<?php
$pageTitle = '北美生活 - 钱潮 Money Tide';
$pageDescription = '美国和加拿大的报税、移民、住房、省钱和日常消息，每篇写清适合谁、要做什么、什么时候截止。';
$canonicalPath = 'life';
$guides = article_guides();
$present = array_values(array_unique(array_column($stories, 'category')));
$channelNames = array_column($categories, 'name', 'slug');
?>
<header class="life-top">
    <?= ui_poster_picture('assets/img/art/business-4.webp', true) ?>
    <div>
        <h1>北美生活</h1>
        <p>美国和加拿大的报税、移民、住房、省钱和日常消息。每篇写清三件事：适合谁、要做什么、什么时候截止。</p>
    </div>
</header>
<?= ui_life_tiles() ?>

<div class="life-body" data-life>
    <div>
        <?= ui_head('最新指南', $stories ? '编辑逐篇核对后发布' : '') ?>
        <?php if ($stories): ?>
            <div class="life-filter">
                <div class="chips" role="group" aria-label="按国家筛选" data-life-pick="region">
                    <button class="chip" type="button" data-value="" aria-pressed="true">全部</button>
                    <button class="chip" type="button" data-value="us" aria-pressed="false">美国</button>
                    <button class="chip" type="button" data-value="ca" aria-pressed="false">加拿大</button>
                </div>
                <?php if (count($present) > 1): ?>
                    <div class="chips" role="group" aria-label="按频道筛选" data-life-pick="channel">
                        <button class="chip" type="button" data-value="" aria-pressed="true">全部频道</button>
                        <?php foreach (life_group_slugs() as $slug): ?><?php if (in_array($slug, $present, true)): ?><button class="chip" type="button" data-value="<?= e($slug) ?>" aria-pressed="false"><?= e((string) ($channelNames[$slug] ?? $slug)) ?></button><?php endif; ?><?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="grid list life-grid">
                <?php foreach ($stories as $i => $story): ?>
                    <div data-story data-region="<?= e($guides[(int) $story['id']]['region'] ?? 'both') ?>" data-channel="<?= e((string) $story['category']) ?>"><?= ui_card($story, $i, true) ?></div>
                <?php endforeach; ?>
            </div>
            <div data-life-none hidden><?= ui_empty('还没有符合条件的指南', '换一个国家或频道看看。') ?></div>
        <?php else: ?>
            <?= ui_empty('第一批指南正在审核', '每篇都由编辑对照官方网站核对后再发布。下面的日期已经核对过，可以先记下来。') ?>
            <div class="dl-only"><?= ui_deadlines($deadlines) ?></div>
        <?php endif; ?>
    </div>
    <aside class="side">
        <?php if ($deadlines && $stories): ?>
            <div class="side-dates" id="dates"><?= ui_head('接下来的日期', '已对照官方网站核对') ?><?= ui_deadlines($deadlines) ?></div>
        <?php endif; ?>
        <div class="poster rv">
            <?= ui_poster_picture('assets/img/art/newcomer-1.webp') ?>
            <h2>刚到美国？<br>先办这<?= checklist_item_count() ?>件钱事</h2>
            <p>免费《新移民理财清单》，每件都附官方来源。</p>
            <a class="btn" href="<?= e(url('checklist')) ?>?from=life">免费领取清单<?= ui_icon('go') ?></a>
        </div>
    </aside>
</div>
