<?php
$pageTitle = '撤稿记录 - 钱潮 Money Tide';
$restored = !empty($record['restored_at']);
$open = takedown_open_steps($record);
$isIssue = $record['kind'] === 'issue';
$path = ($isIssue ? 'newsletter/' : 'article/') . $record['slug'];
$row = $record['snapshot']['row'] ?? [];
$body = json_decode((string) ($row['body'] ?? ''), true);
$failed = array_filter($record['steps'], static fn (array $s): bool => $s['state'] === 'failed');
$words = ['done' => '完成', 'todo' => '要你处理', 'failed' => '没成功', 'note' => '说明'];
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1><?= $restored ? '已恢复' : ($open ? '已撤下，还有 ' . $open . ' 件事' : '已撤下') ?></h1>
            <p><?= e((string) $record['title']) ?></p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url($path)) ?>" target="_blank" rel="noopener"><?= $restored ? '打开页面' : '看读者看到的页面' ?></a>
            <a class="ghost-link" href="<?= e(url('admin/takedowns')) ?>">版权与撤稿</a>
        </div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner <?= $flashOk ? 'is-ready' : 'is-error' ?>" role="status"><strong>提示</strong><span><?= e($flash) ?></span></div><?php endif; ?>

    <?php if (!$restored): ?>
    <ol class="td-steps">
        <?php foreach ($record['steps'] as $i => $step): ?>
            <li class="is-<?= e($step['state']) ?>" style="--d:<?= $i * 0.06 ?>s">
                <i aria-hidden="true"></i>
                <div>
                    <strong><?= e($step['label']) ?></strong> <em><?= e($words[$step['state']] ?? '') ?></em>
                    <p><?= e($step['detail']) ?></p>
                    <?php if (!empty($step['url'])): ?><a href="<?= e($step['url']) ?>" target="_blank" rel="noopener">打开</a><?php endif; ?>
                </div>
                <?php if (in_array($step['state'], ['todo', 'failed'], true) && $step['key'] !== 'page'): ?>
                    <form method="post" action="<?= e(url('admin/takedowns/' . $record['id'])) ?>"><input type="hidden" name="action" value="done"><input type="hidden" name="step" value="<?= e($step['key']) ?>"><button class="button button-small button-ghost" type="submit">我处理好了</button></form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($failed): ?>
        <form method="post" action="<?= e(url('admin/takedowns/' . $record['id'])) ?>"><input type="hidden" name="action" value="retry"><button class="button" type="submit">重试没成功的</button></form>
    <?php endif; ?>
    <p class="td-hint">想让 Google 更快移除，可以在 <a href="https://search.google.com/search-console/removals" target="_blank" rel="noopener">Search Console</a> 提交这个网址：<code><?= e(canonical_url($path)) ?></code></p>
    <?php endif; ?>

    <h2>记录</h2>
    <dl class="td-facts">
        <dt>原因</dt><dd><?= e(takedown_reasons()[$record['reason']] ?? '') ?></dd>
        <?php if ($record['requester'] !== ''): ?><dt>谁要求的</dt><dd><?= e($record['requester']) ?></dd><?php endif; ?>
        <dt>撤下时间</dt><dd><?= e(beijing_time($record['created_at'], 'Y-m-d H:i')) ?>（北京时间）<?= $record['created_by'] !== '' ? '，' . e($record['created_by']) : '' ?></dd>
        <?php if ($restored): ?><dt>恢复时间</dt><dd><?= e(beijing_time($record['restored_at'], 'Y-m-d H:i')) ?>（北京时间）<?= (string) $record['restored_by'] !== '' ? '，' . e((string) $record['restored_by']) : '' ?></dd><?php endif; ?>
        <?php if (trim((string) $record['note']) !== ''): ?><dt>备注</dt><dd class="pre"><?= e((string) $record['note']) ?></dd><?php endif; ?>
    </dl>

    <?php if (!$restored): ?>
        <details class="desk-more">
            <summary>回复对方用的文字</summary>
            <textarea class="td-copy" rows="7" readonly aria-label="回复文字"><?= e(takedown_reply_text([(string) $record['title']], false) . "\n\n———\n\n" . takedown_reply_text([(string) $record['title']], true)) ?></textarea>
        </details>
    <?php endif; ?>
    <details class="desk-more">
        <summary>撤下时的原文（只有后台能看）</summary>
        <div class="td-body">
            <?php if ($isIssue): ?>
                <p><?= e((string) ($row['intro'] ?? '')) ?></p>
                <?php foreach ($record['snapshot']['articles'] ?? [] as $a): ?><p><strong><?= e((string) $a['title']) ?></strong><br><?= e((string) $a['blurb']) ?></p><?php endforeach; ?>
            <?php else: ?>
                <p><strong><?= e((string) ($row['dek'] ?? '')) ?></strong></p>
                <?php foreach (is_array($body) ? $body : [(string) ($row['body'] ?? '')] as $p): ?><p><?= e(is_scalar($p) ? (string) $p : '') ?></p><?php endforeach; ?>
            <?php endif; ?>
        </div>
    </details>

    <?php if (!$restored): ?>
        <form method="post" action="<?= e(url('admin/takedowns/' . $record['id'])) ?>" class="td-undo">
            <input type="hidden" name="action" value="undo">
            <button class="button button-ghost" type="submit" data-confirm="恢复这篇内容？" data-confirm-sub="<?= $isIssue ? '这一期会重新公开。' : '文章和配图会重新公开。删掉的 Telegram 和 X 帖子不会重新发。' ?>" data-confirm-title="恢复" data-confirm-confirm="恢复">恢复</button>
        </form>
    <?php endif; ?>
</section>
