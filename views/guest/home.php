<?php
$total = count($items);
$done = count(array_filter($items, static fn (array $i): bool => $i['mine'] !== null));
$finished = $total > 0 && !$open;
$kinds = ['draft' => ['文章', 'Article'], 'issue' => ['早报', 'Newsletter'], 'post' => ['社交文案', 'Social post']];
[$untilZh, $untilEn] = guest_deadline((int) $invite['expires_at']);
$card = static function (array $item) use ($t, $kinds, $base, $lang): string {
    $channel = $item['kind'] === 'issue' ? '' : guest_channel((string) $item['channel'], $lang === 'en');
    $mine = $item['mine'];
    $state = $mine ? $t(...REVIEW_VERDICTS[$mine['verdict']]) : ($item['waiting'] ? '' : $t('已处理', 'Already handled'));
    return '<li' . ($mine || !$item['waiting'] ? ' class="is-done"' : '') . ' data-rise><a href="' . e(url($base . '/' . str_replace(':', '-', $item['ref']))) . '" data-story>'
        . '<small>' . e($t(...$kinds[$item['kind']]) . ($channel !== '' ? ' · ' . $channel : '')) . '</small>'
        . '<strong lang="zh-CN">' . e($item['title']) . '</strong>' . ($item['dek'] !== '' ? '<span lang="zh-CN">' . e($item['dek']) . '</span>' : '')
        . ($state !== '' ? '<em class="v-' . e($mine['verdict'] ?? 'gone') . '">' . e($state) . '</em>' : '') . '</a></li>';
};
// The best few first; a long list would only discourage.
$todo = array_slice($open, 0, 5, true);
$later = array_slice($open, 5, null, true);
$handled = array_diff_key($items, $open);
?>
<section class="hello">
    <div>
        <h1><?= e($finished ? $t('都看完了，谢谢您', 'All done. Thank you!') : $t($invite['name'] . '，谢谢您来帮忙', 'Thanks for helping, ' . $invite['name'])) ?></h1>
        <p><?= e($finished ? $t('您的意见已经送到编辑手里。', 'Your feedback is on its way to the editor.') : ((int) $invite['can_publish'] === 1
            ? $t('读一读，改掉不对的地方，然后批准发布，或者退回。', 'Read each piece, fix anything that’s off, then publish it or send it back.')
            : $t('读一读，告诉我们哪里不清楚、哪里不准确。先看哪篇都行，看不完也没关系。', 'Read a piece and tell us what’s unclear or off. Start anywhere, and don’t worry about finishing them all.'))) ?></p>
        <?php if ($todo): $first = reset($todo); ?><a class="btn" href="<?= e(url($base . '/' . str_replace(':', '-', $first['ref']))) ?>"><?= e($done ? $t('继续下一篇', 'Continue') : $t('从第一篇开始', 'Start with the first one')) ?></a><?php endif; ?>
    </div>
    <div class="ring<?= $finished ? ' is-full' : '' ?>" style="--part:<?= $total ? round($done / $total, 3) : 0 ?>" role="img" aria-label="<?= e($t("看完 {$done} 篇，共 {$total} 篇", "{$done} of {$total} done")) ?>">
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52"/><?php if ($done): ?><circle cx="60" cy="60" r="52" pathLength="1"/><?php endif; ?><?php if ($finished): ?><path d="M40 61l14 14 27-30" pathLength="1"/><?php endif; ?></svg>
        <?php if (!$finished): ?><b><?= $done ?><small>/<?= $total ?></small></b><?php endif; ?>
    </div>
</section>
<p class="until"><?= e($t('这个页面 ' . $untilZh . '关闭', 'This page closes ' . $untilEn)) ?> <span data-countdown="<?= (int) $invite['expires_at'] ?>" data-left="<?= e($t('还剩 {h} 小时 {m} 分', '{h}h {m}m left')) ?>" data-days="<?= e($t('还剩 {d} 天 {h} 小时', '{d} days {h}h left')) ?>"></span></p>

<?php if (!$items): ?><p class="note"><?= e($t('现在没有待审的稿件。有新稿时，再打开这个页面就能看到。', 'Nothing is waiting right now. New pieces will show up here when they’re ready.')) ?></p><?php endif; ?>
<?php if ($todo): ?><h2><?= e($t('先看这几篇', 'Start here')) ?></h2><ol class="cards"><?= implode('', array_map($card, $todo)) ?></ol><?php endif; ?>
<?php if ($later): ?><details class="more"><summary><?= e($t('还有 ' . count($later) . ' 篇，有空再看', count($later) . ' more, if you have time')) ?></summary><ol class="cards"><?= implode('', array_map($card, $later)) ?></ol></details><?php endif; ?>
<?php if (count($handled) > 10): ?><details class="more"><summary><?= e($t('已经看过 ' . count($handled) . ' 篇', count($handled) . ' finished')) ?></summary><ol class="cards"><?= implode('', array_map($card, $handled)) ?></ol></details><?php elseif ($handled): ?><h2><?= e($t('已经看过', 'Finished')) ?></h2><ol class="cards"><?= implode('', array_map($card, $handled)) ?></ol><?php endif; ?>
