<?php
$showProgress = true;
$bodyClass = 'is-story';
$canPublish = (int) $invite['can_publish'] === 1 && $draft;
$mine = $item['mine'];
$isOpen = $item['waiting'];
$payload = $draft ? (array) $draft['draft_payload'] : [];
$guide = $draft && draft_is_guide($payload);
$text = static fn (string $key): string => draft_field_text($payload, $key);
$paragraphs = static fn (string $s): string => implode('', array_map(static fn (string $p): string => '<p>' . nl2br(e(trim($p))) . '</p>', array_filter(preg_split('/\n{2,}/', $s) ?: [], static fn (string $p): bool => trim($p) !== '')));
$flags = array_slice((array) ($review['flags'] ?? []), 0, 8);
$problems = $draft ? draft_text_problems($payload) : [];
$labels = ['title' => 'Headline', 'dek' => 'Subheading', 'brief' => 'In one sentence', 'why_it_matters' => 'Why it matters', 'body' => 'Story', 'signal_reason' => 'Why it’s good or bad news',
    'social_headline' => 'Telegram / X post', 'guide_who' => 'Who it’s for', 'guide_steps' => 'What to do (one step per line)', 'guide_deadline_label' => 'What’s due that day'];
$choices = $canPublish ? ['published', 'fix', 'returned'] : ['ok', 'fix', 'no'];
$choiceText = ['published' => ['批准并发布', 'Approve and publish'], 'returned' => ['退回，不发布', 'Send back'], 'ok' => REVIEW_VERDICTS['ok'], 'fix' => REVIEW_VERDICTS['fix'], 'no' => REVIEW_VERDICTS['no']];
$chosen = is_string($_POST['verdict'] ?? null) ? $_POST['verdict'] : (string) ($mine['verdict'] ?? '');
$position = count(array_filter($items, static fn (array $i): bool => $i['mine'] !== null));
$flash = isset($_GET['saved']) ? $t('文字已保存。', 'Your edits are saved.') : (isset($_GET['done']) ? $t('收到，谢谢！这是下一篇。', 'Got it, thanks! Here’s the next one.') : '');
$title = $item['title'];
?>
<div class="story-top">
    <a class="back" href="<?= e(url($base)) ?>"><?= e($t('← 全部稿件', '← All pieces')) ?></a>
    <span><?= e($t('已看完 ' . $position . ' / ' . count($items), $position . ' of ' . count($items) . ' done')) ?></span>
</div>
<?php if ($message): ?><p class="note bad" role="alert"><?= e($t(...$message)) ?></p><?php elseif ($flash !== ''): ?><p class="note good" role="status"><?= e($flash) ?></p><?php endif; ?>
<?php if (!$isOpen): ?><p class="note"><?= e($t('这篇已经处理过了，只能看，不能再改。', 'This piece has already been handled, so it’s read-only now.')) ?></p><?php endif; ?>

<div class="story">
    <article lang="zh-CN">
        <?php if ($draft): ?>
            <small class="kicker"><?= e($item['channel']) ?></small>
            <h1><?= e($text('title')) ?></h1>
            <p class="dek"><?= e($text('dek')) ?></p>
            <?php if ($text('brief') !== ''): ?><div class="brief"><b>一句话看懂</b><p><?= e($text('brief')) ?></p></div><?php endif; ?>
            <?php if ($guide): ?>
                <?php if ($text('guide_who') !== ''): ?><div class="brief"><b>适合谁看</b><p><?= e($text('guide_who')) ?></p></div><?php endif; ?>
                <?php if ($text('guide_deadline') !== ''): ?><div class="brief"><b>截止日期</b><p><?= e($text('guide_deadline') . ' ' . $text('guide_deadline_label')) ?></p></div><?php endif; ?>
            <?php endif; ?>
            <?= $paragraphs($text('body')) ?>
            <?php if ($guide && $text('guide_steps') !== ''): ?><h2>要做什么</h2><ol><?php foreach (array_filter(array_map('trim', explode("\n", $text('guide_steps')))) as $step): ?><li><?= e($step) ?></li><?php endforeach; ?></ol><?php endif; ?>
            <?php if ($text('why_it_matters') !== ''): ?><h2>为什么重要</h2><?= $paragraphs($text('why_it_matters')) ?><?php endif; ?>
            <?php if (!$guide && ($signal = draft_signal($payload)) !== ''): ?><h2>对市场的影响</h2><p><b><?= ['good' => '利好', 'neutral' => '中性', 'bad' => '利空'][$signal] ?></b><?= $text('signal_reason') !== '' ? '：' . e($text('signal_reason')) : '' ?></p><?php endif; ?>
            <?php if ($text('social_headline') !== ''): ?><h2>Telegram / X 文案</h2><p><?= e($text('social_headline')) ?></p><?php endif; ?>
        <?php elseif ($issue): ?>
            <small class="kicker">早报</small>
            <h1><?= e((string) $issue['subject']) ?></h1>
            <?= $paragraphs((string) $issue['intro']) ?>
            <?php foreach ($issue['articles'] as $a): ?>
                <section class="in-issue"><small><?= e((string) $a['category_name']) ?></small><h2><?= e((string) $a['title']) ?></h2><p><?= e((string) ($a['blurb'] ?: $a['brief'])) ?></p>
                    <?php if ($a['status'] === 'published'): ?><a href="<?= e(url('article/' . $a['slug'])) ?>" target="_blank" rel="noopener noreferrer">读全文</a><?php endif; ?></section>
            <?php endforeach; ?>
            <?= $paragraphs((string) $issue['outro']) ?>
        <?php else: ?>
            <small class="kicker"><?= e($item['channel'] !== '' ? $item['channel'] : '社交文案') ?></small>
            <h1><?= e($item['title']) ?></h1>
            <div class="post"><?= $paragraphs((string) $post['content']) ?><?php if (trim((string) $post['hashtags']) !== ''): ?><p class="tags"><?= e((string) $post['hashtags']) ?></p><?php endif; ?></div>
        <?php endif; ?>
    </article>

    <aside>
        <?php if ($others): ?>
            <section><h2><?= e($t('一起审稿的人怎么说', 'What other reviewers said')) ?></h2>
                <ul class="said"><?php foreach ($others as $o): ?><li class="v-<?= e($o['verdict']) ?>"><strong><?= e($o['person_name']) ?></strong> <em><?= e($t(...REVIEW_VERDICTS[$o['verdict']])) ?></em><?php if ($o['note'] !== ''): ?><p><?= nl2br(e($o['note'])) ?></p><?php endif; ?></li><?php endforeach; ?></ul></section>
        <?php endif; ?>
        <?php if ($problems || $flags): ?>
            <section><h2><?= e($t('这几处请多看一眼', 'Worth a second look')) ?></h2>
                <ul class="flags" lang="zh-CN">
                    <?php foreach ($problems as $p): ?><li><strong><?= e($p['find']) ?></strong><p><?= e($p['text']) ?></p></li><?php endforeach; ?>
                    <?php foreach ($flags as $f): ?><li><strong><?= e((string) ($f['claim'] ?? '')) ?></strong><?php if (!empty($f['note'])): ?><p><?= e((string) $f['note']) ?></p><?php endif; ?></li><?php endforeach; ?>
                </ul></section>
        <?php endif; ?>
        <?php if ($sources): ?>
            <section><h2><?= e($t('新闻来源', 'Sources')) ?></h2>
                <ul class="sources"><?php foreach ($sources as $s): ?><li><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer"><b><?= e($s['site']) ?></b><?= $s['title'] !== '' ? '<span>' . e($s['title']) . '</span>' : '' ?></a></li><?php endforeach; ?></ul></section>
        <?php endif; ?>
    </aside>
</div>

<?php if ($draft && $isOpen): ?>
    <details class="edit"<?= $input !== null ? ' open' : '' ?>>
        <summary><?= e($t('直接改文字', 'Edit the text yourself')) ?></summary>
        <form method="post" action="<?= e(url($action)) ?>" data-edit-form data-busy-form>
            <input type="hidden" name="op" value="save"><input type="hidden" name="stamp" value="<?= e(draft_stamp($payload)) ?>">
            <p class="small"><?= e($t('改完点“保存文字”。原来的版本会保留，不用担心改坏。', 'Click “Save text” when you’re done. We keep the earlier version, so you can’t break anything.')) ?></p>
            <?php foreach (review_draft_fields($guide) as $key => [$label, $rows, $max]): ?>
                <label for="g-<?= e($key) ?>"><?= e($t($label, $labels[$key] ?? $label)) ?></label>
                <textarea id="g-<?= e($key) ?>" name="<?= e($key) ?>" rows="<?= (int) $rows ?>" maxlength="<?= (int) $max ?>" lang="zh-CN"><?= e($input !== null && is_string($input[$key] ?? null) ? $input[$key] : $text($key)) ?></textarea>
            <?php endforeach; ?>
            <button class="btn ghost" type="submit" data-busy="<?= e($t('正在保存…', 'Saving…')) ?>"><?= e($t('保存文字', 'Save text')) ?></button>
        </form>
    </details>
<?php endif; ?>

<?php if ($isOpen): ?>
    <form class="verdict" id="verdict" method="post" action="<?= e(url($action)) ?>" data-verdict-form data-busy-form>
        <input type="hidden" name="op" value="opinion">
        <fieldset><legend><?= e($t('您觉得怎么样？', 'What do you think?')) ?></legend>
            <div class="picks"><?php foreach ($choices as $key): ?><label class="v-<?= $key ?>"><input type="radio" name="verdict" value="<?= $key ?>" required<?= $chosen === $key ? ' checked' : '' ?>><span><?= e($t(...$choiceText[$key])) ?></span></label><?php endforeach; ?></div>
        </fieldset>
        <label for="note"><?= e($t('想补充的话', 'Anything to add?')) ?> <small data-note-hint><?= e($t('选“需要修改”时请写一句', 'Required if you pick “Needs changes”')) ?></small></label>
        <textarea id="note" name="note" rows="3" maxlength="1000"><?= e(is_string($_POST['note'] ?? null) ? $_POST['note'] : (string) ($mine['note'] ?? '')) ?></textarea>
        <?php if ($canPublish): ?><label class="tick" data-tick><input type="checkbox" name="checked" value="1"><span><?= e($t('我已读完全文，并对照来源看过', 'I’ve read the whole story and checked it against the sources')) ?></span></label><?php endif; ?>
        <button class="btn" type="submit" data-busy="<?= e($t('正在提交…', 'Sending…')) ?>" data-busy-publish="<?= e($t('正在发布，约半分钟…', 'Publishing, about 30 seconds…')) ?>"><?= e($mine ? $t('更新意见', 'Update') : $t('提交，看下一篇', 'Submit and continue')) ?></button>
    </form>
<?php endif; ?>
