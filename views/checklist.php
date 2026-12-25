<?php
$sections = checklist_sections();
$total = checklist_item_count();
$pageTitle = '新移民理财清单（美国）- 免费领取 | 钱潮 Money Tide';
$pageDescription = '刚到美国，钱的事从哪开始？' . $total . ' 件事按时间排好：SSN、信用、401(k)、报税、FBAR、跨境汇款，每件都附官方来源。';
$ogImage = app_url('assets/img/og-checklist.png?v=1');
$error = (string) ($signupError ?? '');
$typed = $error !== '' && is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
$samples = [];
foreach ($sections as $section) {
    foreach ($section['items'] as $item) {
        if (in_array($item['id'], ['f3520', 'remit', 'credit'], true)) {
            $samples[] = $item;
        }
    }
}
?>
<section class="nc-hero">
    <?= ui_poster_picture('assets/img/art/newcomer-1.webp', true) ?>
    <div class="nc-hero-copy">
        <h1>刚到美国，<br>钱的事从哪开始？</h1>
        <p>《新移民理财清单》把 <?= $total ?> 件事按时间排好，从开户、信用到报税和跨境汇款。每件都附官方来源。</p>
        <ul class="nc-points">
            <li>已更新 2027 年数字</li>
            <li>按绿卡、工作签证、留学生筛选</li>
            <li>可以在线打勾，也可以打印</li>
        </ul>
    </div>
    <div class="nc-card" id="get">
        <h2>免费领取</h2>
        <form method="post" action="<?= e(url('checklist')) ?>#get" class="nc-form" data-checklist-signup>
            <label for="nc-email">邮箱</label>
            <input id="nc-email" type="email" name="email" required autocomplete="email" placeholder="you@example.com" value="<?= e($typed) ?>"<?= $error !== '' ? ' aria-invalid="true" aria-describedby="nc-error"' : '' ?>>
            <?php if ($error !== ''): ?><p class="nc-error" id="nc-error" role="alert"><?= e($error) ?></p><?php endif; ?>
            <input type="hidden" name="from" value="<?= e((string) ($from ?? '')) ?>">
            <input type="hidden" name="ref" value="" data-referral-input>
            <input type="text" name="website" tabindex="-1" autocomplete="off" class="nc-trap" aria-hidden="true">
            <button class="button full-width" type="submit">打开清单</button>
        </form>
        <p class="nc-fine">提交后马上就能看，邮箱里也会收到链接。同时会为你订阅钱潮早报，每天一封，随时可退订。<a href="<?= e(url('privacy')) ?>">隐私政策</a></p>
        <?php if (!empty($hasAccess)): ?><p class="nc-fine"><a class="text-link" href="<?= e(url('checklist/read')) ?>">已经领过？直接打开</a></p><?php endif; ?>
    </div>
</section>

<section class="nc-section">
    <h2>清单里有什么</h2>
    <ol class="nc-stages">
        <?php foreach ($sections as $section): ?>
            <li>
                <span class="nc-when"><?= e($section['when']) ?></span>
                <strong><?= e($section['title']) ?></strong>
                <span><?= e(implode('、', array_column($section['items'], 'short'))) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="nc-section">
    <h2>先看三条</h2>
    <div class="nc-samples">
        <?php foreach ($samples as $item): ?>
            <article>
                <h3><?= e($item['title']) ?></h3>
                <p><?= e($item['text']) ?></p>
                <p class="nc-src">来源：<a href="<?= e($item['sources'][0][1]) ?>" target="_blank" rel="noopener"><?= e($item['sources'][0][0]) ?></a></p>
            </article>
        <?php endforeach; ?>
    </div>
    <p><a class="button" href="#get">领取全部 <?= $total ?> 条</a></p>
    <p class="nc-fine">清单由 AI 协助整理，数字已在 <?= e(CHECKLIST_CHECKED_ON) ?> 与官方资料核对，未经税务师审阅。内容仅供参考，不构成税务、法律或投资建议。</p>
</section>
