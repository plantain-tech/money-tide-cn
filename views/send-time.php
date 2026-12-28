<?php
$pageTitle = '收件时间 - 钱潮 Money Tide';
$pageDescription = '';
$noindex = true;
$privatePage = true;
$canonicalPath = 'subscribe';
$time = digest_settings()['send_time'];
?>
<section class="account-shell">
    <div class="account-card prefs-card">
        <h1>收件时间</h1>
        <?php if ($email === null): ?>
            <p class="prefs-lead">这个链接无效。请打开最近一封早报，点邮件底部的「更改时区」。</p>
            <p><a class="button" href="<?= e(url('subscribe')) ?>">重新订阅</a></p>
        <?php else: ?>
            <?php if ($saved): ?>
                <div class="status-banner is-ready" role="status"><strong>已保存</strong><span>邮件会在<?= e(timezone_name($zone)) ?>早上 <?= e($time) ?> 发送。</span></div>
            <?php else: ?>
                <p class="prefs-lead">邮件现在按<?= e(timezone_name($zone)) ?>早上 <?= e($time) ?> 发送。选你所在的地方，就会改成当地早上 <?= e($time) ?>。</p>
            <?php endif; ?>
            <form method="post" class="account-form">
                <label>你在哪里？<select name="timezone"<?= $saved ? '' : ' data-detect-tz' ?>><?= timezone_options_html($zone) ?></select></label>
                <div class="cms-form-actions"><button class="button" type="submit">保存</button></div>
            </form>
        <?php endif; ?>
    </div>
</section>
