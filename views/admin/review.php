<?php
$pageTitle = '审稿 - 钱潮 Money Tide';
$payload = (array) $draft['draft_payload'];
$id = (int) $draft['id'];
$isOpen = !in_array((string) $draft['status'], ['converted', 'accepted', 'rejected'], true);
$flags = (array) ($review['flags'] ?? []);
$order = ['high' => 0, 'medium' => 1, 'low' => 2];
usort($flags, static fn (array $a, array $b): int => ($order[$a['severity'] ?? ''] ?? 1) <=> ($order[$b['severity'] ?? ''] ?? 1));
$signal = draft_signal($payload);
$fillSignal = $isOpen && draft_needs_signal($payload);
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>审稿</h1>
            <p><?= e($categoryName) ?>，<?= time_ago_html($draft['created_at']) ?>写好。今天已批准 <?= $approvedToday ?> 篇，还有 <?= $waiting ?> 篇待审。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('admin/review-queue')) ?>">返回审稿台</a>
            <?php if ($isOpen && user_has_role(['admin'])): ?><a class="ghost-link" href="<?= e(url('admin/reviewers/invite') . '?items[]=draft:' . $id) ?>">请人看这篇</a><?php endif; ?>
            <?php if ($isOpen): ?><a class="ghost-link" href="<?= e($nextUrl) ?>">先看下一篇</a><?php endif; ?>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="status-banner is-error" role="alert"><strong>还没发布</strong><span><?= e($error) ?></span></div>
    <?php elseif ($flash !== ''): ?>
        <div class="status-banner is-ready" role="status"><strong>提示</strong><span><?= e($flash) ?></span><?php if (($done = (int) ($_GET['done'] ?? 0)) > 0 && xhs_topic($done) !== ''): ?><a class="button button-small button-ghost" href="<?= e(url('admin/articles/' . $done . '/xiaohongshu')) ?>">做成小红书文件</a><?php endif; ?><?php if ($undo > 0): ?><form method="post" action="<?= e(url('admin/review-queue')) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $undo ?>"><button class="button button-small button-ghost" type="submit">撤销退回</button></form><?php endif; ?></div>
    <?php endif; ?>
    <?php if (!$isOpen): ?>
        <div class="status-banner is-warning"><strong>这篇已经处理过了</strong><span><?= (string) $draft['status'] === 'rejected' ? '已退回，不会发布。' : '已发布或转为文章，请在文章管理里修改。' ?></span><?php if ((string) $draft['status'] === 'rejected'): ?><form method="post" action="<?= e(url('admin/review-queue')) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $id ?>"><button class="button button-small" type="submit">恢复到审稿台</button></form><?php endif; ?></div>
    <?php endif; ?>

    <div class="review-page">
        <form class="review-form" id="review-form" method="post" action="<?= e(url('admin/review/' . $id)) ?>" data-review-form>
            <?php foreach ($fields as $key => [$label, $rows, $max]): ?>
                <?php if ($key === 'guide_deadline_label'): ?>
                    <div class="review-guide">
                        <label>适用地区<select name="guide_region"<?= $isOpen ? '' : ' disabled' ?>><?php foreach (LIFE_REGIONS as $value => $name): ?><option value="<?= e($value) ?>"<?= draft_field_text($payload, 'guide_region') === $value ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
                        <label>截止日期（没有就留空）<input type="date" name="guide_deadline" value="<?= e(draft_field_text($payload, 'guide_deadline')) ?>"<?= $isOpen ? '' : ' readonly' ?>></label>
                    </div>
                    <p class="signal-note">日期会在文章、首页和北美生活页倒计时，请对照来源再看一眼。</p>
                <?php endif; ?>
                <?php if ($key === 'signal_reason'): ?>
                    <fieldset class="review-signal"<?= $fillSignal ? ' data-signal-url="' . e(url('admin/review/' . $id . '/signal')) . '"' : '' ?>><legend>对市场的影响</legend>
                        <?php foreach (['good' => '利好', 'neutral' => '中性', 'bad' => '利空'] as $value => $name): ?>
                            <label><input type="radio" name="market_signal" value="<?= $value ?>"<?= $signal === $value ? ' checked' : '' ?><?= $isOpen ? '' : ' disabled' ?>><?= $name ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="signal-note" data-signal-note role="status"><?= !$isOpen ? '' : ($fillSignal ? 'AI 正在填写…' : (draft_field_text($payload, 'signal_reason') !== '' ? '已填好，请核对，可以改。' : '')) ?></p>
                <?php endif; ?>
                <label for="f-<?= e($key) ?>"><?= e($label) ?><?php if ($key === 'body'): ?> <small>空一行就是新的一段</small><?php endif; ?></label>
                <textarea id="f-<?= e($key) ?>" name="<?= e($key) ?>" rows="<?= (int) $rows ?>" maxlength="<?= (int) $max ?>"<?= $isOpen ? '' : ' readonly' ?>><?= e(draft_field_text($payload, $key)) ?></textarea>
            <?php endforeach; ?>
        </form>

        <aside class="review-side">
            <?php if ($autoCheck && in_array($autoCheck['result'], ['held', 'same'], true)): ?>
                <h2>没有自动发布的原因</h2>
                <ul class="rv-said"><li class="is-fix"><strong><?= e($autoCheck['reason']) ?></strong></li>
                    <?php foreach ($autoCheck['problems'] as $p): ?><li><strong><?= e((string) $p['claim']) ?></strong><p><?= e((string) $p['note']) ?></p></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($opinions): ?>
                <h2>代审意见</h2>
                <ul class="rv-said">
                    <?php foreach ($opinions as $o): ?><li class="is-<?= e($o['verdict']) ?>"><strong><?= e($o['person_name']) ?>：<?= e(REVIEW_VERDICTS[$o['verdict']][0] ?? '') ?></strong><?php if ($o['note'] !== ''): ?><p><?= nl2br(e($o['note'])) ?></p><?php endif; ?><small><?= time_ago_html((int) $o['created_at']) ?></small></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <h2>要核对的地方</h2>
            <?php if ($companies && $isOpen): ?>
                <div class="cn-hint"><strong>这些公司还没有股票代码</strong>
                    <?php foreach ($companies as $c): ?>
                        <a href="<?= e(url('admin/company-names') . '?' . http_build_query($c)) ?>#add" target="_blank" rel="noopener"><?= e($c['zh'] . ' (' . $c['en'] . ')') ?> <b>加上 <?= e($c['code']) ?></b></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($isOpen && ($people['missing'] || $people['unsure'])): ?>
                <div class="cn-hint"><strong>这些人名要补英文名</strong>
                    <?php foreach ($people['missing'] as $name): ?>
                        <a href="<?= e(url('admin/company-names') . '?' . http_build_query(['pzh' => $name])) ?>#person" target="_blank" rel="noopener"><?= e($name) ?> <b>没有找到英文名，去填写</b></a>
                    <?php endforeach; ?>
                    <?php foreach ($people['unsure'] as $name => $en): ?>
                        <a href="<?= e(url('admin/company-names') . '?' . http_build_query(['pzh' => $name, 'pen' => $en])) ?>#person" target="_blank" rel="noopener"><?= e($name . ' (' . $en . ')') ?> <b>来源里没有这个英文名，请核对</b></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($isOpen && $people['check']): ?>
                <p class="cn-check"><strong>英文名来自原文，请看一眼：</strong><?= e(implode('、', array_map(static fn ($name, $en): string => $name . ' (' . $en . ')', array_keys($people['check']), $people['check']))) ?></p>
            <?php endif; ?>
            <?php if ($problems || $flags): ?>
                <ul class="review-flags">
                    <?php foreach ($problems as $p): ?>
                        <li class="review-flag <?= $p['level'] === 'block' ? 'sev-high' : 'sev-low' ?>">
                            <span class="review-flag-badge"><?= $p['level'] === 'block' ? '必须改' : '看一下' ?></span>
                            <span class="review-flag-text"><strong><?= e($p['find']) ?></strong><small><?= e($p['text']) ?></small><button type="button" class="find-in-text" data-find="<?= e($p['find']) ?>">在稿件里找到它</button></span>
                        </li>
                    <?php endforeach; ?>
                    <?php foreach ($flags as $f): ?>
                        <li class="review-flag sev-<?= e((string) ($f['severity'] ?? 'medium')) ?>">
                            <span class="review-flag-badge"><?= e($severityLabels[$f['severity'] ?? 'medium'] ?? '中等') ?></span>
                            <span class="review-flag-text"><strong><?= e((string) ($f['claim'] ?? '')) ?></strong><?php if (!empty($f['note'])): ?><small><?= e((string) $f['note']) ?></small><?php endif; ?><button type="button" class="find-in-text" data-find="<?= e((string) ($f['claim'] ?? '')) ?>">在稿件里找到它</button></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>AI 没有标出疑点。它不能发现所有错误，数字仍要对照来源看一遍。</p>
            <?php endif; ?>

            <h2>新闻来源</h2>
            <?php if ($sources): ?>
                <ul class="review-sources"><?php foreach ($sources as $s): ?><li><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener"><b><?= e($s['site']) ?></b><?php if ($s['title'] !== ''): ?><span><?= e($s['title']) ?></span><?php endif; ?></a></li><?php endforeach; ?></ul>
                <p class="news-action-hint">在新标签页打开。只在后台显示，读者看不到。</p>
            <?php else: ?>
                <p>这篇没有来源，建议退回。</p>
            <?php endif; ?>
            <p><a href="<?= e(url('admin/ai-drafts/' . $id)) ?>">让 AI 重写某一段，或恢复旧版本</a></p>
        </aside>
    </div>

    <?php if ($isOpen): ?>
        <div class="review-bar">
            <label><input type="checkbox" name="checked" value="1" form="review-form" required>我已读完全文，并对照来源核对过</label>
            <div>
                <form method="post" action="<?= e(url('admin/review/' . $id)) ?>"><input type="hidden" name="op" value="reject"><button class="button button-ghost" type="submit" data-confirm="退回这篇？" data-confirm-sub="它不会发布。以后可以在审稿台的「已退回」里恢复。" data-confirm-title="退回稿件" data-confirm-confirm="退回">退回</button></form>
                <button class="button button-ghost" type="submit" form="review-form" name="op" value="save" formnovalidate>保存改动</button>
                <button class="button" type="submit" form="review-form" name="op" value="publish">批准并发布</button>
            </div>
        </div>
    <?php endif; ?>
</section>
