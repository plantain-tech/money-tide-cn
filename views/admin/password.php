<?php $pageTitle = '修改密码 - 钱潮 Money Tide'; ?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>修改密码</h1>
            <p>登录账号：<strong><?= e($email) ?></strong><?php if ($changedAt !== ''): ?>。上次修改：<?= e(beijing_time($changedAt, 'Y年n月j日 H:i')) ?>（北京时间）<?php endif; ?></p>
        </div>
        <div class="admin-actions"><a class="ghost-link" href="<?= e(url('admin')) ?>">工作台</a></div>
    </div>

    <?php if ($done): ?><div class="status-banner is-ready" role="status"><strong>密码已修改</strong><span>下次登录请用新密码。其他设备已退出登录。</span></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="status-banner is-warning" role="alert"><strong>没有修改</strong><span><?= e($error) ?></span></div><?php endif; ?>

    <form class="pw-form" method="post" action="<?= e(url('admin/password')) ?>" data-password-form data-min="<?= ADMIN_PASSWORD_MIN ?>">
        <input class="pw-user" type="email" name="username" value="<?= e($email) ?>" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
        <label><span>当前密码</span><input type="password" name="current" autocomplete="current-password" required></label>
        <label><span>新密码</span><input type="password" name="new" autocomplete="new-password" required aria-describedby="pw-rules"></label>
        <label><span>再输一次新密码</span><input type="password" name="repeat" autocomplete="new-password" required aria-describedby="pw-rules"></label>
        <ul class="pw-rules" id="pw-rules">
            <li data-rule="length">至少 <?= ADMIN_PASSWORD_MIN ?> 个字符</li>
            <li data-rule="different">和当前密码不同</li>
            <li data-rule="same">两次输入一样</li>
        </ul>
        <label class="pw-show"><input type="checkbox" data-password-show><span>显示密码</span></label>
        <button class="button" type="submit">修改密码</button>
    </form>
</section>
