<?php // One sent-back draft, used by 审稿台 and 已退回. Needs $item and $catName. ?>
<li class="desk-item">
    <a class="desk-link" href="<?= e(url('admin/review/' . $item['draft_id'])) ?>">
        <small><?= e((string) ($catName[$item['section_slug']] ?? $item['section_slug'])) ?>，<?= time_ago_html($item['created_at']) ?>写好</small>
        <strong><?= e($item['title']) ?></strong>
        <?php if ($item['dek'] !== ''): ?><span><?= e($item['dek']) ?></span><?php endif; ?>
        <em><?= $item['by_person'] ? '你' : '到期没处理，自动' ?>退回，<?= time_ago_html($item['returned_at']) ?></em>
    </a>
    <form method="post" action="<?= e(url('admin/review-queue')) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $item['draft_id'] ?>"><button class="button button-small" type="submit" aria-label="恢复：<?= e($item['title']) ?>">恢复</button></form>
</li>
