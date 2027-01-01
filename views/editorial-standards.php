<?php $pageTitle = '编辑标准 - 钱潮 Money Tide'; ?>
<header class="ptop page-hero">
    <h1>编辑标准</h1>
<?php $auto = auto_publish_in_use(); ?>    <p><?= $auto ? '新闻内容由智能体完成，并对照来源核查。标有「人工审核」的文章，由编辑读过并批准。' : '新闻内容由智能体完成，最终由人工审核发布。新文章没有人工批准，不会上线。' ?></p>
</header>

<section class="newsletter-block">
    <h2>内容如何制作</h2>
    <p>智能体从公开的财经新闻源收集报道，挑选选题，综合来源起草中文解读，并标出需要核对的数字和说法。</p>
    <?php if ($auto): ?><p>有些文章先由智能体核查：把数字、日期、人名和引述逐条对照原始报道，并排除内容重复的稿件，通过后发布。这些文章开头没有「人工审核」标记。</p><?php endif; ?>
    <p>人工编辑<?= $auto ? '审稿时，会' : '' ?>读完全文，对照来源核对，修改后再决定批准或退回。<?php if (editor_name() !== ''): ?>负责编辑是<?= e(editor_name()) ?>。<?php endif; ?></p>
    <p>经过人工审核的文章，开头会注明「人工审核」。没有这个标记的文章<?= $auto ? '' : '是早期文章，' ?>只经过智能体核查。</p>
    <p>文章插图由智能体绘制，并非新闻现场照片。「利好」「利空」是对新闻影响的判断，仅供参考。</p>
    <p>审核不能发现所有错误。涉及重要决定时，请以官方公布的信息为准。</p>
</section>

<section class="newsletter-block">
    <h2>怎么使用新闻报道</h2>
    <p>我们根据公开的新闻报道写解读，不照搬或逐句翻译原文。</p>
</section>

<section class="newsletter-block">
    <h2>更正</h2>
    <p>发现错误，请通过<a href="<?= e(url('contact')) ?>">联系页面</a>告诉我们，并附上文章链接。确认后我们会修改原文，重要更正会在文末注明。</p>
</section>

<section class="newsletter-block">
    <h2>广告与联盟链接</h2>
    <p>赞助内容都标注「赞助 · Sponsored」。含联盟链接的文章会在正文顶部说明，读者通过链接购买时，我们可能获得佣金。赞助商不能影响选题、观点或更正。详见<a href="<?= e(url('advertise')) ?>">广告合作</a>。</p>
</section>

<section class="newsletter-block">
    <h2>投资风险</h2>
    <p>钱潮的内容仅供信息与教育参考，不构成投资建议。详见<a href="<?= e(url('disclaimer')) ?>">免责声明</a>。</p>
</section>
