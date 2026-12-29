<?php
$pageTitle = '撤下内容 - 钱潮 Money Tide';
$waiting = array_filter($items, static fn (array $i): bool => !$i['taken']);
$requester = $request ? trim($request['name'] . ' ' . $request['email']) : '';
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div><h1><?= $request ? '处理撤稿请求' : '撤下内容' ?></h1></div>
        <div class="admin-actions"><a class="ghost-link" href="<?= e(url('admin/takedowns')) ?>">版权与撤稿</a></div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner is-error" role="alert"><strong>没有撤下</strong><span><?= e($flash) ?></span></div><?php endif; ?>

    <?php if ($request): ?>
        <div class="td-request">
            <p><strong><?= e((string) $request['name']) ?></strong> <a href="mailto:<?= e((string) $request['email']) ?>"><?= e((string) $request['email']) ?></a>，<?= time_ago_html((string) $request['created_at']) ?></p>
            <blockquote><?= nl2br(e((string) $request['message'])) ?></blockquote>
            <p>对方填的内容没有核实过。先对照原作品，再决定。</p>
        </div>
    <?php endif; ?>

    <?php if (!$items): ?>
        <div class="empty-state"><strong>没有找到对应的文章或早报</strong><p>链接可能写错了，或者不是钱潮的内容。</p><p><a class="button button-small" href="<?= e(url('admin/takedowns')) ?>">按标题查找</a></p></div>
    <?php endif; ?>

    <?php if ($items): ?>
    <form method="post" action="<?= e(url('admin/takedowns/new')) ?>" class="td-form">
        <?php if ($request): ?><input type="hidden" name="message" value="<?= (int) $request['id'] ?>"><?php endif; ?>
        <?php foreach ($items as $item): $key = $item['kind'] . '-' . $item['id']; ?>
            <div class="td-item">
                <?php if ($item['taken']): ?>
                    <h2><?= e($item['title']) ?></h2>
                    <p>这篇已经撤下。<a href="<?= e(url('admin/takedowns/' . $item['taken'])) ?>">看记录</a></p>
                <?php else: ?>
                    <label class="td-check"><input type="checkbox" name="items[]" value="<?= e($key) ?>" checked><strong><?= e($item['title']) ?></strong></label>
                    <?php if ($item['public']): ?><p><a href="<?= e(url($item['path'])) ?>" target="_blank" rel="noopener">打开<?= $item['kind'] === 'issue' ? '早报' : '文章' ?></a></p><?php endif; ?>
                    <p>会一起撤下：</p>
                    <ul><?php foreach ($item['plan'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
                    <?php foreach ($item['issues'] as $issue): if ($issue['mentions']): ?>
                        <label class="td-check"><input type="checkbox" name="items[]" value="issue-<?= (int) $issue['id'] ?>" checked><span>把《<?= e((string) $issue['subject']) ?>》整期也撤下，因为它的标题或导语提到了这篇</span></label>
                    <?php endif; endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($waiting): ?>
            <div class="cms-form">
                <div class="desk-fields">
                    <label>原因
                        <select name="reason"><?php foreach (takedown_reasons() as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select>
                    </label>
                    <label>谁要求的
                        <input type="text" name="requester" maxlength="250" value="<?= e($requester) ?>" placeholder="姓名、机构或邮箱，可以不填">
                    </label>
                </div>
                <label>备注<textarea name="note" rows="3" maxlength="5000" placeholder="可以把对方的邮件贴在这里，以后好查"><?= e($request ? (string) $request['message'] : '') ?></textarea></label>
                <?php if ($request): ?>
                    <label class="td-check"><input type="checkbox" name="notify" value="1" checked data-td-notify><span>撤下后，发邮件告诉对方</span></label>
                    <label data-td-reply>邮件内容<textarea name="reply" rows="7" maxlength="5000"><?= e($reply) ?></textarea></label>
                <?php endif; ?>
                <div class="cms-form-actions">
                    <button class="button button-danger" type="submit" data-td-go>撤下</button>
                    <?php if ($request): ?><a class="ghost-link" href="<?= e(url('admin/contact') . '?reply=' . (int) $request['id'] . '#reply' . (int) $request['id']) ?>">不撤下，先回复对方</a><?php endif; ?>
                </div>
                <p class="td-hint">读者马上就看不到。以后可以恢复，但删掉的 Telegram 和 X 帖子不会重新发。</p>
            </div>
        <?php endif; ?>
    </form>
    <?php endif; ?>
    <?php if ($request && !$waiting): ?>
        <p class="desk-tools"><a class="button" href="<?= e(url('admin/contact') . '?reply=' . (int) $request['id'] . '#reply' . (int) $request['id']) ?>">回复对方</a></p>
    <?php endif; ?>
</section>
