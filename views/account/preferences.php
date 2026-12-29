<?php
$pageTitle = '阅读偏好 - 钱潮 Money Tide';
$zone = (string) subscriber_timezone((string) ($reader['email'] ?? '')) ?: request_timezone();
$deviceZone = request_timezone();
$freqHints = [
    'daily' => '每天早上 ' . digest_settings()['send_time'] . '（' . timezone_name($zone) . '），5 分钟读完你关注栏目的精选。',
    'weekly' => '每周一一封，过去 7 天最值得读的文章。',
    'alerts' => '只在出现真正重大的新闻时提醒你。',
    'off' => '暂时不发邮件，随时可以恢复。',
];
$currentFreq = (string) $account['preferences']['digest_frequency'];
?>
<section class="account-shell">
    <div class="account-card prefs-card">
        <h1>阅读偏好</h1>
        <p class="prefs-lead">告诉我们你想多久收到一次邮件、关注哪些栏目。每天最多一封，内容只来自你勾选的栏目。</p>
        <?php if ($flash !== ''): ?>
            <div class="status-banner is-ready"><strong>已保存</strong><span><?= e($flash) ?></span></div>
        <?php endif; ?>
        <form method="post" action="<?= e(url('account/preferences')) ?>" class="account-form prefs-form">
            <fieldset class="prefs-group">
                <legend>邮件频率</legend>
                <div class="prefs-freq">
                    <?php foreach (reader_frequency_options() as $value => $label): ?>
                        <label class="prefs-freq-option">
                            <input type="radio" name="digest_frequency" value="<?= e($value) ?>" <?= $currentFreq === $value ? 'checked' : '' ?>>
                            <span class="prefs-freq-body">
                                <strong><?= e($label) ?></strong>
                                <small><?= e($freqHints[$value] ?? '') ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="prefs-group">
                <legend>收件时间</legend>
                <label>按哪里的时间早上 <?= e(digest_settings()['send_time']) ?> 发送？<select name="timezone"><?= timezone_options_html($zone) ?></select></label>
                <?php if ($deviceZone !== '' && timezone_name($deviceZone) !== timezone_name($zone)): ?><p class="prefs-tz-hint">你的设备现在用的是<?= e(timezone_name($deviceZone)) ?>。如果你搬了家，可以在上面改。</p><?php endif; ?>
            </fieldset>

            <fieldset class="prefs-group">
                <legend>感兴趣的栏目</legend>
                <div class="prefs-topic-tools">
                    <small>不勾选任何栏目 = 接收全部栏目</small>
                    <span>
                        <button type="button" class="prefs-link" data-topics="all">全选</button>
                        <button type="button" class="prefs-link" data-topics="none">清空</button>
                    </span>
                </div>
                <?php foreach (array_combine(['财经', '北美生活'], split_channels($categories)) as $group => $rows): ?>
                <p class="prefs-label"><?= e($group) ?></p>
                <div class="prefs-topics">
                    <?php foreach ($rows as $cat): ?>
                        <label class="prefs-chip">
                            <input type="checkbox" name="topics[]" value="<?= e($cat['slug']) ?>" <?= in_array($cat['slug'], $account['topics'], true) ? 'checked' : '' ?>>
                            <span><?= e($cat['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </fieldset>

            <div class="cms-form-actions">
                <button class="button" type="submit">保存偏好</button>
                <a class="ghost-link" href="<?= e(url('account')) ?>">返回</a>
            </div>
        </form>
    </div>
</section>
<script>
document.querySelectorAll('.prefs-link[data-topics]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var on = btn.getAttribute('data-topics') === 'all';
        document.querySelectorAll('.prefs-topics input[type=checkbox]').forEach(function (box) { box.checked = on; });
    });
});
</script>
