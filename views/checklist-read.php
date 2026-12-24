<?php
$sections = checklist_sections();
$audiences = checklist_audiences();
$total = checklist_item_count();
$pageTitle = '新移民理财清单（美国）- 钱潮 Money Tide';
$pageDescription = '美国新移民的 ' . $total . ' 件理财事项。';
$canonicalUrl = canonical_url('checklist');
$ogImage = app_url('assets/img/og-checklist.png?v=1');
$welcome = (string) ($welcome ?? '');
$deadlines = checklist_deadlines();
$outdated = date('Y-m-d') > CHECKLIST_VALID_UNTIL;
?>
<div class="nc-read" data-checklist<?= $welcome !== '' ? ' data-checklist-welcome' : '' ?>>
    <?php if ($welcome !== ''): ?>
        <div class="nc-banner" role="status">
            <?= $welcome === 'sent' ? '订阅成功，清单链接已发到你的邮箱。没看到的话，请查看垃圾邮件。' : '订阅成功。邮件暂时没有发出，请先收藏这个页面。' ?>
        </div>
    <?php endif; ?>
    <?php if ($outdated): ?>
        <div class="nc-banner is-old" role="status">这份清单最后核对于 <?= e(CHECKLIST_CHECKED_ON) ?>，部分金额可能已经变化，请以官方来源为准。</div>
    <?php endif; ?>

    <header class="nc-read-head">
        <h1>新移民理财清单（美国）</h1>
        <p>按时间从上往下做，做完一件勾一件。进度只保存在这台设备的浏览器里。</p>
        <div class="nc-tools">
            <div class="nc-filter" role="group" aria-label="按身份筛选">
                <button type="button" data-checklist-filter="all" aria-pressed="true">全部</button>
                <?php foreach ($audiences as $key => $label): ?>
                    <button type="button" data-checklist-filter="<?= e($key) ?>" aria-pressed="false"><?= e($label) ?></button>
                <?php endforeach; ?>
            </div>
            <button type="button" class="text-link nc-print" data-checklist-print>打印或存为 PDF</button>
        </div>
    </header>

    <div class="nc-progress">
        <span data-checklist-count aria-live="polite">已完成 0 / <?= $total ?></span>
        <div class="nc-bar"><i data-checklist-bar></i></div>
    </div>

    <?php if ($deadlines): ?>
        <section class="nc-dates">
            <h2>接下来的重要日期</h2>
            <dl>
                <?php foreach ($deadlines as [$date, $text]): ?>
                    <div><dt><?= e((new DateTimeImmutable($date))->format('Y 年 n 月 j 日')) ?></dt><dd><?= e($text) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>
    <?php endif; ?>

    <?php foreach ($sections as $section): ?>
        <section class="nc-group" data-checklist-group>
            <h2><?= e($section['title']) ?> <span class="nc-when"><?= e($section['when']) ?></span></h2>
            <?php foreach ($section['items'] as $item): ?>
                <article class="nc-item" data-who="<?= e(implode(' ', $item['who'])) ?>">
                    <input type="checkbox" id="nc-<?= e($item['id']) ?>" value="<?= e($item['id']) ?>" data-checklist-item>
                    <div>
                        <h3><label for="nc-<?= e($item['id']) ?>"><?= e($item['title']) ?></label></h3>
                        <p><?= e($item['text']) ?></p>
                        <p class="nc-src">
                            <?php foreach ($item['sources'] as [$name, $href]): ?>
                                <a href="<?= e($href) ?>" target="_blank" rel="noopener"><?= e($name) ?></a>
                            <?php endforeach; ?>
                        </p>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <section class="nc-group">
        <h2>2027 年数字速查</h2>
        <table class="nc-table">
            <tbody>
                <?php foreach (checklist_numbers() as [$label, $value, $href]): ?>
                    <tr><th scope="row"><?= e($label) ?></th><td><?= e($value) ?></td><td><a href="<?= e($href) ?>" target="_blank" rel="noopener" aria-label="<?= e($label) ?>的来源">来源</a></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="nc-share">
        <h2>有朋友也刚到美国？</h2>
        <button class="button" type="button" data-share-copy="<?= e(canonical_url('checklist?from=share')) ?>">复制清单链接</button>
        <a class="text-link" href="<?= e(url('checklist')) ?>">还没订阅？免费订阅钱潮早报</a>
    </section>

    <p class="nc-fine">清单由 AI 协助整理，数字已在 <?= e(CHECKLIST_CHECKED_ON) ?> 与官方资料核对，未经税务师审阅。各人情况不同，做决定前请咨询 CPA、EA 或律师。内容不构成税务、法律或投资建议。发现错误请<a href="<?= e(url('contact')) ?>">告诉我们</a>。</p>
</div>
