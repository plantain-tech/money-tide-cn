<?php
$pageTitle = seo_title(($article['seo_title'] ?? '') ?: $article['title']);
$pageDescription = seo_description((string) ($article['seo_description'] ?? ''), (string) ($article['dek'] ?? ''));
$canonicalPath = 'article/' . $article['slug'];
$canonicalUrl = canonical_url($canonicalPath);
$encodedUrl = rawurlencode($canonicalUrl);
$encodedTitle = rawurlencode($article['title']);
$ogType = 'article';
$ogImage = $socialImage ?? ($article['hero_image'] ?? default_og_image());
$shortFormat = $shortFormat ?? null;
$reader = $reader ?? (function_exists('reader_session') ? reader_session() : null);
$isSaved = !empty($isSaved);
$newsletterCta = $newsletterCta ?? newsletter_cta_for_category((string) ($article['category'] ?? ''));
$monetization = $monetization ?? monetization_settings();
$sameCategoryRelated = array_values(array_filter($related, static fn (array $item): bool => $item['category'] === $article['category']));
$otherRelated = array_values(array_filter($related, static fn (array $item): bool => $item['category'] !== $article['category']));
$guide = article_guide((int) ($articleDbId ?? ($article['id'] ?? 0)));
$isLife = $guide !== null || is_life_channel((string) $article['category']);
if ($isLife) { // other guides are closer to this one than market news
    $sameCategoryRelated = array_merge($sameCategoryRelated, array_values(array_filter(life_articles(12), static fn (array $item): bool => $item['slug'] !== $article['slug'] && $item['category'] !== $article['category'])));
    $otherRelated = array_values(array_filter($otherRelated, static fn (array $item): bool => !is_life_channel((string) $item['category'])));
}
$showChecklist = ($article['category'] ?? '') === 'wealth' || ($isLife && ($guide['region'] ?? 'us') !== 'ca');
$relatedArticles = array_slice(array_merge($sameCategoryRelated, $otherRelated), 0, 3);
$newsArticleSchema = [
    '@type' => 'NewsArticle',
    'headline' => $article['title'],
    'description' => $pageDescription,
    'datePublished' => $article['published_at'],
    'dateModified' => ($article['updated_at'] ?? '') ?: $article['published_at'],
    'author' => ['@type' => 'Organization', 'name' => ($article['author_name'] ?? '') ?: '钱潮编辑部'],
    'publisher' => ['@type' => 'Organization', 'name' => '钱潮 Money Tide'],
    'image' => $ogImage,
    'mainEntityOfPage' => $canonicalUrl,
    'inLanguage' => 'zh-CN',
];
$isReviewed = article_is_reviewed((int) ($articleDbId ?? ($article['id'] ?? 0)));
$noindex = !$isReviewed;
$editorName = $isReviewed ? article_editor_name((int) ($articleDbId ?? ($article['id'] ?? 0))) : '';
if ($editorName !== '') {
    $newsArticleSchema['editor'] = ['@type' => 'Person', 'name' => $editorName];
}
$schema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        $newsArticleSchema,
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => '首页', 'item' => canonical_url()],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $article['category_name'], 'item' => canonical_url('category/' . $article['category'])],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $article['title'], 'item' => $canonicalUrl],
            ],
        ],
    ],
];
$articleDbId = (int) ($articleDbId ?? ($article['id'] ?? 0));
$heroImage = (string) $article['hero_image'];
$heroIsDrawing = str_contains($heroImage, '/assets/img/art/'); // channel drawing, not about this story
$mood = article_mood($articleDbId);
$numbers = article_key_numbers($articleDbId);
$shareUrl = static fn (string $to): string => function_exists('share_utm_url') ? share_utm_url($canonicalUrl, $to) : $canonicalUrl;
$shareX = 'https://twitter.com/intent/tweet?text=' . $encodedTitle . '&url=' . rawurlencode($shareUrl('twitter'));
$shareIn = 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($shareUrl('linkedin'));
$saveState = $isSaved ? 'true' : 'false';
$authorName = trim((string) ($article['author_name'] ?? '')) ?: '钱潮编辑部';
$readTime = ui_read_time((string) $article['read_time']);
$reactionCounts = $reactionCounts ?? [];
$reactionsActive = $reactionsActive ?? [];
$reactionTypes = $articleDbId > 0 && function_exists('reaction_types') ? reaction_types() : [];
$tags = $tags ?? [];
?>
<div class="prog" aria-hidden="true"></div>
<article>
<nav class="crumb" aria-label="位置"><a href="<?= e(url()) ?>">首页</a> / <?php if ($isLife): ?><a href="<?= e(url('life')) ?>">北美生活</a> / <?php endif; ?><a href="<?= e(url('category/' . $article['category'])) ?>"><?= e($article['category_name']) ?></a><?php if (!empty($article['is_premium'])): ?> / <?= e((string) ($monetization['premium_label'] ?? '会员内容')) ?><?php endif; ?></nav>
<header class="ahead">
    <h1><?= e($article['title']) ?></h1>
    <?php if (trim((string) $article['dek']) !== ''): ?><p><?= e($article['dek']) ?></p><?php endif; ?>
</header>
<figure class="hero"><img src="<?= e($heroImage) ?>" alt="<?= $heroIsDrawing ? '' : e((string) ($article['hero_image_alt'] ?? '')) ?>" width="1024" height="576" fetchpriority="high"></figure>
<div class="by">
    <span><?= e($authorName) ?>，<?= time_ago_html($article['published_at_full'] ?? $article['published_at']) ?><?= $readTime !== '' ? '，' . e($readTime) : '' ?><?php if ($isReviewed): ?><br><a class="checked" href="<?= e(url('editorial-standards')) ?>"><?= $editorName !== '' ? '人工审核：' . e($editorName) : '已由人工审核' ?></a><?php endif; ?></span>
    <div>
        <button class="btn line" type="button" data-save="<?= e($article['slug']) ?>" aria-pressed="<?= $saveState ?>"><?= ui_icon('save') ?><span data-save-text><?= $isSaved ? '已收藏' : '收藏' ?></span></button>
        <button class="btn line" type="button" data-share-copy="<?= e($shareUrl('copy')) ?>" data-share-slug="<?= e($article['slug']) ?>">复制链接</button>
    </div>
</div>
<div class="art">
    <div class="rail" aria-label="分享和收藏">
        <a class="ic" href="<?= e($shareX) ?>" target="_blank" rel="noopener" data-share-event="<?= e($article['slug']) ?>" aria-label="分享到 X">X</a>
        <a class="ic" href="<?= e($shareIn) ?>" target="_blank" rel="noopener" data-share-event="<?= e($article['slug']) ?>" aria-label="分享到 LinkedIn">in</a>
        <button class="ic save" type="button" data-save="<?= e($article['slug']) ?>" aria-pressed="<?= $saveState ?>" aria-label="收藏"><?= ui_icon('save') ?></button>
    </div>
    <div>
        <?php if ($mood['mood'] !== null): ?>
            <div class="signal rv"><b class="g<?= $mood['mood'] ?>"><?= e(article_mood_label($mood['mood'])) ?></b><span><?= e($mood['reason'] !== '' ? $mood['reason'] : '影响有好有坏，或暂不明确。') ?></span><small>仅供参考</small></div>
        <?php endif; ?>
        <div class="sum">
            <div class="k rv"><h2>一句话看懂</h2><p><?= e($article['brief']) ?></p></div>
            <div class="rv" style="--d:.1s"><h2>为什么重要</h2><p><?= e($article['why']) ?></p></div>
        </div>
        <?= $guide ? ui_guide($guide, (string) $article['slug']) : '' ?>
        <?php if (count($numbers) >= 2): ?>
            <div class="facts rv" style="--n:<?= count($numbers) ?>"><?php foreach ($numbers as $number): ?><div><b><?= e((string) $number['value']) ?></b><span><?= e((string) $number['label']) ?></span></div><?php endforeach; ?></div>
        <?php endif; ?>
    <?php if ($shortFormat && (trim((string) ($shortFormat['summary'] ?? '')) !== '' || !empty($shortFormat['bullets']))): ?>
        <section class="short-format-card" id="short-format">
            <div class="short-format-head">
                <span class="short-format-badge">60 秒看懂</span>
                <button type="button" class="short-format-copy" data-shortformat-copy>复制速读</button>
            </div>
            <?php if (trim((string) ($shortFormat['summary'] ?? '')) !== ''): ?>
                <p class="short-format-summary"><?= e((string) $shortFormat['summary']) ?></p>
            <?php endif; ?>
            <?php if (!empty($shortFormat['bullets'])): ?>
                <ul class="short-format-bullets">
                    <?php foreach ((array) $shortFormat['bullets'] as $b): ?>
                        <?php if (trim((string) $b) !== ''): ?><li><?= e((string) $b) ?></li><?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="short-format-meta">
                <?php if (trim((string) ($shortFormat['key_number'] ?? '')) !== ''): ?>
                    <div class="short-format-number">
                        <span>关键数字</span>
                        <strong><?= e((string) $shortFormat['key_number']) ?></strong>
                    </div>
                <?php endif; ?>
                <?php if (trim((string) ($shortFormat['risk_note'] ?? '')) !== ''): ?>
                    <div class="short-format-risk">
                        <span>注意</span>
                        <p><?= e((string) $shortFormat['risk_note']) ?></p>
                    </div>
                <?php endif; ?>
            </div>
            <textarea hidden data-shortformat-text><?php
                $sfText = '【60秒看懂】' . (string) $article['title'] . "\n\n";
                if (trim((string) ($shortFormat['summary'] ?? '')) !== '') { $sfText .= (string) $shortFormat['summary'] . "\n\n"; }
                foreach ((array) ($shortFormat['bullets'] ?? []) as $b) { if (trim((string) $b) !== '') { $sfText .= '· ' . (string) $b . "\n"; } }
                if (trim((string) ($shortFormat['key_number'] ?? '')) !== '') { $sfText .= "\n关键数字：" . (string) $shortFormat['key_number']; }
                if (trim((string) ($shortFormat['risk_note'] ?? '')) !== '') { $sfText .= "\n注意：" . (string) $shortFormat['risk_note']; }
                $sfText .= "\n\n" . $canonicalUrl;
                echo e($sfText);
            ?></textarea>
        </section>
    <?php endif; ?>

        <div class="art-body">
            <?php if (function_exists('monetize_body_has_affiliate') && monetize_body_has_affiliate((array) $article['body'])): ?>
                <p class="affiliate-disclosure"><?= e(monetize_affiliate_disclosure()) ?></p>
            <?php endif; ?>
            <?php $monetizeState = function_exists('monetize_new_state') ? monetize_new_state() : ['used' => [], 'count' => 0]; ?>
            <?php foreach ($article['body'] as $paragraph): ?>
                <p><?= function_exists('monetize_render_paragraph') ? monetize_render_paragraph((string) $paragraph, $monetizeState) : e($paragraph) ?></p>
            <?php endforeach; ?>
            <?= function_exists('monetize_sponsor_html') ? monetize_sponsor_html('article') : '' ?>
            <?= $isReviewed && function_exists('adsense_slot_html') ? adsense_slot_html('article') : '' ?>
            <?php if (!empty($article['is_premium'])): ?>
                <aside class="sponsor-slot"><strong><?= e((string) ($monetization['premium_label'] ?? '会员内容')) ?></strong><p><?= e((string) ($article['premium_excerpt'] ?: ($monetization['member_price_note'] ?? '当前仍对所有读者开放阅读。'))) ?></p></aside>
            <?php endif; ?>
            <?php if ($showChecklist): ?>
                <aside class="boxed">
                    <h2>刚到美国？先办这<?= checklist_item_count() ?>件钱事</h2>
                    <p>免费的《新移民理财清单》：SSN、信用、401(k)、报税和跨境汇款，每件都附官方来源。</p>
                    <form method="post" action="<?= e(url('checklist')) ?>#get" data-checklist-signup>
                        <div class="field"><input type="email" name="email" placeholder="你的邮箱" aria-label="邮箱" autocomplete="email" required><button class="btn" type="submit">打开清单</button></div>
                        <input type="hidden" name="from" value="<?= e((string) $article['category']) ?>">
                        <input type="hidden" name="ref" value="" data-referral-input>
                        <input type="text" name="website" tabindex="-1" autocomplete="off" class="nc-trap" aria-hidden="true">
                    </form>
                    <p class="fine">提交后马上打开清单，并订阅钱潮早报，每天一封，随时可退订。</p>
                </aside>
            <?php else: ?>
                <aside class="boxed">
                    <h2><?= e($newsletterCta['title']) ?></h2>
                    <p><?= e($newsletterCta['copy']) ?></p>
                    <form method="post" action="<?= e(url('api/newsletter/subscribe')) ?>" data-newsletter-form>
                        <div class="field"><input type="email" name="email" placeholder="你的邮箱" aria-label="邮箱" autocomplete="email" required><button class="btn" type="submit">免费订阅</button></div>
                        <input type="hidden" name="source" value="article-inline-<?= e($article['slug']) ?>">
                        <input type="hidden" name="ref" value="" data-referral-input>
                        <p class="form-message" data-form-message role="status"></p>
                    </form>
                </aside>
            <?php endif; ?>
            <span data-article-complete="<?= e($article['slug']) ?>"></span>
        </div>
        <p class="art-report"><a href="<?= e(url('copyright') . '?url=' . rawurlencode($canonicalUrl)) ?>" rel="nofollow">这篇用了你的作品？申请撤稿</a></p>
        <?php if ($reactionTypes): ?>
            <section class="react" data-reaction-bar data-article-id="<?= e((string) $articleDbId) ?>" data-slug="<?= e($article['slug']) ?>">
                <strong>这篇对你怎么样？</strong>
                <div class="reaction-bar-buttons">
                    <?php foreach ($reactionTypes as $key => $label): ?>
                        <?php $active = in_array($key, $reactionsActive, true); ?>
                        <button type="button" class="reaction-chip<?= $active ? ' is-active' : '' ?>" data-reaction="<?= e($key) ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>"><span><?= e($label) ?></span><span class="reaction-chip-count" data-reaction-count><?= (int) ($reactionCounts[$key] ?? 0) ?></span></button>
                    <?php endforeach; ?>
                </div>
                <p class="reaction-bar-foot" data-reaction-foot role="status" hidden>谢谢反馈，已记录。</p>
            </section>
        <?php endif; ?>
    </div>
    <aside class="side">
        <?php if ($tags): ?>
            <div class="ai rv"><h2>本文话题</h2><div class="tags"><?php foreach ($tags as $tag): ?><a href="<?= e(url('tag/' . $tag['slug'])) ?>"><?= e($tag['name']) ?></a><?php endforeach; ?></div></div>
        <?php endif; ?>
        <?php if ($isLife): ?>
            <?php $dates = life_deadlines(4); ?>
            <?php if ($dates): ?><div class="side-dates"><?= ui_head('接下来的日期', '', ['北美生活', 'life']) ?><?= ui_deadlines($dates) ?></div><?php endif; ?>
        <?php endif; ?>
        <?php if (!$showChecklist && ($guide['region'] ?? '') !== 'ca'): // those articles already carry the checklist form ?>
        <div class="poster rv">
            <?= ui_poster_picture('assets/img/art/newcomer-1.webp') ?>
            <h2>刚到美国？<br>先办这<?= checklist_item_count() ?>件钱事</h2>
            <p>免费《新移民理财清单》，每件都附官方来源。</p>
            <a class="btn" href="<?= e(url('checklist')) ?>?from=article">免费领取清单<?= ui_icon('go') ?></a>
        </div>
        <?php endif; ?>
    </aside>
</div>
</article>
<?php if ($relatedArticles): ?>
    <section class="after"><?= ui_head('接着读', '和这篇有关的新闻') ?><?= ui_grid($relatedArticles) ?></section>
<?php endif; ?>
