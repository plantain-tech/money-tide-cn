<?php
$pageTitle = '个性化早报 - 钱潮 Money Tide';
$today = $overview['today'];
$mix = $overview['mix'];
$kindLabels = ['daily' => '每日', 'weekly' => '每周', 'alert' => '提醒'];
$statusLabels = ['sent' => '已发送', 'failed' => '失败', 'deferred' => '超额顺延'];
$capLeft = max(0, (int) $settings['daily_cap'] - (int) $overview['sent_24h']);
$weekdays = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];
?>
<section class="admin-shell digest-shell">
    <div class="admin-topbar">
        <div>
            <p class="eyebrow">自动发送 · 每天北京时间 <?= e($settings['send_time']) ?></p>
            <h1>个性化早报</h1>
            <p>每位订阅者每天最多一封：按 TA 的「邮件频率」和「感兴趣的栏目」自动挑选 <?= (int) $settings['max_stories'] ?> 条最佳文章。排序 = 新闻价值 50% + 内容质量 20% + 读者热度 30%，不消耗 AI 额度。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('admin/newsletter')) ?>">早报期号</a>
            <a class="ghost-link" href="<?= e(url('admin/email-delivery')) ?>">邮件投递</a>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="status-banner is-ready"><strong>完成</strong><span><?= e($flash) ?></span></div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="form-message form-message-error"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <div class="digest-stats">
        <article class="is-good"><span>今日已发送</span><strong><?= (int) $today['sent'] ?></strong><p><?= e($overview['day']) ?>（北京时间）</p></article>
        <article class="<?= $today['failed'] > 0 ? 'is-bad' : '' ?>"><span>失败</span><strong><?= (int) $today['failed'] ?></strong><p>下一次运行自动重试，最多 3 次</p></article>
        <article class="<?= $today['deferred'] > 0 ? 'is-warn' : '' ?>"><span>超额顺延</span><strong><?= (int) $today['deferred'] ?></strong><p>超出每日上限的读者明天优先</p></article>
        <article><span>24 小时额度</span><strong><?= $capLeft ?><small> / <?= (int) $settings['daily_cap'] ?></small></strong><p>剩余可发（Brevo 免费 300/天）</p></article>
    </div>

    <section class="newsletter-block">
        <h2>订阅者频率分布</h2>
        <div class="digest-mix">
            <?php $total = max(1, array_sum($mix)); ?>
            <?php foreach (['daily' => '每天早报', 'weekly' => '每周精选（' . ($weekdays[$settings['weekly_day']] ?? '周一') . '）', 'alerts' => '仅重大提醒（新闻价值 ≥ ' . (int) $settings['alert_threshold'] . '）', 'off' => '暂停订阅'] as $key => $label): ?>
                <div class="digest-mix-row">
                    <span><?= e($label) ?></span>
                    <div class="digest-bar"><i style="width: <?= round(100 * ($mix[$key] ?? 0) / $total) ?>%"></i></div>
                    <strong><?= (int) ($mix[$key] ?? 0) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="newsletter-block">
        <h2>预览某位读者今天会收到的邮件</h2>
        <form class="digest-preview-form" method="get" action="<?= e(url('admin/digest')) ?>">
            <input type="email" name="preview" value="<?= e($previewEmail) ?>" placeholder="订阅者邮箱，例如 reader@example.com" required>
            <button class="button button-small" type="submit">预览</button>
        </form>
        <?php if ($preview !== null): ?>
            <?php if (!empty($preview['empty'])): ?>
                <p class="digest-empty">这个地址今天不会收到邮件：频率设置今天不发送，或所选栏目在过去 24 小时没有新文章。</p>
            <?php else: ?>
                <div class="digest-preview-meta">
                    <span>频率：<strong><?= e(reader_frequency_options()[$preview['frequency']] ?? $preview['frequency']) ?></strong></span>
                    <?php $catNames = array_column($categories, 'name', 'slug'); ?>
                    <span>栏目：<strong><?= $preview['channels'] ? e(implode('、', array_map(static fn ($s) => $catNames[$s] ?? $s, $preview['channels']))) : '全部' ?></strong></span>
                    <span>主题：<strong><?= e($preview['digest']['subject']) ?></strong></span>
                </div>
                <iframe class="digest-preview-frame" title="邮件预览" sandbox="" srcdoc="<?= e($preview['html']) ?>"></iframe>
                <form method="post" action="<?= e(url('admin/digest')) ?>" class="digest-inline-form">
                    <input type="hidden" name="action" value="send_test">
                    <input type="hidden" name="email" value="<?= e($previewEmail) ?>">
                    <button class="button button-small" type="submit">把这封发到 <?= e($previewEmail) ?>（测试，不计入记录）</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="newsletter-block">
        <div class="digest-log-head">
            <h2>发送记录</h2>
            <form method="post" action="<?= e(url('admin/digest')) ?>" onsubmit="return confirm('立即给今天还没收到的订阅者发送？已收到的不会重复。');">
                <input type="hidden" name="action" value="send_now">
                <button class="ghost-link" type="submit">立即补发今天未发送的</button>
            </form>
        </div>
        <?php if (!$overview['recent']): ?>
            <p class="digest-empty">还没有发送记录。每小时的定时任务会在北京时间 <?= e($settings['send_time']) ?> 之后开始发送。</p>
        <?php else: ?>
            <div class="digest-log-wrap">
                <table class="digest-log">
                    <thead><tr><th>日期</th><th>读者</th><th>类型</th><th>状态</th><th>条数</th><th>主题 / 说明</th></tr></thead>
                    <tbody>
                    <?php foreach ($overview['recent'] as $row): ?>
                        <tr>
                            <td><?= e((string) $row['digest_date']) ?></td>
                            <td><?= e((string) $row['email']) ?></td>
                            <td><?= e($kindLabels[(string) $row['kind']] ?? (string) $row['kind']) ?></td>
                            <td><span class="digest-pill is-<?= e((string) $row['status']) ?>"><?= e($statusLabels[(string) $row['status']] ?? (string) $row['status']) ?></span><?= (int) $row['attempts'] > 1 ? ' <small>×' . (int) $row['attempts'] . '</small>' : '' ?></td>
                            <td><?= (int) $row['story_count'] ?></td>
                            <td><?= e((string) $row['subject']) ?><?php if ((string) $row['status'] !== 'sent' && (string) $row['message'] !== ''): ?><br><small><?= e((string) $row['message']) ?></small><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</section>
