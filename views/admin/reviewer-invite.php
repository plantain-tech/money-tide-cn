<?php
$pageTitle = '邀请审稿 - 钱潮 Money Tide';
$kinds = ['draft' => '文章', 'issue' => '早报', 'post' => '社交文案'];
$hasLetter = $letter['subject'] !== '' || $letter['zh'] !== '' || $letter['en'] !== '';
$groups = [];
foreach ($items as $ref => $item) {
    $groups[$item['kind']][$ref] = $item;
}
$row = static function (array $item) use ($chosenItems): string {
    return '<label class="rv-item"><input type="checkbox" name="items[]" value="' . e($item['ref']) . '"' . (in_array($item['ref'], $chosenItems, true) ? ' checked' : '') . '><span><small>' . e($item['channel']) . '，' . time_ago_html($item['at']) . '</small><strong>' . e($item['title']) . '</strong></span></label>';
};
?>
<section class="admin-shell desk rv">
    <div class="admin-topbar">
        <div><h1>邀请审稿</h1><p>选好人和稿件，AI 按这几篇的内容写一封中英双语的信。你看过、改好，再发出去。</p></div>
        <div class="admin-actions"><a class="ghost-link" href="<?= e(url('admin/reviewers')) ?>">返回代审</a></div>
    </div>
    <?php if ($error !== ''): ?><div class="status-banner is-warning" role="alert"><strong>还没发送</strong><span><?= e($error) ?></span></div><?php endif; ?>

    <?php if (!$people): ?>
        <div class="empty-state"><strong>名单里还没有人</strong><p>先加一个称呼和邮箱。</p><p><a class="button" href="<?= e(url('admin/reviewers')) ?>#people">去加人</a></p></div>
    <?php elseif (!$items): ?>
        <div class="empty-state"><strong>现在没有待审的内容</strong><p>系统每 4 小时写一批新稿。</p></div>
    <?php else: ?>
        <form method="post" action="<?= e(url('admin/reviewers/invite')) ?>" data-invite-form data-letter-url="<?= e(url('admin/reviewers/letter')) ?>">
            <fieldset class="rv-step"><legend>请谁看</legend>
                <div class="rv-chips"><?php foreach ($people as $p): ?><label><input type="checkbox" name="people[]" value="<?= (int) $p['id'] ?>"<?= in_array((string) $p['id'], $chosenPeople, true) ? ' checked' : '' ?>><span><?= e($p['name']) ?><small><?= e($p['email']) ?></small></span></label><?php endforeach; ?></div>
            </fieldset>

            <fieldset class="rv-step"><legend>看哪些稿件</legend>
                <?php foreach ($groups as $kind => $list): $top = []; $rest = []; foreach ($list as $ref => $item) { if (in_array($ref, $chosenItems, true) || (count($top) < 5 && $kind === 'draft')) { $top[] = $item; } else { $rest[] = $item; } } ?>
                    <?php if ($top): ?><h3><?= $kinds[$kind] ?></h3><div class="rv-items"><?= implode('', array_map($row, $top)) ?></div><?php endif; ?>
                    <?php if ($rest): ?><details class="rv-rest"><summary><?= $top ? '其余 ' : '' ?><?= count($rest) ?> 篇<?= $kinds[$kind] ?></summary><div class="rv-items"><?= implode('', array_map($row, $rest)) ?></div></details><?php endif; ?>
                <?php endforeach; ?>
            </fieldset>

            <div class="rv-step"><?php require __DIR__ . '/partials/reviewer-rights.php'; ?></div>

            <div class="rv-step">
                <h2>邀请信</h2>
                <label class="rv-note"><span>想顺便说的话（可以不填）</span><textarea name="note" rows="2" maxlength="300" placeholder="例如：第一篇的数字请帮我多看一眼。"><?= e($note) ?></textarea></label>
                <p class="rv-write"><button class="button<?= $hasLetter ? ' button-ghost' : '' ?>" type="submit" name="op" value="write" data-write><?= $hasLetter ? '重新写一封' : '让 AI 写邀请信' ?></button><span data-write-note role="status"></span></p>
                <div class="rv-letter" data-letter<?= $hasLetter ? '' : ' hidden' ?>>
                    <label><span>邮件标题</span><input name="subject" maxlength="180" value="<?= e($letter['subject']) ?>"></label>
                    <div class="rv-two">
                        <label><span>中文</span><textarea name="zh" rows="9" maxlength="2000"><?= e($letter['zh']) ?></textarea></label>
                        <label><span>English</span><textarea name="en" rows="9" maxlength="3000" lang="en"><?= e($letter['en']) ?></textarea></label>
                    </div>
                    <p class="news-action-hint">对方的称呼、稿件标题、链接、临时密码、过期时间和你的署名会自动加上，每个人的密码都不同。</p>
                </div>
            </div>

            <div class="review-bar rv-send" data-send<?= $hasLetter ? '' : ' hidden' ?>>
                <span data-send-count>检查好了就可以发送。</span>
                <div><button class="button" type="submit" name="op" value="send" data-busy="正在发送…">发送邀请</button></div>
            </div>
        </form>
    <?php endif; ?>
</section>
