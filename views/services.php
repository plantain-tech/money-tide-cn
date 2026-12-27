<?php
$en = $lang === 'en';
$htmlLang = $en ? 'en' : 'zh-CN';
$canonicalPath = $en ? 'services/en' : 'services';
$t = $en ? [
    'title' => 'Chinese content for your business',
    'desc' => 'Four Chinese articles a month for businesses with Chinese-speaking customers. $250 a month, cancel any time.',
    'lead' => 'Your Chinese-speaking customers search and read in Chinese. We write the articles that answer their questions, so they find you and understand what you do.',
    'cta' => 'Ask for a sample', 'other' => ['中文版', 'services'],
    'price' => 'per month', 'price_note' => 'Paid monthly by invoice. Cancel any time.',
    'get' => 'What you get every month',
    'items' => [
        ['4 articles in Simplified Chinese', 'About 800 characters each, on topics you choose. Use them on your website or in your emails.'],
        ['A short post for each article', 'Ready to paste into WeChat, Xiaohongshu or X.'],
        ['One week as a sponsor on Money Tide', 'Your business shown in our newsletter and articles, clearly labelled as sponsored.'],
        ['One round of changes per article', 'You approve every article before it is used.'],
    ],
    'how' => 'How it works',
    'steps' => [['Tell us your topics', 'Send the questions your Chinese-speaking customers ask most.'], ['Read a free sample', 'We write one article first. If you don’t like it, you owe nothing.'], ['Get an article a week', 'You check the facts about your business, then use it.']],
    'who' => 'A good fit for', 'who_text' => 'Accountants and tax preparers, lawyers, insurance and real estate agents, clinics, and other businesses in the US with Chinese-speaking customers.',
    'honest' => 'What to know first', 'rules' => ['Articles are drafted with AI and checked by a human editor before you get them.', 'For tax, legal or medical topics, you or your professional confirm the content before it is published.', 'Money Tide is new and still small. We don’t promise a number of readers or customers.', 'Paid work never affects our news coverage.'],
    'sample' => 'See our writing: the free <a href="%s">newcomer money checklist</a> (in Chinese), with an official source for every item.',
    'form' => 'Ask for a free sample', 'name' => 'Business name', 'email' => 'Email', 'message' => 'What does your business do, and what do customers ask most?', 'send' => 'Send', 'sent' => 'Sent. We’ll reply by email.', 'fail' => 'Not sent. Check your email address and write at least a few words, then try again.',
] : [
    'title' => '替您写给华人客户看的中文文章',
    'desc' => '每月 4 篇中文文章，配社交短文，适合有华人客户的美国企业。每月 $250，随时可停。',
    'lead' => '华人客户用中文搜索，也更愿意读中文。我们把他们最常问的问题写成文章，让他们找到您，也看懂您的服务。',
    'cta' => '免费要一篇样稿', 'other' => ['English', 'services/en'],
    'price' => '每月', 'price_note' => '按月开账单付款，随时可停。',
    'get' => '每个月包含',
    'items' => [
        ['4 篇简体中文文章', '每篇约 800 字，主题由您定。可以放在您的网站上，也可以发给客户。'],
        ['每篇配一段社交短文', '可以直接贴到微信、小红书或 X。'],
        ['在钱潮做一周赞助商', '展示在早报邮件和文章页，并标明「赞助」。'],
        ['每篇修改一轮', '每篇都由您确认后再使用。'],
    ],
    'how' => '怎么合作',
    'steps' => [['告诉我们主题', '把华人客户最常问的问题发给我们。'], ['先看免费样稿', '我们先写一篇。不满意，不用付钱。'], ['每周收到一篇', '您核对和业务有关的内容，然后使用。']],
    'who' => '适合谁', 'who_text' => '在美国有华人客户的会计师和报税师、律师、保险和地产经纪、诊所，以及其他企业。',
    'honest' => '先说清楚', 'rules' => ['文章由智能体起草，人工编辑核对后再交给您。', '涉及税务、法律或医疗的内容，发布前请由您或专业人士确认。', '钱潮刚起步，规模还小。我们不承诺读者数或客户数。', '付费合作不影响钱潮的新闻报道。'],
    'sample' => '想看我们写的东西，可以读免费的<a href="%s">《新移民理财清单》</a>，每件事都附官方来源。',
    'form' => '免费要一篇样稿', 'name' => '公司名称', 'email' => '邮箱', 'message' => '您做什么业务？华人客户最常问什么？', 'send' => '发送', 'sent' => '已发送，我们会用邮件回复您。', 'fail' => '没有发送。请检查邮箱，并多写几个字，再试一次。',
];
$pageTitle = $t['title'] . ' - 钱潮 Money Tide';
$pageDescription = $t['desc'];
$inquiry = is_array($inquiryResult ?? null) ? $inquiryResult : null;
$sent = $inquiry && !empty($inquiry['ok']);
$old = static fn (string $key): string => $inquiry && !$sent && is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$schema = ['@context' => 'https://schema.org', '@type' => 'Service', 'name' => $t['title'], 'description' => $t['desc'], 'url' => canonical_url($canonicalPath), 'areaServed' => 'US',
    'provider' => ['@type' => 'Organization', 'name' => '钱潮 Money Tide', 'url' => canonical_url()],
    'offers' => ['@type' => 'Offer', 'price' => '250', 'priceCurrency' => 'USD']];
?>
<div<?= $en ? ' lang="en"' : '' ?> class="svc">
<header class="svc-top">
    <div>
        <h1><?= e($t['title']) ?></h1>
        <p><?= e($t['lead']) ?></p>
        <p class="svc-go"><a class="btn" href="#inquire"><?= e($t['cta']) ?></a><a class="btn line" href="<?= e(url($t['other'][1])) ?>" lang="<?= $en ? 'zh-CN' : 'en' ?>"><?= e($t['other'][0]) ?></a></p>
    </div>
    <div class="svc-price"><b>$250</b><span><?= e($t['price']) ?></span><p><?= e($t['price_note']) ?></p></div>
</header>

<section class="svc-block">
    <h2><?= e($t['get']) ?></h2>
    <div class="svc-items"><?php foreach ($t['items'] as [$name, $text]): ?><div class="rv"><h3><?= e($name) ?></h3><p><?= e($text) ?></p></div><?php endforeach; ?></div>
</section>

<section class="svc-block">
    <h2><?= e($t['how']) ?></h2>
    <ol class="svc-steps"><?php foreach ($t['steps'] as [$name, $text]): ?><li class="rv"><h3><?= e($name) ?></h3><p><?= e($text) ?></p></li><?php endforeach; ?></ol>
</section>

<section class="svc-block svc-two">
    <div><h2><?= e($t['who']) ?></h2><p><?= e($t['who_text']) ?></p><p><?= sprintf($t['sample'], e(url('checklist'))) ?></p></div>
    <div><h2><?= e($t['honest']) ?></h2><ul class="adv-rules"><?php foreach ($t['rules'] as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?></ul></div>
</section>

<section class="svc-block" id="inquire">
    <h2><?= e($t['form']) ?></h2>
    <?php if ($inquiry): ?><div class="status-banner <?= $sent ? 'is-ready' : 'is-warning' ?>" role="status"><span><?= e($sent ? $t['sent'] : $t['fail']) ?></span></div><?php endif; ?>
    <?php if (!$sent): ?>
        <form class="cms-form" action="<?= e(url($canonicalPath)) ?>#inquire" method="post">
            <div class="cms-form-grid">
                <label><?= e($t['name']) ?><input type="text" name="name" maxlength="80" value="<?= e($old('name')) ?>" autocomplete="organization"></label>
                <label><?= e($t['email']) ?><input type="email" name="email" required value="<?= e($old('email')) ?>" autocomplete="email"></label>
            </div>
            <label><?= e($t['message']) ?><textarea name="message" rows="5" required minlength="5"><?= e($old('message')) ?></textarea></label>
            <input type="text" name="website" tabindex="-1" autocomplete="off" class="nc-trap" aria-hidden="true">
            <div class="cms-form-actions"><button class="btn" type="submit"><?= e($t['send']) ?></button></div>
        </form>
    <?php endif; ?>
</section>
</div>
