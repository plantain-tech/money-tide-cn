<?php
$pageTitle = '广告合作 - 钱潮 Money Tide';
$pageDescription = '在钱潮早报和文章页赞助展示，触达关注全球市场的中文读者。';
$inquiry = is_array($inquiryResult ?? null) ? $inquiryResult : null;
$sent = $inquiry && !empty($inquiry['ok']);
$old = static fn (string $key): string => $inquiry && !$sent && is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
?>
<header class="ptop page-hero">
    <h1>让中文读者认识您的品牌</h1>
    <p>钱潮每天为中文读者整理全球财经、科技与商业新闻。我们一次只接一位赞助商，并始终清楚标注。</p>
    <p><a class="button" href="#inquire">索取数据与报价</a></p>
</header>

<section class="newsletter-block">
    <h2>赞助会出现在哪里</h2>
    <div class="adv-grid">
        <div>
            <h3>早报邮件</h3>
            <p>每日早报和每周精选中，紧跟头条新闻之后的唯一赞助位。</p>
        </div>
        <div>
            <h3>文章页</h3>
            <p>合作期内，全站每篇文章正文之后的同一赞助位。</p>
        </div>
    </div>
    <h3 class="adv-example-title">效果示例</h3>
    <?= monetize_sponsor_web_markup(monetize_sample_sponsor(), false) ?>
</section>

<section class="newsletter-block">
    <h2>数据与报价</h2>
    <p>钱潮还在起步阶段。报价之前，我们会如实告诉您当前的订阅人数和文章阅读量；合作结束后，提供赞助链接的实际点击次数。</p>
    <p><strong><?= $priceNote !== '' ? nl2br(e($priceNote)) : '按周合作，请留言索取报价。' ?></strong></p>
</section>

<section class="newsletter-block">
    <h2>合作原则</h2>
    <ul class="adv-rules">
        <li>所有付费内容都标注「赞助 · Sponsored」。</li>
        <li>赞助商不能影响选题、观点或更正。</li>
        <li>不接受承诺收益的投资产品、荐股服务，以及面向中国内地投资者的境外券商开户推广。</li>
    </ul>
    <p>内容如何制作，请看<a href="<?= e(url('editorial-standards')) ?>">编辑标准</a>。</p>
</section>

<section class="newsletter-block">
    <h2>需要中文文章，而不是广告位？</h2>
    <p>我们也为企业写中文文章和社交短文，每月 $<?= service_price() ?>。<a href="<?= e(url('services')) ?>">看看包含什么</a></p>
</section>

<section class="newsletter-block" id="inquire">
    <h2>联系我们</h2>
    <?php if ($inquiry): ?>
        <div class="status-banner <?= $sent ? 'is-ready' : 'is-warning' ?>" role="status">
            <strong><?= $sent ? '已发送' : '未发送' ?></strong>
            <span><?= e((string) ($inquiry['message'] ?? '')) ?></span>
        </div>
    <?php endif; ?>
    <?php if (!$sent): ?>
        <form class="cms-form contact-form" action="<?= e(url('advertise')) ?>#inquire" method="post">
            <div class="cms-form-grid">
                <label>公司或品牌<input type="text" name="name" maxlength="80" value="<?= e($old('name')) ?>" autocomplete="organization"></label>
                <label>邮箱<input type="email" name="email" required value="<?= e($old('email')) ?>" autocomplete="email"></label>
            </div>
            <label>想推广什么，计划何时开始？<textarea name="message" rows="5" required minlength="5"><?= e($old('message')) ?></textarea></label>
            <input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0" aria-hidden="true">
            <div class="cms-form-actions"><button class="button" type="submit">发送合作咨询</button></div>
        </form>
    <?php endif; ?>
</section>
