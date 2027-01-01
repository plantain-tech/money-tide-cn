<?php
$bodyClass = 'is-gate';
[$untilZh, $untilEn] = guest_deadline((int) $invite['expires_at']);
?>
<section class="gate">
    <div class="gate-card">
        <h1><?= e($t($invite['name'] . '，您好', 'Hi ' . $invite['name'])) ?></h1>
        <p><?= e($t('有 ' . $count . ' 篇稿子想听听您的看法。请输入邮件里的临时密码。', ($count === 1 ? 'There’s 1 piece' : 'There are ' . $count . ' pieces') . ' we’d love your take on. Enter the temporary password from your email.')) ?></p>
        <?php if ($problem !== ''): ?>
            <p class="note bad" role="alert"><?= e($problem === 'locked' ? $t('输错太多次了。请过 10 分钟再试。', 'Too many wrong tries. Please wait 10 minutes and try again.') : $t('密码不对。请从邮件里复制过来再试。', 'That password isn’t right. Try copying it from the email.')) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url($action)) ?>" data-busy-form>
            <input type="hidden" name="op" value="unlock">
            <label for="pw"><?= e($t('临时密码', 'Temporary password')) ?></label>
            <input id="pw" class="code" name="password" type="text" inputmode="text" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="24" placeholder="XXXX-XXXX-XXXX" required autofocus data-code<?= $problem !== '' ? ' aria-invalid="true"' : '' ?>>
            <button class="btn wide" type="submit" data-busy="<?= e($t('正在打开…', 'Opening…')) ?>"><?= e($t('开始审稿', 'Start reviewing')) ?></button>
        </form>
        <p class="small"><?= e($t($untilZh . '前有效。', 'Valid until ' . $untilEn . '.')) ?></p>
        <div class="gate-out">
            <form method="post" action="<?= e(url($base)) ?>"><input type="hidden" name="op" value="decline"><button class="text" type="submit"><?= e((int) $invite['plan_id'] > 0 ? $t('这段时间都没空', 'I’m not available during this time') : $t('这次没时间', 'I can’t this time')) ?></button></form>
            <form method="post" action="<?= e(url($base)) ?>"><input type="hidden" name="op" value="stop"><button class="text" type="submit"><?= e($t('不再接收邀请', 'Stop these invitations')) ?></button></form>
        </div>
    </div>
</section>
