<?php
$pageTitle = '免费订阅 - 钱潮 Money Tide';
$referralCode = normalize_referral_code((string) ($_GET['ref'] ?? ''));
// Friendly subscribe-page labels; any category without an override falls back to
// its own name. Built from the live category list so every section (incl. 出海)
// always appears here and new categories show up automatically.
$topicLabels = [
    'markets' => '全球市场',
    'business' => '商业公司',
    'tech' => '科技公司',
    'crypto' => '加密资产',
    'policy' => '政策监管',
    'world' => '全球事件',
    'wealth' => '个人理财',
    'global-china' => '出海',
];
$topics = [];
foreach ((function_exists('get_categories') ? get_categories() : ($categories ?? [])) as $cat) {
    $slug = (string) ($cat['slug'] ?? '');
    if ($slug === '') {
        continue;
    }
    $topics[$slug] = $topicLabels[$slug] ?? (string) ($cat['name'] ?? $slug);
}
?>
<section class="sub">
    <?= ui_poster_picture('assets/img/art/markets-2.webp', true) ?>
    <div class="sub-copy">
        <h1>每天早上，用中文看懂钱往哪里流。</h1>
        <p>钱潮早报把全球市场、商业、科技、加密、政策和理财新闻，整理成一封几分钟读完的中文邮件。</p>
        <div class="nums"><div><b>5</b><span>分钟读完</span></div><div><b><?= e((string) count($topics)) ?></b><span>个频道</span></div><div><b>0</b><span>元</span></div></div>
    </div>
    <div class="sub-form">
        <h2>免费订阅</h2>
        <div class="social-stack"><a href="<?= e(url('account/oauth/google')) ?>">使用 Google 继续</a></div>
        <div class="divider"><span>或使用邮箱</span></div>
        <form class="subscribe-form" method="post" action="<?= e(url('api/newsletter/subscribe')) ?>" data-newsletter-form>
            <label>
                邮箱
                <input type="email" name="email" placeholder="you@example.com" required>
            </label>
            <input type="hidden" name="source" value="subscribe-page">
            <input type="hidden" name="ref" value="<?= e($referralCode) ?>" data-referral-input>
            <fieldset>
                <legend>选择你关心的主题</legend>
                <div class="prefs-topics">
                    <?php foreach ($topics as $value => $label): ?>
                        <label class="prefs-chip"><input type="checkbox" name="topics[]" value="<?= e($value) ?>" <?= in_array($value, ['markets', 'tech', 'business'], true) ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <button class="button full-width" type="submit">开始免费订阅</button>
        </form>
        <?php if ($referralCode !== ''): ?><p class="referral-note">你正在通过好友邀请订阅：<?= e($referralCode) ?></p><?php endif; ?>
        <p class="privacy-note">随时可以退订。财经内容仅供参考，不构成投资建议。</p>
        <p class="privacy-note">更喜欢即时推送？<a class="text-link" href="<?= e(telegram_channel_url()) ?>" target="_blank" rel="noopener">加入 Telegram 频道</a></p>
    </div>
</section>
<section class="three">
    <article class="rv"><strong>发生了什么</strong><p>隔夜市场、公司新闻和政策变化，一眼扫完。</p></article>
    <article class="rv" style="--d:.08s"><strong>为什么重要</strong><p>把价格、公司和产业链联系起来，讲清影响。</p></article>
    <article class="rv" style="--d:.16s"><strong>接着看哪里</strong><p>每条新闻都能点开，读到完整文章。</p></article>
</section>
