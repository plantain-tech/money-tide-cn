<?php
$pageTitle = '关于 - 钱潮 Money Tide';
$pageDescription = '钱潮是谁在做、内容怎么写出来、靠什么维持，以及怎么联系我们。';
$editorName = editor_name();
?>
<header class="ptop page-hero">
    <h1>关于钱潮</h1>
    <p>钱潮 Money Tide 为中文读者解读全球财经、科技与商业新闻：发生了什么、为什么重要、和你有什么关系。「北美生活」把美国和加拿大的报税、移民、住房和省钱消息写成指南：适合谁、要做什么、什么时候截止。</p>
</header>

<section class="newsletter-block">
    <h2>写给谁看</h2>
    <p>关注全球市场、但没时间读一堆英文报道的中文读者，以及刚到美国、想弄清银行、信用和报税的新移民。为后者，我们做了免费的<a href="<?= e(url('checklist')) ?>">《新移民理财清单》</a>，每件事都附官方来源。</p>
</section>

<section class="newsletter-block">
    <h2>内容怎么写出来</h2>
    <p>智能体从公开的财经新闻源收集报道并起草中文解读，<?= auto_publish_in_use() ? '再对照来源核查后发布。编辑读过并批准的文章，开头标有「人工审核」。' : '人工编辑读完全文、对照来源核对后批准，文章才会发布。' ?>完整做法见<a href="<?= e(url('editorial-standards')) ?>">编辑标准</a>。</p>
    <?php if ($editorName !== ''): ?><p><strong>负责编辑：</strong><?= e($editorName) ?></p><?php endif; ?>
</section>

<section class="newsletter-block">
    <h2>靠什么维持</h2>
    <p>阅读和订阅都免费。收入来自标明「赞助」的展示位、联盟链接，以及为企业写中文内容的<a href="<?= e(url('services')) ?>">服务</a>。付费方不能影响新闻选题和观点。</p>
</section>

<section class="newsletter-block">
    <h2>联系我们</h2>
    <p>发现错误、想提建议或谈合作，请<a href="<?= e(url('contact')) ?>">给我们留言</a>。</p>
</section>
