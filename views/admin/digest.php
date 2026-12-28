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
            <p class="eyebrow">自动发送 · 每位读者当地时间早上 <?= e($settings['send_time']) ?></p>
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
        <article class="is-good"><span>已发送</span><strong><?= (int) $today['sent'] ?></strong><p>过去 24 小时</p></article>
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
        <h2>读者按哪里的时间收信</h2>
        <div class="digest-mix">
            <?php foreach ($overview['zones'] as $label => $n): ?>
                <div class="digest-mix-row"><span><?= e($label) ?></span><div class="digest-bar"><i style="width: <?= round(100 * $n / $total) ?>%"></i></div><strong><?= (int) $n ?></strong></div>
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
                <p class="digest-empty">这个地址现在不会收到邮件：TA 的频率设置今天不发送，或所选栏目在过去 24 小时没有新文章。</p>
            <?php else: ?>
                <div class="digest-preview-meta">
                    <span>频率：<strong><?= e(reader_frequency_options()[$preview['frequency']] ?? $preview['frequency']) ?></strong></span>
                    <?php $catNames = array_column($categories, 'name', 'slug'); ?>
                    <span>栏目：<strong><?= $preview['channels'] ? e(implode('、', array_map(static fn ($s) => $catNames[$s] ?? $s, $preview['channels']))) : '全部' ?></strong></span>
                    <span>按哪里的时间：<strong><?= e(timezone_name((string) $preview['timezone'])) ?></strong></span>
                    <span>主题：<strong><?= e($preview['digest']['subject']) ?></strong></span>
                </div>
                <p class="digest-sponsor-note">
                    <?php $previewUrl = url('admin/digest') . '?preview=' . rawurlencode($previewEmail); ?>
                    <?php if (!empty($preview['sample_sponsor'])): ?>
                        正在预览<strong>示例赞助位</strong>，只在这个页面显示，不会发给任何人。<a href="<?= e($previewUrl) ?>">返回真实邮件</a>
                    <?php elseif ($preview['digest']['kind'] !== 'alert' && monetize_sponsor_enabled()): ?>
                        赞助位：<strong><?= e(monetize_config()['sponsor_name']) ?></strong>，会出现在正式早报的头条下方。<a href="<?= e(url('admin/monetization')) ?>">修改</a>
                    <?php else: ?>
                        这封邮件目前没有赞助内容。<a href="<?= e($previewUrl . '&sponsor=sample') ?>">预览赞助位效果</a>
                    <?php endif; ?>
                </p>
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
            <button class="digest-catchup-btn" type="button" data-open-dialog="digest-catchup-dialog">
                <span aria-hidden="true">↻</span> 立即补发今天未发送的
            </button>
        </div>
        <?php if (!$overview['recent']): ?>
            <p class="digest-empty">还没有发送记录。定时任务每小时检查一次，到读者当地早上 <?= e($settings['send_time']) ?> 就发送。</p>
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
    <?php
    $willSend = count($estimate['previews'] ?? []);
    $byKind = $estimate['by_kind'] ?? ['daily' => 0, 'weekly' => 0, 'alert' => 0];
    ?>
    <dialog id="digest-catchup-dialog" class="mt-dialog" aria-labelledby="digest-catchup-title">
        <form method="post" action="<?= e(url('admin/digest')) ?>" class="mt-dialog-card">
            <input type="hidden" name="action" value="send_now">
            <div class="mt-dialog-icon" aria-hidden="true">✉</div>
            <h3 id="digest-catchup-title">立即补发今天的个性化早报？</h3>
            <p class="mt-dialog-text">按每位读者的频率和栏目，用<strong>过去 24 小时</strong>的文章立即发送。今天已经收到的读者会自动跳过，不会重复。</p>
            <div class="mt-dialog-stats">
                <div class="<?= $willSend > 0 ? 'is-go' : '' ?>"><strong><?= $willSend ?></strong><span>将收到邮件</span></div>
                <div><strong><?= (int) ($estimate['already'] ?? 0) ?></strong><span>今天已收到 · 跳过</span></div>
                <div><strong><?= (int) ($estimate['not_today'] ?? 0) + (int) ($estimate['no_articles'] ?? 0) ?></strong><span>今天不发 / 无新文章</span></div>
            </div>
            <?php if ($willSend > 0): ?>
                <p class="mt-dialog-note">其中 每日 <?= (int) $byKind['daily'] ?> · 每周 <?= (int) $byKind['weekly'] ?> · 重大提醒 <?= (int) $byKind['alert'] ?>。剩余 24 小时额度 <?= $capLeft ?> 封<?= $willSend > $capLeft ? '，超出部分会顺延到明天' : '' ?>。</p>
            <?php else: ?>
                <p class="mt-dialog-note">现在没有需要补发的读者。</p>
            <?php endif; ?>
            <div class="mt-dialog-actions">
                <button type="button" class="mt-btn mt-btn-ghost" data-close-dialog>取消</button>
                <button type="submit" class="mt-btn mt-btn-primary" <?= $willSend > 0 ? '' : 'disabled' ?> data-busy-label="发送中…">立即发送<?= $willSend > 0 ? '（' . $willSend . ' 封）' : '' ?></button>
            </div>
        </form>
    </dialog>
</section>
<script>
(function () {
    document.querySelectorAll('[data-open-dialog]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = document.getElementById(btn.getAttribute('data-open-dialog'));
            if (dlg && typeof dlg.showModal === 'function') { dlg.showModal(); }
        });
    });
    document.querySelectorAll('dialog.mt-dialog').forEach(function (dlg) {
        var close = function () {
            dlg.classList.add('is-closing');
            setTimeout(function () { dlg.classList.remove('is-closing'); dlg.close(); }, 160);
        };
        dlg.querySelectorAll('[data-close-dialog]').forEach(function (b) { b.addEventListener('click', close); });
        dlg.addEventListener('click', function (ev) { if (ev.target === dlg) { close(); } });
        dlg.addEventListener('cancel', function (ev) { ev.preventDefault(); close(); });
        var form = dlg.querySelector('form');
        if (form) {
            form.addEventListener('submit', function () {
                var b = form.querySelector('[data-busy-label]');
                if (b) { b.disabled = true; b.classList.add('is-busy'); b.textContent = b.getAttribute('data-busy-label'); }
            });
        }
    });
})();
</script>
