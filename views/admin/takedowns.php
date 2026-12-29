<?php
$pageTitle = '版权与撤稿 - 钱潮 Money Tide';
$kinds = ['article' => '文章', 'issue' => '早报'];
$active = array_filter($records, static fn (array $r): bool => empty($r['restored_at']));
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>版权与撤稿</h1>
            <p>有人要求撤下内容时，在这里处理。撤下后可以恢复。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('copyright')) ?>" target="_blank" rel="noopener">看公开页面</a>
            <a class="ghost-link" href="<?= e(url('admin')) ?>">工作台</a>
        </div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner is-ready" role="status"><strong>提示</strong><span><?= e($flash) ?></span></div><?php endif; ?>

    <form class="td-find" method="get" action="<?= e(url('admin/takedowns')) ?>">
        <label for="td-q">要撤下哪一篇？</label>
        <div><input id="td-q" type="search" name="q" value="<?= e($query) ?>" placeholder="粘贴链接，或输入标题里的字"><button class="button" type="submit">查找</button></div>
    </form>
    <?php if ($query !== ''): ?>
        <?php if ($found): ?>
            <ul class="desk-list td-found">
                <?php foreach ($found as $item): ?>
                    <li class="desk-item"><a class="desk-link" href="<?= e(url('admin/takedowns/new') . '?' . $item['kind'] . '=' . $item['id']) ?>"><strong><?= e($item['title']) ?></strong><small><?= e($kinds[$item['kind']]) ?><?= $item['public'] ? '，公开中' : '，已不公开' ?></small></a></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="empty-state"><strong>没有找到</strong><p>换几个标题里的字，或者粘贴文章的完整链接。</p></div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($requests): ?>
        <h2>等你处理的请求</h2>
        <ul class="desk-list">
            <?php foreach ($requests as $m): ?>
                <li class="desk-item"><a class="desk-link" href="<?= e(url('admin/takedowns/new') . '?message=' . $m['id']) ?>"><strong><?= e((string) $m['name'] ?: (string) $m['email']) ?></strong><small><?= e(mb_strimwidth((string) preg_replace('/\s+/u', ' ', (string) $m['message']), 0, 150, '…', 'UTF-8')) ?></small><small><?= time_ago_html((string) $m['created_at']) ?></small></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h2>撤稿记录</h2>
    <?php if ($records): ?>
        <ul class="desk-list">
            <?php foreach ($records as $r): $open = takedown_open_steps($r); ?>
                <li class="desk-item"><a class="desk-link" href="<?= e(url('admin/takedowns/' . $r['id'])) ?>">
                    <strong><?= e($r['title']) ?></strong>
                    <small><?= e($kinds[$r['kind']] ?? '') ?>，<?= e(takedown_reasons()[$r['reason']] ?? '') ?><?= $r['requester'] !== '' ? '，' . e($r['requester']) : '' ?>，<?= time_ago_html((string) $r['created_at']) ?></small>
                    <em class="<?= $open ? 'is-high' : '' ?>"><?= !empty($r['restored_at']) ? '已恢复' : ($open ? '还有 ' . $open . ' 件事要你处理' : '已撤下') ?></em>
                </a></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="empty-state"><strong>还没有撤过内容</strong><p>撤下的文章和早报会记在这里，包括是谁要求的、为什么、什么时候。</p></div>
    <?php endif; ?>
</section>
