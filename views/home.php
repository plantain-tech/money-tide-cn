<?php
$pageTitle = '钱潮 Money Tide - 每天5分钟，看懂全球市场';
$lead = $featured;
// 今日焦点: the newest story, then the newest one from three other channels.
$focus = [];
$focusChannels = [$lead['category'] ?? '' => true];
foreach ($articles as $article) {
    if (count($focus) < 4 && !isset($focusChannels[$article['category']])) {
        $focusChannels[$article['category']] = true;
        $focus[] = $article;
    }
}
$tally = signal_tally(24);
$hasTally = $tally['good'] + $tally['bad'] > 0;
$sideStory = $hasTally ? null : array_shift($focus);
$focus = array_slice($focus, 0, 3);
$used = array_fill_keys(array_column(array_filter(array_merge([$lead, $sideStory], $focus)), 'slug'), true);
$unused = static function (array $article) use (&$used): bool {
    return !isset($used[$article['slug']]);
};
$lifeStories = array_slice(array_values(array_filter($lifeStories ?? [], $unused)), 0, 3);
$used += array_fill_keys(array_column($lifeStories, 'slug'), true);
$channelLatest = $channelLatest ?? [];
$mixed = [];
foreach ($channelLatest as $rows) {
    $next = array_values(array_filter($rows, $unused))[0] ?? null;
    if ($next !== null) {
        $mixed[] = $next;
    }
}
usort($mixed, static fn (array $a, array $b): int => strcmp((string) $b['published_at_full'], (string) $a['published_at_full']));
$mixed = array_slice($mixed, 0, 3);
$used += array_fill_keys(array_column($mixed, 'slug'), true);
$latest = array_slice(array_values(array_filter($articles, $unused)), 0, 9);
$channelNames = array_column($categories, 'name', 'slug');
$maxTally = max(1, ...array_map(static fn (array $c): int => $c['good'] + $c['bad'], array_values($tally['channels']) ?: [['good' => 1, 'bad' => 0]]));
$summaries = home_summary($articles);
$taxDay = next_tax_day();
$daysLeft = (int) floor(($taxDay->getTimestamp() - time()) / 86400);
?>
<div class="page">
<div>
<h1 class="skip">钱潮 Money Tide：每天5分钟，看懂全球市场</h1>
<section>
    <?= ui_head('今日焦点', '今天最值得先读的几篇') ?>
    <?php if ($lead): ?>
        <div class="grid">
            <article class="card lead rv">
                <?php page_pictures((string) $lead['hero_image']); ?>
                <figure class="pic"><img src="<?= e((string) $lead['hero_image']) ?>" alt="" width="1024" height="576" fetchpriority="high"></figure>
                <div class="tx">
                    <div class="meta"><span><?= e($lead['category_name']) ?>，<?= time_ago_html($lead['published_at_full'] ?? $lead['published_at']) ?></span><?= ui_save_button($lead) ?></div>
                    <h3><a href="<?= e(url('article/' . $lead['slug'])) ?>"><?= e($lead['title']) ?></a></h3>
                    <p><?= e($lead['dek']) ?></p>
                </div>
            </article>
            <?php if ($hasTally): ?>
                <div class="tally rv" style="--d:.12s">
                    <h2>今日利好<br>与利空</h2>
                    <p>过去24小时的新闻，仅供参考</p>
                    <div class="chs">
                        <?php foreach ($categories as $category): ?>
                            <?php $row = $tally['channels'][$category['slug']] ?? ['good' => 0, 'bad' => 0]; ?>
                            <?php if (in_life_group($category['slug']) && $row['good'] + $row['bad'] === 0) { continue; } // guides carry no 利好 / 利空 ?>
                            <a href="<?= e(url('signals')) ?>#<?= e($category['slug']) ?>" aria-label="<?= e($category['name'] . '：利好 ' . $row['good'] . ' 篇，利空 ' . $row['bad'] . ' 篇') ?>">
                                <span><?= e($category['name']) ?></span>
                                <span class="t"><i class="g" style="width:<?= round($row['good'] / $maxTally * 100) ?>%"></i><i class="r" style="width:<?= round($row['bad'] / $maxTally * 100) ?>%"></i></span>
                                <em class="<?= $row['good'] ? 'u' : 'z' ?>"><?= $row['good'] ?></em><em class="<?= $row['bad'] ? 'd' : 'z' ?>"><?= $row['bad'] ?></em>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <div class="nums"><div class="u"><b data-n="<?= $tally['good'] ?>"><?= $tally['good'] ?></b><span>利好</span></div><div class="d"><b data-n="<?= $tally['bad'] ?>"><?= $tally['bad'] ?></b><span>利空</span></div></div>
                    <a class="btn" href="<?= e(url('signals')) ?>">查看全部信号<?= ui_icon('go') ?></a>
                </div>
            <?php elseif ($sideStory): ?>
                <?= ui_card($sideStory, 1, true) ?>
            <?php endif; ?>
        </div>
        <?php if ($focus): ?><?= ui_grid($focus) ?><?php endif; ?>
    <?php else: ?>
        <?= ui_empty('还没有文章', '发布第一篇文章后，这里会自动更新。') ?>
    <?php endif; ?>
</section>

<section id="life">
    <?= ui_head('北美生活', '住在美国和加拿大，报税、移民、住房和花钱的事', ['全部指南', 'life']) ?>
    <?= ui_life_tiles() ?>
    <?php if ($lifeStories): ?><?= ui_grid($lifeStories, 0, false, 'list') ?><?php endif; ?>
    <?php if ($deadlines): ?><h3 class="dl-title">接下来的日期</h3><?= ui_deadlines($deadlines) ?><?php endif; ?>
</section>

<?php if ($mixed): ?>
<section id="channels">
    <?= ui_head('频道新闻', '选一个频道，只看你关心的') ?>
    <div class="chips" data-tabs="channel" role="group" aria-label="频道">
        <button class="chip" type="button" data-tab="all" aria-pressed="true">全部</button>
        <?php foreach ($channelLatest as $slug => $rows): ?>
            <button class="chip" type="button" data-tab="<?= e((string) $slug) ?>" aria-pressed="false"><?= e((string) ($channelNames[$slug] ?? $slug)) ?></button>
        <?php endforeach; ?>
    </div>
    <div data-panel="channel" data-key="all"><?= ui_grid($mixed, 0, false, 'list') ?></div>
    <?php foreach ($channelLatest as $slug => $rows): ?>
        <div data-panel="channel" data-key="<?= e((string) $slug) ?>" hidden>
            <?= ui_grid($rows, 0, false, 'list') ?>
            <p class="center"><a class="btn line" href="<?= e(url('category/' . $slug)) ?>">全部<?= e((string) ($channelNames[$slug] ?? '')) ?>文章</a></p>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($latest): ?>
<section id="latest">
    <?= ui_head('最新发布', '每4小时更新一次', ['全部文章', 'latest']) ?>
    <?= ui_grid($latest, 6, false, 'list') ?>
</section>
<?php endif; ?>

<?php if (!empty($issues)): ?>
<section id="mail">
    <?= ui_head('最新早报', '按频道整理，几分钟读完', ['往期早报', 'newsletter']) ?>
    <div class="grid four"><?php foreach ($issues as $i => $issue): ?><?= ui_issue_card($issue, $i) ?><?php endforeach; ?></div>
</section>
<?php endif; ?>

<section class="svc-call rv" aria-labelledby="svc-call">
    <div>
        <h2 id="svc-call"><span>有华人客户？</span><span>我们替您写中文文章</span></h2>
        <p>每月 4 篇，配好社交短文，适合会计师、律师、保险、地产和诊所。第一篇样稿免费。</p>
    </div>
    <p class="cost"><b>$<?= service_price() ?></b> 每月</p>
    <a class="btn" href="<?= e(url('services')) ?>">看看包含什么<?= ui_icon('go') ?></a>
</section>

<?php if (!empty($mostRead)): ?>
<section id="hot">
    <?= ui_head('热门文章', '本周读者打开最多的文章') ?>
    <ol class="rows">
        <?php foreach ($mostRead as $i => $row): ?>
            <li class="row rv">
                <span class="no"><?= $i + 1 ?></span>
                <div><h3><a href="<?= e(url('article/' . $row['slug'])) ?>"><?= e($row['title']) ?></a></h3><small><?= e($row['category_name']) ?>，<?= e((string) $row['views']) ?> 次阅读</small></div>
                <figure class="pic"><img src="<?= e(image_thumb((string) $row['hero_image'])) ?>" alt="" width="640" height="360" loading="lazy" decoding="async"></figure>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
<?php endif; ?>
</div>

<aside class="side home">
    <?= ui_mood_panel() ?>
    <?php if ($summaries): ?>
        <div class="ai rv">
            <h2><svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12"/><path d="M12 5l1.7 5.3L19 12l-5.3 1.7L12 19l-1.7-5.3L5 12l5.3-1.7z" fill="#fff"/></svg>摘要</h2>
            <div class="in">
                <div class="chips" role="tablist" aria-label="时间范围" data-tabs="summary">
                    <?php foreach (array_keys($summaries) as $i => $label): ?><button class="chip" type="button" role="tab" data-tab="s<?= $i ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"><?= e($label) ?></button><?php endforeach; ?>
                </div>
                <?php foreach (array_values($summaries) as $i => $lines): ?>
                    <ul data-panel="summary" data-key="s<?= $i ?>"<?= $i ? ' hidden' : '' ?>><?php foreach ($lines as $line): ?><li><a href="<?= e(url('article/' . $line['slug'])) ?>"><?= e($line['text']) ?></a></li><?php endforeach; ?></ul>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($popularTags)): ?><div class="tags"><?php foreach ($popularTags as $tag): ?><a href="<?= e(url('tag/' . $tag['slug'])) ?>"><?= e($tag['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="poster rv">
        <?= ui_poster_picture('assets/img/art/newcomer-1.webp') ?>
        <h2>刚到美国？<br>先办这<?= checklist_item_count() ?>件钱事</h2>
        <p>免费《新移民理财清单》：信用、报税、401(k) 和海外账户申报。</p>
        <div class="due" data-until="<?= e($taxDay->format('c')) ?>">
            <p>距离 <?= e($taxDay->format('Y')) ?> 年报税截止</p>
            <div class="nums"><div><b data-days><?= $daysLeft ?></b><span>天</span></div><div><b data-hours><?= (int) (($taxDay->getTimestamp() - time()) % 86400 / 3600) ?></b><span>小时</span></div></div>
        </div>
        <a class="btn" href="<?= e(url('checklist')) ?>?from=home">免费领取清单<?= ui_icon('go') ?></a>
    </div>
</aside>
</div>
