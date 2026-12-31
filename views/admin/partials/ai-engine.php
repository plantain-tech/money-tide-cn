<?php
/** The AI bar. Needs $aiProvider; $engineNote = text on the right; $engineFull = also list every model, refreshed by app.js. */
$engineFull = $engineFull ?? false;
if (ai_current_provider() !== 'gemini' || !$aiProvider['ready']): ?>
    <div class="status-banner <?= $aiProvider['ready'] ? 'is-ready' : 'is-warning' ?>">
        <strong><?= e($aiProvider['label']) ?> · <?= e($aiProvider['model']) ?></strong>
        <span><?= e($aiProvider['message']) ?> <?= e($engineNote) ?></span>
    </div>
<?php return; endif;
$engine = ai_engine_state(); ?>
    <div class="status-banner ai-engine <?= $engine['all_used'] || $engine['backup'] ? 'is-warning' : 'is-ready' ?>"<?= $engineFull ? ' data-ai-engine="' . e(url('admin/ai-engine')) . '"' : '' ?>>
        <strong><?= $engine['all_used'] ? '今天的免费次数都用完了' : '正在使用：' . e($engine['current']) ?></strong>
        <span><?= $engine['last'] ? '最近一次回答：' . e($engine['last']['version']) . '，' . e(beijing_time($engine['last']['at'], 'n月j日 H:i')) . '（北京时间）。' : '' ?><?= e($engineNote) ?></span>
        <?php if ($engineFull): ?>
            <ol>
                <?php foreach ($engine['models'] as $m): ?>
                    <li class="is-<?= $m['state'] ?>"><b><?= e($m['name']) ?></b><small><?= ['now' => '使用中', 'used' => '今天用完', 'next' => '备用'][$m['state']] ?><?= $m['count'] > 0 ? '，已答 ' . $m['count'] . ' 次' : '' ?><?= $m['busy'] && $m['state'] !== 'used' ? '，刚才繁忙' : '' ?></small><?php if ($m['version'] !== ''): ?><small><?= e($m['version']) ?></small><?php endif; ?></li>
                <?php endforeach; ?>
            </ol>
            <p>写稿、选题和核查从最强的免费模型开始，用完就换下一个，北京时间 <?= e(gemini_reset_time()) ?> 全部重置。在后台页面上点按钮时，从较快的 Gemini 3.8 Flash 开始。</p>
        <?php endif; ?>
    </div>
