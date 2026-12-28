<?php
// A paying customer's own page: status, topics, billing. Reached only by its secret link.
$en = $order['lang'] === 'en';
$htmlLang = $en ? 'en' : 'zh-CN';
$noindex = true;
$privatePage = true; // no analytics: the address itself is the key
$canonicalPath = $en ? 'services/en' : 'services';
$t = $en ? [
    'title' => 'Your order', 'thanks' => 'Payment complete. Thank you.', 'lead' => 'Tell us what your Chinese-speaking customers ask, and we start writing.',
    'wait' => 'Your bank is still processing the payment. We’ll email you when it’s done.',
    'steps' => ['Payment complete', 'Tell us your topics', 'Get an article a week'],
    'form' => 'What should we write about?', 'topics' => 'What do customers ask most?', 'topics_hint' => 'One question per line. Four is a good start.',
    'website' => 'Your website (optional)', 'rules' => 'Anything we must not say? (optional)', 'save' => 'Send topics', 'update' => 'Save changes',
    'saved' => 'Saved. We’ll email you the first article when it’s ready for you to check.', 'missing' => 'Not saved. Write at least one question.',
    'plan' => 'Your plan', 'month' => 'a month', 'manage' => 'Change card, invoices or cancel', 'manage_note' => 'Opens Stripe’s secure page. If you cancel, you won’t be charged again, and this month’s articles still arrive. If we don’t deliver a month’s articles, we refund that month.',
    'manage_fail' => 'The billing page didn’t open. Try again in a minute, or reply to our email.', 'keep' => 'This page is private. The link is in your confirmation email, so please don’t share it.',
] : [
    'title' => '您的订单', 'thanks' => '付款完成，谢谢您。', 'lead' => '告诉我们华人客户最常问什么，我们就开始写。',
    'wait' => '银行还在处理这笔付款，完成后我们会发邮件通知您。',
    'steps' => ['付款完成', '告诉我们主题', '每周收到一篇'],
    'form' => '想让我们写什么？', 'topics' => '客户最常问的问题', 'topics_hint' => '一行写一个，先写 4 个就够了。',
    'website' => '您的网站（选填）', 'rules' => '有什么不能写？（选填）', 'save' => '提交主题', 'update' => '保存修改',
    'saved' => '已保存。第一篇写好后，我们会发邮件请您核对。', 'missing' => '没有保存，请至少写一个问题。',
    'plan' => '您的方案', 'month' => '每月', 'manage' => '换卡、下载发票或取消', 'manage_note' => '会打开 Stripe 的安全页面。取消后不再扣款，本月的文章照常交付。如果我们没有交付当月的文章，退还当月费用。',
    'manage_fail' => '账单页面没有打开。请过一分钟再试，或直接回复我们的邮件。', 'keep' => '这个页面只属于您。链接在确认邮件里，请不要转发。',
];
$pageTitle = $t['title'] . ' - 钱潮 Money Tide';
$pageDescription = '';
[$state, $tone] = service_order_state($order, $en);
$hasTopics = trim((string) $order['topics']) !== '';
$paid = in_array($order['status'], ['active', 'trialing'], true);
$step = $paid ? ($hasTopics ? 2 : 1) : 0;
$field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : (string) ($order[$key] ?? '');
?>
<div class="svc ord"<?= $en ? ' lang="en"' : '' ?>>
<header class="ord-top">
    <?php if ($paid && !$hasTopics): ?><svg class="ord-ok" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="m15 27 8 8 15-17"/></svg><?php endif; ?>
    <h1><?= e($paid && !$hasTopics ? $t['thanks'] : $t['title']) ?></h1>
    <p><?= e(!$paid && $tone === 'wait' ? $t['wait'] : ($hasTopics ? $state : $t['lead'])) ?></p>
</header>

<?php if (!$order['live']): ?><div class="status-banner"><strong>测试订单</strong><span>没有真的扣款。</span></div><?php endif; ?>
<?php if ($notice !== ''): ?><div class="status-banner<?= $notice === 'saved' ? ' is-ready' : '' ?>" role="status"><span><?= e($t[$notice]) ?></span></div><?php endif; ?>

<ol class="ord-steps"><?php foreach ($t['steps'] as $i => $name): ?><li class="<?= $i < $step ? 'done' : ($i === $step ? 'now' : '') ?>"<?= $i === $step ? ' aria-current="step"' : '' ?>><span><?= e($name) ?></span></li><?php endforeach; ?></ol>

<div class="ord-grid">
    <section>
        <h2><?= e($t['form']) ?></h2>
        <form class="cms-form" method="post" action="<?= e(url('services/order/' . $order['token'])) ?>">
            <label><?= e($t['topics']) ?><small><?= e($t['topics_hint']) ?></small><textarea name="topics" rows="6" maxlength="4000" required><?= e($field('topics')) ?></textarea></label>
            <label><?= e($t['website']) ?><input type="text" name="website" maxlength="255" inputmode="url" autocomplete="url" value="<?= e($field('website')) ?>"></label>
            <label><?= e($t['rules']) ?><textarea name="rules" rows="3" maxlength="2000"><?= e($field('rules')) ?></textarea></label>
            <div class="cms-form-actions"><button class="btn" type="submit"><?= e($hasTopics ? $t['update'] : $t['save']) ?></button></div>
        </form>
    </section>
    <aside class="ord-plan">
        <h2><?= e($t['plan']) ?></h2>
        <p class="cost"><b>$<?= e(number_format($order['amount'] / 100, $order['amount'] % 100 ? 2 : 0)) ?></b> <?= e($t['month']) ?></p>
        <p class="ord-state is-<?= e($tone) ?>"><?= e($state) ?></p>
        <form method="post" action="<?= e(url('services/order/' . $order['token'] . '/billing')) ?>"><button class="btn line" type="submit" data-busy><?= e($t['manage']) ?></button></form>
        <p class="note"><?= e($t['manage_note']) ?></p>
        <p class="note"><?= e($t['keep']) ?></p>
    </aside>
</div>
</div>
