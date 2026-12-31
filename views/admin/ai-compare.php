<?php
$pageTitle = 'AI 模型对比 - 钱潮 Money Tide';
$catName = array_column($adminCategories, 'name', 'slug');
$samples = $test['samples'] ?? [];
$jobs = ['write' => '写稿', 'select' => '选题', 'check' => '核查'];
$text = static fn ($value): string => trim(is_array($value) ? implode("\n", array_map(static fn ($v): string => is_scalar($v) ? (string) $v : '', $value)) : (string) $value);
// Totals per model.
$totals = [];
foreach ($samples as $pair) {
    foreach ($pair as $row) {
        $t = &$totals[$row['model'] === AI_COMPARE_CANDIDATE ? 'new' : 'now'];
        $t['calls'] = ($t['calls'] ?? 0) + 1;
        $t['ok'] = ($t['ok'] ?? 0) + (int) ($row['status'] === 'ok');
        $t['seconds'] = ($t['seconds'] ?? 0) + (float) $row['seconds'];
        $t['out'] = ($t['out'] ?? 0) + (int) $row['tokens_out'];
        if ($row['job'] === 'write') {
            $t['numbers'] = ($t['numbers'] ?? 0) + count((array) ($row['result']['unresolved'] ?? [])) + (int) ($row['result']['fixed'] ?? 0);
        } elseif ($row['sample'] === 'mistakes') {
            $t['found'] = count(array_filter(ai_compare_found((array) ($row['result']['flags'] ?? []))));
        } elseif ($row['sample'] === 'clean') {
            $t['alarms'] = count(array_filter((array) ($row['result']['flags'] ?? []), static fn (array $f): bool => ($f['severity'] ?? '') === 'high'));
        }
        unset($t);
    }
}
$lines = [
    '成功完成' => static fn (array $t): string => $t['ok'] . ' / ' . $t['calls'],
    '平均用时' => static fn (array $t): string => round($t['seconds'] / max(1, $t['calls'])) . ' 秒',
    '找出故意写错的地方' => static fn (array $t): string => isset($t['found']) ? $t['found'] . ' / ' . count(AI_COMPARE_MISTAKES) : '—',
    '对没有错误的文章误报' => static fn (array $t): string => isset($t['alarms']) ? $t['alarms'] . ' 处' : '—',
    '写稿时的数字疑点' => static fn (array $t): string => ($t['numbers'] ?? 0) . ' 处',
    '输出用量' => static fn (array $t): string => number_format($t['out']) . ' tokens',
];
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>AI 模型对比</h1>
            <p>让现在的模型和 <?= e(AI_COMPARE_CANDIDATE) ?> 做同样的工作：写稿、选题、核查。结果只留在这一页，不会变成稿件，也不会发布。</p>
        </div>
        <div class="admin-actions"><a class="ghost-link" href="<?= e(url('admin/autopilot')) ?>">自动驾驶</a></div>
    </div>

    <div class="desk-today">
        <p><strong data-compare-note role="status"><?= $test ? '上次对比：' . e(beijing_time($test['time'], 'n月j日 H:i')) . '（北京时间）' : '还没有对比过' ?></strong><span>用 12 次免费 AI 请求，大约 5 到 10 分钟。请不要关闭本页。</span></p>
        <button class="button" type="button" data-compare-start="<?= e(url('admin/ai-compare/step')) ?>"<?= empty($aiReady['ready']) ? ' disabled' : '' ?>><?= $test ? '再对比一次' : '开始对比' ?></button>
    </div>

    <?php if ($test): ?>
        <?php if ($test['waiting'] > 0): ?><div class="status-banner is-warning"><strong>没有做完</strong><span>还有 <?= (int) $test['waiting'] ?> 步没有结果，可以再对比一次。</span></div><?php endif; ?>
        <h2>总结</h2>
        <table class="compare-table">
            <thead><tr><th></th><th>现在的模型</th><th><?= e(AI_COMPARE_CANDIDATE) ?></th></tr></thead>
            <tbody><?php foreach ($lines as $label => $value): ?><tr><th scope="row"><?= e($label) ?></th><td><?= e($value($totals['now'])) ?></td><td><?= e($value($totals['new'])) ?></td></tr><?php endforeach; ?></tbody>
        </table>

        <?php foreach ($samples as $pair): $first = $pair[0]; ?>
            <h2><?= $jobs[$first['job']] ?>：<?= e($first['job'] === 'check' ? ($first['sample'] === 'clean' ? '没有错误的文章' : '故意写错 5 处的文章') : (string) ($catName[(string) ($first['result']['channel'] ?? $pair[1]['result']['channel'] ?? $first['sample'])] ?? '选题 #' . $first['sample'])) ?></h2>
            <?php if ($first['job'] === 'write' && ($material = (string) ($first['result']['material'] ?? $pair[1]['result']['material'] ?? '')) !== ''): ?><details class="compare-source"><summary>给两个模型的素材</summary><p><?= nl2br(e($material)) ?></p></details><?php endif; ?>
            <?php if ($first['job'] === 'check'): ?><details class="compare-source"><summary>给两个模型的文章</summary><p><?= nl2br(e(ai_compare_article($first['sample']))) ?></p></details><?php endif; ?>
            <div class="compare-pair">
                <?php foreach ($pair as $row): $r = $row['result']; ?>
                    <article>
                        <header><strong><?= e($row['model']) ?></strong><span><?= $row['status'] === 'ok' ? e((string) (float) $row['seconds']) . ' 秒' : '没有结果' ?><?= $row['answered_by'] !== '' && $row['answered_by'] !== $row['model'] ? '，实际是 ' . e($row['answered_by']) : '' ?></span></header>
                        <?php if ($row['status'] !== 'ok'): ?>
                            <p class="compare-bad"><?= e($row['error'] !== '' ? $row['error'] : '这一步没有做完。') ?></p>
                        <?php elseif ($row['job'] === 'write'): $d = (array) $r['draft']; ?>
                            <h3><?= e($text($d['title'] ?? '')) ?></h3>
                            <p><em><?= e($text($d['dek'] ?? '')) ?></em></p>
                            <?php foreach (['brief' => '一句话看懂', 'why_it_matters' => '为什么重要', 'guide_who' => '适合谁看', 'guide_steps' => '要做什么', 'guide_deadline' => '日期', 'guide_deadline_label' => '日期说明', 'body' => '正文', 'market_signal' => '利好或利空', 'signal_reason' => '理由', 'tags' => '标签', 'risk_notes' => '风险提示'] as $key => $label): ?>
                                <?php if ($text($d[$key] ?? '') !== ''): ?><h4><?= $label ?></h4><p><?= nl2br(e($text($d[$key]))) ?></p><?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($r['unresolved']): ?><p class="compare-bad">数字和素材对不上：<?= e((string) json_encode($r['unresolved'], JSON_UNESCAPED_UNICODE)) ?></p><?php endif; ?>
                        <?php elseif ($row['job'] === 'select'): ?>
                            <ol><?php foreach ($r['clusters'] as $c): ?><li><strong><?= e($text($c['headline'] ?? '')) ?></strong>（<?= (int) ($c['score'] ?? 0) ?> 分）<br><?= e($text($c['angle'] ?? '')) ?><small><?php foreach ((array) ($c['item_ids'] ?? []) as $itemId): ?><?= is_scalar($itemId) ? e('#' . $itemId . ' ' . ($r['items'][(int) $itemId] ?? '没有这条新闻')) : '' ?><br><?php endforeach; ?></small></li><?php endforeach; ?></ol>
                        <?php else: ?>
                            <?php if ($row['sample'] === 'mistakes'): ?><ul class="compare-found"><?php foreach (ai_compare_found($r['flags']) as $name => $found): ?><li class="<?= $found ? 'is-found' : 'is-missed' ?>"><?= $found ? '找到' : '漏掉' ?>：<?= e($name) ?></li><?php endforeach; ?></ul><?php endif; ?>
                            <p>信心 <?= (int) $r['confidence'] ?> 分。<?= e($r['assessment']) ?></p>
                            <?php foreach ($r['flags'] as $flag): ?><p><strong><?= e(auto_review_severity_labels()[$text($flag['severity'] ?? '')] ?? '中等') ?></strong>：<?= e($text($flag['claim'] ?? '')) ?><br><small><?= e($text($flag['note'] ?? '')) ?></small></p><?php endforeach; ?>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
