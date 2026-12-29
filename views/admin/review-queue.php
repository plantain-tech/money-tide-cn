<?php
$pageTitle = '审稿台 - 钱潮 Money Tide';
$catName = array_column($adminCategories, 'name', 'slug');
$total = count($picks) + count($others);
$row = static function (array $item) use ($catName): string {
    $facts = [$item['sources'] . ' 个来源', $item['flags'] ? count($item['flags']) . ' 处要核对' : 'AI 没标出疑点'];
    if ($item['high_flags'] > 0) {
        $facts[] = '其中 ' . $item['high_flags'] . ' 处高风险';
    }
    return '<li class="desk-item">'
        . '<a class="desk-link" href="' . e(url('admin/review/' . $item['draft_id'])) . '">'
        . '<small>' . e((string) ($catName[(string) $item['section_slug']] ?? $item['section_slug'])) . '，' . time_ago_html($item['created_at']) . '</small>'
        . '<strong>' . e($item['title']) . '</strong>'
        . ($item['dek'] !== '' ? '<span>' . e($item['dek']) . '</span>' : '')
        . '<em' . ($item['high_flags'] > 0 ? ' class="is-high"' : '') . '>' . e(implode('，', $facts)) . '</em></a>'
        . '<form method="post" action="' . e(url('admin/review-queue')) . '"><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="' . $item['draft_id'] . '">'
        . '<button class="button button-small button-ghost" type="submit" data-confirm="退回这篇？" data-confirm-sub="它不会发布。以后可以在「已退回」里恢复。" data-confirm-title="退回稿件" data-confirm-confirm="退回" aria-label="退回：' . e($item['title']) . '">退回</button></form></li>';
};
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>审稿台</h1>
            <p>没有你的批准，任何文章都不会发布。每天批准 3 到 5 篇就够了，3 天没处理的稿件会自动退回。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('admin/articles')) ?>">文章管理</a>
            <a class="ghost-link" href="<?= e(url('admin')) ?>">工作台</a>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="status-banner is-ready" role="status"><strong>提示</strong><span><?= e($flash) ?></span><?php if (($done = (int) ($_GET['done'] ?? 0)) > 0 && xhs_topic($done) !== ''): ?><a class="button button-small button-ghost" href="<?= e(url('admin/articles/' . $done . '/xiaohongshu')) ?>">做成小红书文件</a><?php endif; ?><?php if ($undo > 0): ?><form method="post" action="<?= e(url('admin/review-queue')) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $undo ?>"><button class="button button-small button-ghost" type="submit">撤销退回</button></form><?php endif; ?></div>
    <?php endif; ?>
    <?php if (empty($aiReady['ready'])): ?>
        <div class="status-banner is-warning"><strong>写稿已停</strong><span><?= e((string) ($aiReady['message'] ?? '请检查 AI 配置。')) ?></span></div>
    <?php endif; ?>

    <div class="desk-today" style="--done:<?= min(5, $approvedToday) ?>">
        <p><strong>今天已批准 <?= $approvedToday ?> 篇</strong><span><?= $approvedToday >= 3 ? '今天的目标完成了。' : '目标 3 到 5 篇。' ?></span></p>
        <i aria-hidden="true"></i>
        <?php if ($picks): ?><a class="button" href="<?= e(url('admin/review/' . $picks[0]['draft_id'])) ?>">开始审稿</a><?php endif; ?>
    </div>

    <?php if ($picks): ?>
        <h2>今天先看</h2>
        <ol class="desk-list"><?= implode('', array_map($row, $picks)) ?></ol>
    <?php else: ?>
        <div class="empty-state"><strong>没有待审的稿件</strong><p>系统每 4 小时写一批新稿，写好后会出现在这里。</p></div>
    <?php endif; ?>

    <?php if ($others): ?>
        <details class="desk-more">
            <summary>其余 <?= count($others) ?> 篇</summary>
            <ul class="desk-list"><?= implode('', array_map($row, $others)) ?></ul>
        </details>
    <?php endif; ?>

    <?php if ($rejected): ?>
        <details class="desk-more" id="rejected">
            <summary>已退回 <?= count($rejected) ?> 篇，可以恢复</summary>
            <p class="news-action-hint">最近 30 天退回的稿件，你自己退回的排在前面。恢复后会回到待审，不会直接发布。</p>
            <ul class="desk-list"><?php foreach ($rejected as $item): ?>
                <li class="desk-item">
                    <a class="desk-link" href="<?= e(url('admin/review/' . $item['draft_id'])) ?>">
                        <small><?= e((string) ($catName[$item['section_slug']] ?? $item['section_slug'])) ?>，<?= time_ago_html($item['created_at']) ?>写好</small>
                        <strong><?= e($item['title']) ?></strong>
                        <span><?= $item['by_person'] ? '你' : '超过 3 天没处理，自动' ?>退回，<?= time_ago_html($item['rejected_at']) ?></span>
                    </a>
                    <form method="post" action="<?= e(url('admin/review-queue')) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $item['draft_id'] ?>"><button class="button button-small" type="submit" aria-label="恢复：<?= e($item['title']) ?>">恢复</button></form>
                </li>
            <?php endforeach; ?></ul>
        </details>
    <?php endif; ?>

    <details class="desk-more"<?= $editorName === '' ? ' open' : '' ?>>
        <summary>署名和提醒邮件</summary>
        <form class="cms-form" method="post" action="<?= e(url('admin/review-queue')) ?>">
            <input type="hidden" name="action" value="settings">
            <div class="desk-fields">
                <label>编辑姓名<input type="text" name="editor_name" maxlength="40" value="<?= e($editorName) ?>" autocomplete="name"><small>会公开显示在你批准的文章和「关于」页上。留空则只显示「已由人工审核」。</small></label>
                <label>提醒发到<input type="email" name="email" value="<?= e((string) $reviewMail['email']) ?>" autocomplete="email"><small>每天一封，列出先看的几篇。留空则不发。</small></label>
                <label>几点发（北京时间）<select name="hour"><?php for ($h = 5; $h <= 23; $h++): ?><option value="<?= $h ?>"<?= $h === $reviewMail['hour'] ? ' selected' : '' ?>><?= $h ?>:30</option><?php endfor; ?></select></label>
            </div>
            <div class="cms-form-actions"><button class="button" type="submit">保存</button></div>
        </form>
    </details>

    <details class="desk-more">
        <summary>重新检查稿件</summary>
        <p class="news-action-hint">AI 会给稿件打分并标出疑点，只供你参考，每篇用 1 次 AI 额度。平时会自动检查，不用手动点。</p>
        <div class="desk-tools">
            <button class="button button-small" type="button" data-assess-run data-mode="new" data-step-url="<?= e(url('admin/review-queue/step')) ?>" data-title="正在检查新稿…"<?= empty($aiReady['ready']) ? ' disabled' : '' ?>>检查新稿（<?= (int) $summary['unassessed'] ?> 篇）</button>
            <button class="button button-small button-ghost" type="button" data-assess-run data-mode="requeue" data-step-url="<?= e(url('admin/review-queue/step')) ?>" data-title="正在重新检查…"<?= empty($aiReady['ready']) ? ' disabled' : '' ?>>重新检查待审稿（最多 20 篇）</button>
        </div>
    </details>

    <div class="run-modal" data-assess-modal hidden>
        <div class="run-modal-backdrop"></div>
        <div class="run-modal-card" role="dialog" aria-modal="true" aria-labelledby="assessModalTitle">
            <div class="run-modal-head">
                <span class="run-modal-spark" data-run-spark>🔍</span>
                <h3 id="assessModalTitle" data-run-title>正在检查…</h3>
                <p data-run-subtitle>正在逐篇检查，请不要关闭本页。</p>
            </div>
            <div class="run-progress">
                <div class="run-progress-bar"><span class="run-progress-fill" data-run-fill style="width:0%"></span></div>
                <div class="run-progress-meta"><span data-run-percent>0%</span><span data-run-stepcount>已评估 0 / 0</span></div>
            </div>
            <p class="run-modal-detail" data-run-detail aria-live="polite">准备中…</p>
            <div class="run-modal-foot" data-run-foot hidden>
                <p class="run-modal-summary" data-run-summary></p>
                <button class="button" type="button" data-run-close>完成并刷新</button>
            </div>
        </div>
    </div>
</section>
