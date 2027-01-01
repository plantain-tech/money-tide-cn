<?php
/** What the switch is doing right now. Redrawn on its own after a change. $auto = auto_publish_panel() */
$isAdmin = user_has_role(['admin']);
$counts = $auto['counts'];
$unread = count(array_filter($auto['articles'], static fn (array $a): bool => empty($a['reviewed_at'])));
?>
<div class="ap-now">
    <?php if ($auto['mode'] === 'off'): ?>
        <p><strong>每篇都等人批准。</strong>你或你请的代审人批准后，文章才会发布。</p>
    <?php elseif ($auto['mode'] === 'semi'): ?>
        <?php if ($auto['round'] > 0): ?>
            <p><strong>正在核查并发布。</strong>24 小时没有人发布文章，系统正在处理这段时间的新稿。你现在发布任何一篇，它就会停下。</p>
        <?php elseif ($auto['due'] > time()): ?>
            <p><strong><span data-ap-due="<?= (int) $auto['due'] ?>"><?= e(beijing_time($auto['due'], 'n月j日 H:i')) ?>（北京时间）</span>后，如果还没有人发布文章，系统就会接手。</strong>它会核查最近 24 小时的新稿，把通过的一次发布。你或代审人发布任何一篇，就重新计时 24 小时，剩下的稿件留在这里。</p>
        <?php else: ?>
            <p><strong>24 小时没有人发布文章，系统会在一小时内接手。</strong>它会核查最近 24 小时的新稿，把通过的一次发布。</p>
        <?php endif; ?>
    <?php else: ?>
        <p><strong>新稿写好后，自动核查，通过就发布。</strong>系统每 4 小时写一批。没通过的留在这里等你看。打开之前就在排队的稿件不会自动发布。</p>
    <?php endif; ?>
    <?php if ($auto['mode'] !== 'off' && !autopilot_enabled()): ?><p class="ap-warn">自动写稿现在是关闭的，所以也不会自动发布。<a href="<?= e(url('admin/autopilot')) ?>">去打开</a></p><?php endif; ?>
    <?php if ($auto['mode'] !== 'off' || array_sum($counts) > 0): ?>
        <dl class="ap-counts">
            <div><dt>自动发布</dt><dd><?= $counts['published'] ?></dd></div>
            <div><dt>没通过，等你看</dt><dd><?= $counts['held'] ?></dd></div>
            <div><dt>重复，不发</dt><dd><?= $counts['same'] ?></dd></div>
            <span>过去 24 小时</span>
        </dl>
    <?php endif; ?>
</div>
<?php if ($auto['articles']): ?>
    <details class="ap-log">
        <summary>自动发布的文章<?= $unread > 0 ? '，' . $unread . ' 篇还没有人看过' : '' ?></summary>
        <p class="news-action-hint">这些文章没有「人工审核」标记，也不会出现在谷歌搜索里。你读过并点「我看过了」以后，标记会加上，谷歌也可以收录。</p>
        <ul>
            <?php foreach ($auto['articles'] as $a): ?>
                <li><div><a href="<?= e(url('article/' . $a['slug'])) ?>" target="_blank" rel="noopener"><?= e((string) $a['title']) ?></a><small><?= time_ago_html((int) $a['checked_at']) ?>发布</small></div>
                    <div class="rv-do"><?php if (empty($a['reviewed_at'])): ?><form method="post" action="<?= e(url('admin/review-queue')) ?>"><input type="hidden" name="action" value="seen"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="button button-small button-ghost" type="submit">我看过了</button></form><?php else: ?><span class="ap-seen">已看过</span><?php endif; ?>
                        <a class="link-button" href="<?= e(url('admin/takedowns/new') . '?article=' . (int) $a['id']) ?>">撤下</a></div></li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endif; ?>
