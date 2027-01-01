<?php
$pageTitle = '公司与人名 - 钱潮 Money Tide';
$list = company_index()['list'];
$on = company_names_on();
$hits = $query === '' ? [] : array_values(array_filter($list, static fn (array $c): bool => mb_stripos(implode(' ', [$c['en'], ...$c['codes'], ...$c['zh'], ...$c['latin']]), $query, 0, 'UTF-8') !== false));
$personHits = [];
if ($query !== '') {
    foreach (person_index()['zh'] as $zh => $p) {
        if (mb_stripos($zh . ' ' . $p['en'], $query, 0, 'UTF-8') !== false) {
            $personHits[$p['en']][] = $zh;
        }
    }
}
$here = url('admin/company-names');
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>公司与人名</h1>
            <p>文章、早报和社交文案里的公司，第一次出现时自动标上英文名和美股代码，例如：英伟达 (Nvidia, NVDA)。人名标上英文名，例如：迈克尔·戴尔 (Michael Dell)。标题只加代码。</p>
        </div>
        <div class="admin-actions"><a class="ghost-link" href="<?= e(url('admin')) ?>">工作台</a></div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner is-ready" role="status"><strong>提示</strong><span><?= e($flash) ?></span></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="status-banner is-warning" role="alert"><strong>没有保存</strong><span><?= e($error) ?></span></div><?php endif; ?>

    <div class="status-banner <?= $on ? 'is-ready' : 'is-warning' ?>">
        <strong><?= !$on ? '已停用' : ($state['done'] !== '' ? '旧内容已全部补上' : '正在补旧内容') ?></strong>
        <span><?php if (!$on): ?>新文章不会自动标注。<?php else: ?>看了 <?= number_format($state['looked']) ?> 条，改了 <?= number_format($state['changed']) ?> 条<?= $state['done'] !== '' ? '，' . e(beijing_time($state['done'], 'n月j日 H:i')) . '（北京时间）完成。' : '。每小时自动继续，也可以现在就补。' ?><?php endif; ?></span>
        <?php if (!$on || $state['done'] === ''): ?>
            <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="<?= $on ? 'scan' : 'on' ?>"><button class="button button-small" type="submit"><?= $on ? '现在就补' : '重新启用' ?></button></form>
        <?php endif; ?>
    </div>

    <form class="td-find" method="get" action="<?= e($here) ?>">
        <label for="cn-q">查公司或人名</label>
        <div><input id="cn-q" type="search" name="q" value="<?= e($query) ?>" placeholder="例如 博通、AVGO、黄仁勋"><button class="button" type="submit">查找</button></div>
    </form>
    <?php if ($query !== ''): ?>
        <?php if ($hits || $personHits): ?>
            <ul class="desk-list td-found">
                <?php foreach (array_slice($hits, 0, 30) as $c): ?>
                    <li class="desk-item cn-row"><strong><?= e($c['zh'] ? implode('、', $c['zh']) : $c['en']) ?></strong><span><?= e($c['en']) ?></span><code><?= e($c['codes'][0] ?? '没有美股代码') ?></code></li>
                <?php endforeach; ?>
                <?php foreach (array_slice($personHits, 0, 30, true) as $en => $names): ?>
                    <li class="desk-item cn-row"><strong><?= e(implode('、', $names)) ?></strong><span><?= e($en) ?></span><code>人名</code></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="empty-state"><strong>名单里没有「<?= e($query) ?>」</strong><p>可以在下面补充。</p></div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($missing): ?>
        <h2>还缺英文名的人</h2>
        <p>名单和原文里都没有找到。点“填写”补上。</p>
        <ul class="desk-list">
            <?php foreach ($missing as $p): ?>
                <li class="desk-item cn-row"><strong><?= e($p['zh']) ?></strong><span><?php if ($p['article_id']): ?><a href="<?= e(url('admin/articles/' . (int) $p['article_id'] . '/edit')) ?>" target="_blank" rel="noopener">看文章</a><?php endif; ?></span><a href="<?= e($here . '?' . http_build_query(['pzh' => $p['zh']])) ?>#person">填写</a>
                    <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="remove-person"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="link-button" type="submit">不是人名</button></form></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h2 id="person">补充一个人名</h2>
    <form class="cms-form cn-add cn-two" method="post" action="<?= e($here) ?>#person">
        <input type="hidden" name="op" value="add-person">
        <label><span>中文名</span><input name="pzh" required maxlength="40" value="<?= e($form['pzh']) ?>" placeholder="文章里的写法，例如 迈克尔·戴尔"></label>
        <label><span>英文名</span><input name="pen" required maxlength="60" value="<?= e($form['pen']) ?>" placeholder="Michael Dell"></label>
        <button class="button" type="submit">加入名单</button>
    </form>
    <?php if ($people): ?>
        <h2>你补充的人名</h2>
        <ul class="desk-list">
            <?php foreach ($people as $p): ?>
                <li class="desk-item cn-row"><strong><?= e($p['zh']) ?></strong><span><?= e($p['en']) ?></span>
                    <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="remove-person"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="link-button" type="submit">移除</button></form></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($learned): ?>
        <details class="cn-off"><summary>从原文找到的人名（<?= count($learned) ?>）</summary>
            <ul class="desk-list">
                <?php foreach ($learned as $p): ?>
                    <li class="desk-item cn-row"><strong><?= e($p['zh']) ?></strong><span><?= e($p['en']) ?></span><a href="<?= e($here . '?' . http_build_query(['pzh' => $p['zh'], 'pen' => $p['en']])) ?>#person">改正</a></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <h2 id="add">补充一家公司</h2>
    <form class="cms-form cn-add" method="post" action="<?= e($here) ?>#add">
        <input type="hidden" name="op" value="add">
        <label><span>中文名</span><input name="zh" required maxlength="20" value="<?= e($form['zh']) ?>" placeholder="文章里的写法，例如 博通"></label>
        <label><span>英文名</span><input name="en" required maxlength="50" value="<?= e($form['en']) ?>" placeholder="Broadcom"></label>
        <label><span>美股代码</span><input name="code" maxlength="6" value="<?= e($form['code']) ?>" placeholder="AVGO" autocapitalize="characters"><small>没有在美国上市就留空。代码会和美股名单核对。</small></label>
        <button class="button" type="submit">加入名单</button>
    </form>

    <h2>你补充的公司</h2>
    <?php if ($custom): ?>
        <ul class="desk-list">
            <?php foreach ($custom as $c): ?>
                <li class="desk-item cn-row"><strong><?= e($c['zh']) ?></strong><span><?= e($c['en']) ?></span><code><?= e($c['code'] !== '' ? $c['code'] : '没有美股代码') ?></code>
                    <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="remove"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="link-button" type="submit">移除</button></form></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="empty-state"><strong>还没有补充过</strong><p>名单里已有 <?= count($list) ?> 家公司。审稿时发现缺少代码的公司，会提示你加进来。</p></div>
    <?php endif; ?>

    <?php if ($on || $left > 0): ?>
        <details class="cn-off"><summary>停用并还原</summary>
            <p>停止自动标注，并把补过的旧内容改回原样。之后你改过的文章不会动。</p>
            <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="off"><button class="button button-danger" type="submit" data-confirm="停用自动标注？" data-confirm-sub="补过的旧内容会改回原样。以后可以重新启用。" data-confirm-title="停用并还原" data-confirm-confirm="停用并还原">停用并还原</button></form>
        </details>
    <?php endif; ?>
</section>
