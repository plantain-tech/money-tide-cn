<?php
$declined = $invite && (int) $invite['declined_at'] > 0;
$bodyClass = 'is-gate';
?>
<section class="gate">
    <div class="gate-card">
        <?php if ($declined): ?>
            <h1><?= e($t('没关系，谢谢您告诉我们', 'No problem, and thanks for letting us know')) ?></h1>
            <p><?= e((int) $invite['paused'] === 1 ? $t('以后不会再给您发审稿邀请了。', 'You won’t get any more review invitations from us.') : $t('这次先不打扰您，希望下次还能请您帮忙。', 'We’ll leave you be this time and hope to ask again another day.')) ?></p>
        <?php else: ?>
            <h1><?= e($t('这个链接已经不能用了', 'This link no longer works')) ?></h1>
            <p><?= e($t('邀请只在 48 小时内有效，也可能已经收回。还想帮忙的话，请联系邀请您的人，再发一封就好。', 'Invitations last 48 hours, and this one may have been withdrawn. Still want to help? Ask the person who invited you to send a new one.')) ?></p>
        <?php endif; ?>
        <p><a class="btn ghost" href="<?= e(url()) ?>"><?= e($t('去看看钱潮', 'Visit Money Tide')) ?></a></p>
    </div>
</section>
