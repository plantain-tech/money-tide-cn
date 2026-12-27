<?php
$pageTitle = (string) $issue['subject'] . ' - 钱潮早报';
$pageDescription = ui_issue_text($issue['intro'] ?? '钱潮早报本期内容。');
$canonicalPath = 'newsletter/' . (string) ($issue['slug'] ?: ('issue-' . $issue['id']));
$first = $issue['articles'][0] ?? null;
$noindex = !articles_all_reviewed(array_column($issue['articles'], 'id'));
foreach ($issue['articles'] as $article) {
    page_pictures(article_media_url($article)); // the header must not repeat a picture from the list
}
$cover = unused_picture([], newsletter_issue_channel($issue), intdiv((int) strtotime((string) ($issue['sent_at'] ?: $issue['created_at'])), 86400));
$ogImage = !empty($first['hero_image_path']) ? article_media_url($first) : default_og_image();
?>
<nav class="crumb" aria-label="位置"><a href="<?= e(url()) ?>">首页</a> / <a href="<?= e(url('newsletter')) ?>">早报</a></nav>
<header class="issue-hero">
    <figure class="pic"><img src="<?= e($cover) ?>" alt="" width="1024" height="576" fetchpriority="high"></figure>
    <div>
        <h1><?= preg_replace('/\d{4}-\d{2}-\d{2}/', '<span class="nowrap">$0</span>', e((string) $issue['subject'])) ?></h1>
        <?php if (!empty($issue['intro'])): ?><p><?= nl2br(e(ui_issue_text($issue['intro']))) ?></p><?php endif; ?>
    </div>
</header>
<div class="body-pad">
    <?php foreach ($issue['articles'] as $article): ?>
        <article class="issue-item rv">
            <figure class="pic"><img src="<?= e(image_thumb(article_media_url($article))) ?>" alt="" width="640" height="360" loading="lazy" decoding="async"></figure>
            <div>
                <small><?= e((string) $article['category_name']) ?></small>
                <h2><a href="<?= e(url('article/' . $article['slug'])) ?>"><?= e((string) $article['title']) ?></a></h2>
                <p><?= e((string) $article['dek']) ?></p>
                <?php if (!empty($article['blurb'])): ?><p><?= e((string) $article['blurb']) ?></p><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!empty($issue['outro'])): ?><p class="outro"><?= nl2br(e(ui_issue_text($issue['outro']))) ?></p><?php endif; ?>
    <p class="center"><a class="btn line" href="<?= e(url('newsletter')) ?>">往期早报</a></p>
</div>
