<?php
$pageTitle = '联系我们 Contact - 钱潮 Money Tide';
?>
<header class="ptop page-hero">
    <h1>联系我们</h1>
    <p>关于内容、合作、广告、更正或隐私的任何问题，欢迎随时联系钱潮 Money Tide 团队。请使用下方的表单留言，我们会通过你填写的邮箱尽快回复。</p>
</header>

<section class="newsletter-block">
    <h2>联系方式</h2>
    <p>请直接使用下方表单给我们留言——这是联系我们最快、最可靠的方式。我们会通过你填写的邮箱回复你。</p>
    <ul class="qa-list">
        <li><strong>内容与更正。</strong><small>发现事实错误或需要更正？请附上文章链接与说明。</small></li>
        <li><strong>广告与合作。</strong><small>赞助、联盟与品牌合作咨询，详见 <a href="<?= e(url('advertise')) ?>">广告合作</a>。</small></li>
        <li><strong>企业服务。</strong><small>想要给华人客户看的中文文章，详见 <a href="<?= e(url('services')) ?>">企业服务</a>，可以先免费要一篇样稿。</small></li>
        <li><strong>版权与撤稿。</strong><small>我们的内容用了你的作品？请在 <a href="<?= e(url('copyright')) ?>">版权与撤稿</a> 提交链接。</small></li>
        <li><strong>隐私与数据。</strong><small>查询、更正或删除与你相关的信息，详见 <a href="<?= e(url('privacy')) ?>">隐私政策</a>。</small></li>
    </ul>
</section>

<section class="newsletter-block">
    <h2>给我们留言</h2>
    <?php $cr = $contactResult ?? null; ?>
    <?php if (is_array($cr)): ?>
        <div class="status-banner <?= !empty($cr['ok']) ? 'is-ready' : 'is-warning' ?>">
            <strong><?= !empty($cr['ok']) ? '已发送' : '未发送' ?></strong>
            <span><?= e((string) ($cr['message'] ?? '')) ?></span>
        </div>
    <?php endif; ?>
    <p>填写下面的表单，直接发送到我们的邮箱（我们会用你填写的邮箱回复你）。</p>
    <form class="cms-form contact-form" action="<?= e(url('contact')) ?>" method="post">
        <div class="cms-form-grid">
            <label>你的称呼<input type="text" name="name" maxlength="80" placeholder="怎么称呼你"></label>
            <label>你的邮箱<input type="email" name="email" required placeholder="you@example.com"></label>
        </div>
        <label>主题<input type="text" name="subject" maxlength="140" placeholder="一句话主题"></label>
        <label>留言<textarea name="message" rows="5" required minlength="5" placeholder="想对我们说的话…"></textarea></label>
        <!-- honeypot: hidden from humans, bots fill it -->
        <input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0" aria-hidden="true">
        <div class="cms-form-actions"><button class="button" type="submit">发送留言</button></div>
    </form>
    <p class="news-action-hint">我们会通过你填写的邮箱回复你，请确保邮箱填写正确。</p>
</section>

<section class="newsletter-block">
    <h2>关于本站</h2>
    <p>钱潮 Money Tide 是面向中文读者的全球财经、科技与商业简报。更多请见
        <a href="<?= e(url('about')) ?>">关于</a> ·
        <a href="<?= e(url('editorial-standards')) ?>">编辑标准</a> ·
        <a href="<?= e(url('disclaimer')) ?>">免责声明</a> ·
        <a href="<?= e(url('privacy')) ?>">隐私政策</a>。</p>
</section>
