<?php
$pageTitle = '小红书文件 - 钱潮 Money Tide';
$id = (int) $article['id'];
$here = url('admin/articles/' . $id . '/xiaohongshu');
$crypto = $categorySlug === 'crypto';
$allowed = $topic !== '';
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>小红书文件</h1>
            <p>改好后下载，再到小红书导入并发布。小红书没有自动发布接口，最后一步要你自己点。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('admin/review-queue')) ?>">审稿台</a>
            <a class="ghost-link" href="<?= e(url('admin/articles')) ?>">文章管理</a>
        </div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner is-ready" role="status"><strong>提示</strong><span><?= e($flash) ?></span></div><?php endif; ?>

    <form class="xhs-topic" method="post" action="<?= e($here) ?>">
        <input type="hidden" name="op" value="topic">
        <div>
            <strong><?= $allowed ? '分类：' . e(XHS_TOPICS[$topic]['label']) : '这篇不发小红书' ?></strong>
            <span><?= $allowed ? ($topicBy === 'editor' ? '你选的分类。' : '系统按标题判断的，请确认一下。') : ($topicBy === 'editor' ? '你标为不发。' : ($crypto ? '虚拟货币内容在小红书风险高。' : '标题和导语不像北美生活内容，或者涉及股市、公司和政治。')) ?><?= $allowed ? '' : '「' . e((string) $article['title']) . '」' ?></span>
        </div>
        <div class="xhs-topic-list" role="group" aria-label="小红书分类">
            <?php foreach (array_map(static fn (array $t): string => $t['label'], XHS_TOPICS) + ['' => '不发小红书'] as $key => $label): ?>
                <button type="submit" name="topic" value="<?= e((string) $key) ?>"<?= (string) $key === $topic ? ' class="is-on" aria-pressed="true"' : ' aria-pressed="false"' ?>><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>
    </form>

    <?php if ($allowed): ?>

    <div class="review-page">
        <form class="review-form" id="xhs-form" method="post" action="<?= e($here) ?>" data-xhs-form="<?= $id ?>" data-checks="<?= e((string) json_encode($checks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
            <label for="x-title">标题 <small><span data-xhs-count>0</span> / <?= XHS_TITLE_MAX ?> 字</small></label>
            <textarea id="x-title" name="title" rows="1" maxlength="<?= XHS_TITLE_MAX ?>" required><?= e($note['title']) ?></textarea>
            <?php if ($note['title'] !== trim((string) $article['title'])): ?><p class="news-action-hint"><?= $note['titleIsCut'] ? '<strong data-xhs-cut>这个标题没说完，请改写成完整的一句话。</strong>' : '已自动缩短，请读一遍。' ?>原标题：<?= e((string) $article['title']) ?></p><?php endif; ?>
            <div class="xhs-ideas"><button type="button" class="button button-small button-ghost" data-xhs-ideas>让 AI 想 3 个标题</button><span data-xhs-idea-note role="status"></span></div>

            <label for="x-intro">你的开场白 <small>建议写一两句：你为什么关心这件事。小红书会封禁全部由 AI 代发的账号。</small></label>
            <textarea id="x-intro" name="intro" rows="3" maxlength="500" placeholder="例如：我刚来美国时也不知道这件事，后来才发现……"></textarea>

            <label for="x-text">正文 <small>空一行是新的一段，「## 」开头是小标题</small></label>
            <textarea id="x-text" name="text" rows="18" maxlength="20000" required><?= e($note['text']) ?></textarea>

            <label for="x-tags">话题 <small>用空格分开，最多 5 个。在小红书发布页添加，不写进文件</small></label>
            <textarea id="x-tags" name="tags" rows="1" maxlength="120"><?= e(implode(' ', $note['tags'])) ?></textarea>

            <?php if ($hasPicture): ?><label class="td-check"><input type="checkbox" name="picture" value="1" checked>放入文章配图</label><?php endif; ?>
        </form>

        <aside class="review-side">
            <h2>发布前检查</h2>
            <p data-xhs-ok role="status">正在检查…</p>
            <ul class="review-flags" data-xhs-flags></ul>

            <h2>发布步骤</h2>
            <ol class="xhs-steps">
                <li>点「下载 Word 文件」。</li>
                <li><a href="https://creator.xiaohongshu.com/publish/publish" target="_blank" rel="noopener">打开小红书创作平台</a>，选「写长文」，在「从文件导入」里点「选择文件」。</li>
                <li>核对标题、图片和正文。标题是空的话，<button type="button" class="link-button" data-xhs-copy="x-title">复制标题</button>再贴上。</li>
                <li>点「下一步」，在发布页加话题（<button type="button" class="link-button" data-xhs-copy="x-tags">复制话题</button>），声明内容含 AI 生成，然后发布。</li>
                <li>回到这里点「我已发布」。以后撤下这篇文章时，系统会提醒你删掉小红书上的那篇。</li>
            </ol>
            <p class="news-action-hint">Word 导入不顺利？<button type="submit" form="xhs-form" name="op" value="markdown" class="link-button">下载 Markdown 文件</button>（没有图片）。</p>
        </aside>
    </div>

    <?php endif; ?>

    <?php if ($allowed || $postedAt !== ''): ?>
    <div class="review-bar">
        <span><?= $postedAt !== '' ? '已于 ' . e(beijing_time($postedAt, 'n月j日 H:i')) . '（北京时间）发布到小红书' : '还没发布到小红书' ?></span>
        <div>
            <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="<?= $postedAt !== '' ? 'unposted' : 'posted' ?>"><button class="button button-ghost" type="submit"><?= $postedAt !== '' ? '改为未发布' : '我已发布' ?></button></form>
            <?php if ($allowed): ?><button class="button" type="submit" form="xhs-form" name="op" value="word">下载 Word 文件</button><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</section>
