<?php
$en = $lang === 'en';
$htmlLang = $en ? 'en' : 'zh-CN';
$canonicalPath = $en ? 'copyright/en' : 'copyright';
$t = $en ? [
    'title' => 'Copyright and take-down requests',
    'desc' => 'If something on Money Tide uses your work, send us the link and we will review it.',
    'lead' => 'If an article, newsletter or picture on Money Tide uses your work, send us the link. We’ll review it and reply by email.',
    'other' => ['中文版', 'copyright'], 'cta' => 'Send a request',
    'how' => 'What happens next',
    'steps' => [['We review it', 'We compare our page with your original.'], ['We take it down', 'If your request is right, we remove the page, its picture, and our posts about it.'], ['We reply', 'You get an answer by email either way.']],
    'know' => 'Good to know',
    'rules' => ['Emails already sent to readers can’t be recalled.', 'Search engines may show an old copy until they visit the page again.'],
    'fix' => 'Found a mistake, or have a privacy concern? <a href="%s">Write to us here</a> instead.',
    'form' => 'Your request',
    'name' => 'Your name or organization', 'email' => 'Email', 'links' => 'Links to take down', 'links_hint' => 'Copy them from the address bar. One per line.',
    'original' => 'Your original work', 'original_hint' => 'A link to it, or a short description.',
    'confirm' => 'I own this work or act for its owner, and what I’ve written is true.', 'send' => 'Send request',
    'sent' => 'Request received', 'sent_text' => 'We’ll review it and reply to %s.', 'ref' => 'Your reference number is %d.',
    'errors' => ['name' => 'Enter your name or organization.', 'email' => 'Check the email address.', 'links' => 'Add at least one link.', 'original' => 'Tell us about your original work.', 'confirm' => 'Tick the box to confirm.', 'store' => 'Not sent. Try again in a minute.'],
] : [
    'title' => '版权与撤稿',
    'desc' => '如果钱潮的内容用了你的作品，把链接发给我们，我们会核对并处理。',
    'lead' => '如果钱潮的文章、早报或图片用了你的作品，请把链接发给我们。我们会核对，并用邮件回复你。',
    'other' => ['English', 'copyright/en'], 'cta' => '提交请求',
    'how' => '提交以后',
    'steps' => [['我们核对', '对照你的原作品和我们的页面。'], ['撤下内容', '情况属实，就撤下页面和配图，以及我们发过的相关帖子。'], ['回复你', '不管结果如何，都会用邮件告诉你。']],
    'know' => '先说清楚',
    'rules' => ['已经发到读者邮箱的邮件收不回来。', '搜索引擎可能会继续显示旧内容，直到它再次访问这个页面。'],
    'fix' => '发现内容有误，或者涉及隐私？请<a href="%s">在这里留言</a>。',
    'form' => '填写请求',
    'name' => '你的姓名或机构', 'email' => '邮箱', 'links' => '要撤下的链接', 'links_hint' => '从浏览器地址栏复制，一行一个。',
    'original' => '你的原作品', 'original_hint' => '原作品的链接，或者简单说明。',
    'confirm' => '我是权利人或受权利人委托，以上内容属实。', 'send' => '提交请求',
    'sent' => '已收到你的请求', 'sent_text' => '我们核对后，会回复到 %s。', 'ref' => '编号是 %d。',
    'errors' => ['name' => '请填写姓名或机构。', 'email' => '请检查邮箱地址。', 'links' => '请至少填一个链接。', 'original' => '请说明你的原作品。', 'confirm' => '请勾选确认。', 'store' => '没有提交成功，请过一分钟再试。'],
];
$pageTitle = $t['title'] . ' - 钱潮 Money Tide';
$pageDescription = $t['desc'];
$sent = $result !== null && $result['ok'];
$error = $result !== null && !$sent ? $result['error'] : '';
$old = static fn (string $key): string => $result !== null && is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$bad = static fn (string $key): string => $error === $key ? ' aria-invalid="true" aria-describedby="cr-error" autofocus' : '';
?>
<div<?= $en ? ' lang="en"' : '' ?> class="svc cr">
<header class="svc-top cr-top">
    <div>
        <h1><?= e($t['title']) ?></h1>
        <p><?= e($t['lead']) ?></p>
        <p class="svc-go"><?php if (!$sent): ?><a class="btn" href="#request"><?= e($t['cta']) ?></a><?php endif; ?><a class="btn line" href="<?= e(url($t['other'][1]) . ($link !== '' ? '?url=' . rawurlencode($link) : '')) ?>" lang="<?= $en ? 'zh-CN' : 'en' ?>"><?= e($t['other'][0]) ?></a></p>
    </div>
</header>

<section class="svc-block" id="request">
    <?php if ($sent): ?>
        <div role="status">
            <svg class="ord-ok" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M15 27l8 8 15-17"/></svg>
            <h2><?= e($t['sent']) ?></h2>
            <p><?= e(sprintf($t['sent_text'], trim($old('email')))) ?><?= $result['ref'] ? ' ' . e(sprintf($t['ref'], $result['ref'])) : '' ?></p>
        </div>
    <?php else: ?>
        <h2><?= e($t['form']) ?></h2>
        <?php if ($error !== ''): ?><div class="status-banner is-warning" role="alert" id="cr-error"><span><?= e($t['errors'][$error]) ?></span></div><?php endif; ?>
        <form class="cms-form" action="<?= e(url($canonicalPath)) ?>#request" method="post">
            <div class="cms-form-grid">
                <label><?= e($t['name']) ?><input type="text" name="name" maxlength="120" required autocomplete="name" value="<?= e($old('name')) ?>"<?= $bad('name') ?>></label>
                <label><?= e($t['email']) ?><input type="email" name="email" maxlength="190" required autocomplete="email" value="<?= e($old('email')) ?>"<?= $bad('email') ?>></label>
            </div>
            <label><?= e($t['links']) ?><textarea name="links" rows="2" maxlength="2000" required<?= $bad('links') ?>><?= e($old('links') !== '' ? $old('links') : $link) ?></textarea><small><?= e($t['links_hint']) ?></small></label>
            <label><?= e($t['original']) ?><textarea name="original" rows="4" maxlength="4000" required<?= $bad('original') ?>><?= e($old('original')) ?></textarea><small><?= e($t['original_hint']) ?></small></label>
            <label class="cr-check"><input type="checkbox" name="confirm" value="1" required<?= $old('confirm') !== '' ? ' checked' : '' ?><?= $bad('confirm') ?>><span><?= e($t['confirm']) ?></span></label>
            <input type="text" name="website" tabindex="-1" autocomplete="off" class="nc-trap" aria-hidden="true">
            <div class="cms-form-actions"><button class="btn" type="submit" data-busy><?= e($t['send']) ?></button></div>
        </form>
    <?php endif; ?>
</section>

<section class="svc-block">
    <h2><?= e($t['how']) ?></h2>
    <ol class="svc-steps"><?php foreach ($t['steps'] as [$name, $text]): ?><li class="rv"><h3><?= e($name) ?></h3><p><?= e($text) ?></p></li><?php endforeach; ?></ol>
</section>

<section class="svc-block">
    <h2><?= e($t['know']) ?></h2>
    <ul class="adv-rules"><?php foreach ($t['rules'] as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?></ul>
    <p class="cr-fix"><?= sprintf($t['fix'], e(url('contact'))) ?></p>
</section>
</div>
