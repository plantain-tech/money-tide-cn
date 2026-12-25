<?php
$pageTitle = '往期早报 - 钱潮 Money Tide';
$pageDescription = '历期钱潮早报：全球财经、科技、加密与出海的重点新闻，几分钟读完。';
$canonicalPath = 'newsletter';
?>
<?= ui_page_head('钱潮早报', '每一期把一个频道的重点新闻整理好，几分钟读完。') ?>
<div class="body-pad">
    <?php foreach ($issues as $issue): ?>
        <article class="issue-item rv">
            <figure class="pic"><img src="<?= e(image_thumb(ui_issue_cover($issue))) ?>" alt="" width="640" height="360" loading="lazy" decoding="async"></figure>
            <div>
                <small><?= e(date('Y年n月j日', $issue['time'])) ?></small>
                <h2><a href="<?= e(url($issue['path'])) ?>"><?= e(ui_issue_title($issue)) ?></a></h2>
                <?php if (!empty($issue['intro'])): ?><p><?= e(ui_first_sentence(ui_issue_text($issue['intro']), 130)) ?></p><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$issues): ?><?= ui_empty('还没有早报', '第一期发布后会显示在这里。') ?><?php endif; ?>
</div>
