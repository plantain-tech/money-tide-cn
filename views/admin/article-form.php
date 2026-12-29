<?php
$pageTitle = ($mode === 'edit' ? '编辑文章' : '新建文章') . ' - 钱潮 Money Tide';
$articleId = (int) ($articleId ?? 0);
$currentStatus = (string) ($currentStatus ?? 'draft');
$checklist = $checklist ?? [];
$flash = (string) ($flash ?? '');
$authors = $authors ?? [];
$editors = $editors ?? [];
$auditLogs = $auditLogs ?? [];
$seoChecklist = $seoChecklist ?? [];
$statusLabels = ['draft' => '草稿', 'review' => '审核', 'published' => '已发布', 'archived' => '已归档'];
$transitions = [
    'draft' => [['review', '提交审核']],
    'review' => [['draft', '退回草稿'], ['published', '发布上线']],
    'published' => [['archived', '归档下线']],
    'archived' => [['draft', '恢复为草稿']],
];
$permissionArticle = [
    'id' => $articleId,
    'status' => $currentStatus,
    'created_by_user_id' => $form['created_by_user_id'] ?? null,
];
$nextSteps = array_values(array_filter($transitions[$currentStatus] ?? [], static fn (array $step): bool => can_transition_article($permissionArticle, (string) $step[0])));
$checklistPassed = !empty($checklist) ? array_reduce($checklist, static fn (bool $carry, array $item): bool => $carry && $item['passed'], true) : false;
$canAssignEditor = can_assign_editor();
$canDeleteCurrentArticle = $mode === 'edit' && $articleId > 0 && can_delete_article() && in_array($currentStatus, ['draft', 'archived'], true);
$heroPreview = trim((string) ($form['hero_image_path'] ?? ''));
if ($heroPreview !== '' && !preg_match('#^https?://#i', $heroPreview)) {
    $heroPreview = canonical_url(ltrim($heroPreview, '/'));
}
?>
<section class="admin-shell">
    <div class="admin-topbar">
        <div>
            <p class="eyebrow">内容管理</p>
            <h1><?= $mode === 'edit' ? '编辑文章' : '新建文章' ?></h1>
            <p>每篇文章都应包含清晰的作者、编辑、配图、摘要和发布状态。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('admin/articles')) ?>">返回列表</a>
            <?php if ($mode === 'edit' && $articleId > 0): ?>
                <a class="ghost-link" href="<?= e(url('admin/articles/' . $articleId . '/preview')) ?>" target="_blank" rel="noopener">预览</a>
                <a class="ghost-link" href="<?= e(url('admin/articles/' . $articleId . '/social')) ?>">社交分发</a>
                <a class="ghost-link" href="<?= e(url('admin/articles/' . $articleId . '/short-format')) ?>">60秒看懂</a>
                <a class="ghost-link" href="<?= e(url('admin/articles/' . $articleId . '/share-cards')) ?>">分享卡片</a>
                <a class="ghost-link" href="<?= e(url('admin/articles/' . $articleId . '/wechat-export')) ?>">微信版面</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="status-banner is-ready"><strong>提示</strong><span><?= e($flash) ?></span></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="form-message form-message-error">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'edit' && ($takedown = active_takedown('article', $articleId))): ?>
        <div class="status-banner is-warning"><strong>已撤下</strong><span>这篇文章已应要求撤下，不能发布。要重新公开，先在记录里恢复。</span><a class="button button-small" href="<?= e(url('admin/takedowns/' . $takedown['id'])) ?>">看记录</a></div>
    <?php endif; ?>
    <?php if ($mode === 'edit' && $currentStatus === 'published'): ?>
        <?php $reviewRow = article_review_row($articleId); $isReviewed = !empty($reviewRow['reviewed_at']); ?>
        <div class="status-banner <?= $isReviewed ? 'is-ready' : 'is-warning' ?> review-mark">
            <strong><?= $isReviewed ? '已人工审核' : '未人工审核' ?></strong>
            <span><?= $isReviewed ? '由 ' . e((string) $reviewRow['reviewed_by']) . ' 审核。Google 可以收录，也可以放广告。' : '这篇没有经过人工审核，所以 Google 不收录，也不放广告。读完并核对来源后，可以标记为已审核。' ?></span>
            <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/reviewed')) ?>">
                <input type="hidden" name="reviewed" value="<?= $isReviewed ? '0' : '1' ?>">
                <button class="button button-small<?= $isReviewed ? ' button-ghost' : '' ?>" type="submit"><?= $isReviewed ? '取消标记' : '我已读完并核对过' ?></button>
            </form>
        </div>
        <?php if ($articleSources = article_sources($articleId)): ?>
            <details class="desk-more">
                <summary>新闻来源 <?= count($articleSources) ?> 个，核对用</summary>
                <p class="news-action-hint">在新标签页打开。只在后台显示，读者看不到。</p>
                <ul class="review-sources"><?php foreach ($articleSources as $s): ?><li><a href="<?= e((string) $s['url']) ?>" target="_blank" rel="noopener"><b><?= e((string) $s['site']) ?></b><?php if (($s['title'] ?? '') !== ''): ?><span><?= e((string) $s['title']) ?></span><?php endif; ?></a></li><?php endforeach; ?></ul>
            </details>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($mode === 'edit'): ?>
        <div class="workflow-panel">
            <div>
                <p class="eyebrow">当前状态</p>
                <strong><?= e($statusLabels[$currentStatus] ?? $currentStatus) ?></strong>
            </div>
            <div class="workflow-actions">
                <?php foreach ($nextSteps as $step): [$nextStatus, $label] = $step; ?>
                    <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/status')) ?>">
                        <input type="hidden" name="status" value="<?= e($nextStatus) ?>">
                        <input type="hidden" name="return" value="edit">
                        <button class="button button-small <?= $nextStatus === 'published' ? 'is-primary' : '' ?>" type="submit"
                            <?= ($nextStatus === 'published' && !$checklistPassed) ? 'disabled title="发布前检查未全部通过"' : '' ?>>
                            <?= e($label) ?>
                        </button>
                    </form>
                <?php endforeach; ?>
                <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/duplicate')) ?>">
                    <button class="button button-small button-ghost" type="submit" data-confirm="从这篇文章创建新草稿？" data-confirm-sub="副本会以草稿状态保存，便于在不动原文的前提下二次编辑。" data-confirm-title="创建副本" data-confirm-confirm="创建副本">复制为新稿</button>
                </form>
                <?php if (empty($takedown) && in_array($currentStatus, ['published', 'archived'], true) && can_archive_article()): ?>
                    <a class="button button-small button-danger" href="<?= e(url('admin/takedowns/new') . '?article=' . $articleId) ?>">撤下</a>
                <?php endif; ?>
                <?php if ($canDeleteCurrentArticle): ?>
                    <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/delete')) ?>">
                        <button class="button button-small button-danger" type="submit" data-confirm="永久删除这篇文章？" data-confirm-sub="这一操作无法撤销。仅限草稿和已归档文章。" data-confirm-variant="danger" data-confirm-title="删除文章" data-confirm-confirm="永久删除">删除</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($checklist): ?>
            <div class="publish-checklist">
                <p class="eyebrow">发布前检查</p>
                <ul>
                    <?php foreach ($checklist as $item): ?>
                        <li class="<?= $item['passed'] ? 'is-pass' : 'is-fail' ?>">
                            <span aria-hidden="true"><?= $item['passed'] ? '✓' : '○' ?></span>
                            <?= e($item['label']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (!$checklistPassed): ?>
                    <small>请补齐未通过的项目，再切换为“已发布”。</small>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($mode === 'edit' && $seoChecklist): ?>
        <div class="publish-checklist">
            <p class="eyebrow">SEO / 分享检查</p>
            <ul>
                <?php foreach ($seoChecklist as $item): ?>
                    <li class="<?= $item['passed'] ? 'is-pass' : 'is-fail' ?>">
                        <span aria-hidden="true"><?= $item['passed'] ? '✓' : '○' ?></span>
                        <?= e($item['label']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'edit' && !empty($warnings)): ?>
        <?php
            $riskCategories = $riskCategories ?? [];
            $highCount = 0; $medCount = 0; $lowCount = 0;
            foreach ($warnings as $w) {
                if ($w['severity'] === 'high') $highCount++;
                elseif ($w['severity'] === 'medium') $medCount++;
                else $lowCount++;
            }
        ?>
        <div class="risk-warning-panel <?= $highCount > 0 ? 'has-high' : ($medCount > 0 ? 'has-medium' : 'has-low') ?>">
            <header>
                <p class="eyebrow">事实与风险提示</p>
                <h3>编辑前请确认 <?= e((string) count($warnings)) ?> 条提示</h3>
                <div class="risk-warning-stats">
                    <?php if ($highCount): ?><span class="risk-stat is-high"><?= e((string) $highCount) ?> 高风险</span><?php endif; ?>
                    <?php if ($medCount): ?><span class="risk-stat is-medium"><?= e((string) $medCount) ?> 中等</span><?php endif; ?>
                    <?php if ($lowCount): ?><span class="risk-stat is-low"><?= e((string) $lowCount) ?> 提醒</span><?php endif; ?>
                </div>
            </header>
            <ul class="risk-warning-list">
                <?php foreach ($warnings as $w): ?>
                    <li class="risk-warning is-<?= e((string) $w['severity']) ?>">
                        <span class="risk-warning-label"><?= e($riskCategories[$w['type']] ?? $w['type']) ?></span>
                        <span class="risk-warning-message"><?= e((string) $w['message']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="risk-warning-foot">这些是本地启发式检查的结果，最终发布仍由编辑判断。</p>
        </div>
    <?php endif; ?>

    <form class="cms-form" method="post" action="<?= e($action) ?>">
        <div class="cms-form-grid">
            <label>
                栏目
                <select name="category_id" required>
                    <option value="">请选择</option>
                    <?php foreach ($adminCategories as $category): ?>
                        <option value="<?= e((string) $category['id']) ?>" <?= (string) $form['category_id'] === (string) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                状态
                <select name="status">
                    <?php foreach ($statusLabels as $value => $label): ?>
                        <?php $allowedStatus = $mode === 'create' || $value === $form['status'] || can_transition_article($permissionArticle, $value); ?>
                        <option value="<?= e($value) ?>" <?= $form['status'] === $value ? 'selected' : '' ?> <?= $allowedStatus ? '' : 'disabled' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                作者
                <select name="author_id">
                    <?php foreach ($authors as $author): ?>
                        <option value="<?= e((string) $author['id']) ?>" <?= (string) ($form['author_id'] ?? '') === (string) $author['id'] ? 'selected' : '' ?>><?= e($author['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                责任编辑
                <select name="editor_id" <?= $canAssignEditor ? '' : 'disabled' ?>>
                    <option value="">未分配</option>
                    <?php foreach ($editors as $editor): ?>
                        <?php $editorName = (string) ($editor['display_name'] ?: $editor['email']); ?>
                        <option value="<?= e((string) $editor['id']) ?>" <?= (string) ($form['editor_id'] ?? '') === (string) $editor['id'] ? 'selected' : '' ?>><?= e($editorName) ?> · <?= e($editor['role']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$canAssignEditor): ?>
                    <input type="hidden" name="editor_id" value="<?= e((string) ($form['editor_id'] ?? '')) ?>">
                <?php endif; ?>
            </label>
            <label>
                阅读时间
                <input type="number" name="read_time_minutes" min="1" max="30" value="<?= e((string) $form['read_time_minutes']) ?>">
            </label>
            <label>
                发布时间
                <input type="datetime-local" name="published_at" value="<?= e((string) $form['published_at']) ?>">
            </label>
            <label>
                Premium
                <span class="checkbox-row"><input type="checkbox" name="is_premium" value="1" <?= !empty($form['is_premium']) ? 'checked' : '' ?>> 会员内容标记</span>
            </label>
        </div>

        <label>
            标题
            <input type="text" name="title" value="<?= e((string) $form['title']) ?>" required>
        </label>
        <label>
            URL slug
            <input type="text" name="slug" value="<?= e((string) $form['slug']) ?>" placeholder="留空则自动生成">
        </label>
        <label>
            副标题 / Dek
            <textarea name="dek" rows="2" required><?= e((string) $form['dek']) ?></textarea>
        </label>

        <section class="media-editor-panel">
            <div>
                <p class="eyebrow">媒体 / SEO</p>
                <h2>文章头图与分享卡片</h2>
                <p>填写外部图片 URL 或站内路径（如 <code>/assets/img/og-money-tide.svg</code>）。留空时系统会自动生成插图，生成前显示栏目插图。</p>
            </div>
            <div class="media-quality-checklist">
                <p class="media-quality-title">📐 头图规格建议</p>
                <ul>
                    <li>推荐尺寸：<strong>1200 × 630 px</strong>（宽高比 1.91:1，符合 OG / Twitter 规范）</li>
                    <li>格式：.jpg / .png / .webp — 建议压缩到 <strong>200 KB 以内</strong></li>
                    <li>避免在图片内嵌入重要文字（分享预览会被裁剪）</li>
                    <li>替代文字（Alt）是 SEO 和无障碍的必填项，请勿留空</li>
                    <li>Alt 文字不超过 125 字符，描述图片内容，不以"图片：""图示："开头</li>
                </ul>
            </div>
            <div class="media-preview">
                <?php if ($heroPreview !== ''): ?>
                    <img src="<?= e($heroPreview) ?>" alt="<?= e((string) ($form['hero_image_alt'] ?? $form['title'] ?? '')) ?>" loading="lazy" decoding="async">
                <?php else: ?>
                    <span>使用栏目默认图</span>
                <?php endif; ?>
            </div>
            <label>
                头图 URL / 路径
                <input type="text" name="hero_image_path" value="<?= e((string) ($form['hero_image_path'] ?? '')) ?>" placeholder="https://example.com/image.jpg 或 /assets/img/...">
                <small>推荐 1200×630 px · JPG / PNG / WebP · 200 KB 以内</small>
            </label>
            <label>
                图片替代文字（Alt）<span class="field-required" title="建议必填">*</span>
                <input type="text" name="hero_image_alt" value="<?= e((string) ($form['hero_image_alt'] ?? '')) ?>" placeholder="简短描述图片内容，不超过 125 字符">
                <small>影响搜索引擎抓取和屏幕阅读器用户体验</small>
            </label>
            <?php if ($mode === 'edit' && $articleId > 0): ?>
                <?php $signal = article_mood($articleId); ?>
                <?php $guide = article_guide($articleId); ?>
                <?php if ($guide || is_life_channel((string) (array_column($adminCategories, 'slug', 'id')[(int) ($form['category_id'] ?? 0)] ?? ''))): ?>
                <label>
                    适合谁看
                    <textarea name="guide_who" rows="2" maxlength="160"><?= e((string) ($guide['who'] ?? '')) ?></textarea>
                </label>
                <label>
                    要做什么（一行一步）
                    <textarea name="guide_steps" rows="5" maxlength="700"><?= e(implode("\n", $guide['steps'] ?? [])) ?></textarea>
                </label>
                <label>
                    适用地区
                    <select name="guide_region"><?php foreach (LIFE_REGIONS as $value => $label): ?><option value="<?= e($value) ?>"<?= ($guide['region'] ?? 'us') === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                </label>
                <label>
                    截止日期（没有就留空）
                    <input type="date" name="guide_deadline" value="<?= e((string) ($guide['deadline'] ?? '')) ?>">
                </label>
                <label>
                    这一天要完成什么
                    <input type="text" name="guide_deadline_label" maxlength="40" value="<?= e((string) ($guide['label'] ?? '')) ?>">
                </label>
                <?php else: ?>
                <label>
                    利好 / 利空标记
                    <select name="market_signal">
                        <?php foreach (['' => '不标记', 'good' => '利好', 'neutral' => '中性', 'bad' => '利空'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $signal['mood'] === article_mood_value($value) ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small>由 AI 判断，发现不对可以在这里改。</small>
                </label>
                <label>
                    标记理由
                    <input type="text" name="signal_reason" maxlength="120" value="<?= e($signal['reason']) ?>">
                </label>
                <?php endif; ?>
            <?php endif; ?>
            <label>
                SEO 标题
                <input type="text" name="seo_title" value="<?= e((string) ($form['seo_title'] ?? '')) ?>" placeholder="留空则使用文章标题">
            </label>
            <label>
                SEO 描述
                <textarea name="seo_description" rows="2" placeholder="留空则使用副标题"><?= e((string) ($form['seo_description'] ?? '')) ?></textarea>
            </label>
            <label>
                Premium 摘要 / 软付费墙提示
                <textarea name="premium_excerpt" rows="2" placeholder="仅在 Premium 标记开启时显示；当前不会阻止阅读"><?= e((string) ($form['premium_excerpt'] ?? '')) ?></textarea>
            </label>
        </section>

        <label>
            一句话看懂
            <textarea name="brief" rows="2" required><?= e((string) $form['brief']) ?></textarea>
        </label>
        <label>
            为什么重要
            <textarea name="why_it_matters" rows="3" required><?= e((string) $form['why_it_matters']) ?></textarea>
        </label>
        <label>
            正文
            <textarea name="body" rows="14" required><?= e((string) $form['body']) ?></textarea>
        </label>

        <label>
            标签
            <input type="text" name="tags" value="<?= e((string) ($form['tags'] ?? '')) ?>" placeholder="用逗号或换行分隔，例如：Fed, AI, 出海">
        </label>

        <div class="cms-form-actions">
            <button class="button" type="submit">保存文章</button>
            <a class="ghost-link" href="<?= e(url('admin/articles')) ?>">取消</a>
        </div>
    </form>

    <?php if ($mode === 'edit'): ?>
        <section class="claims-panel" id="claims">
            <header class="claims-panel-head">
                <div>
                    <p class="eyebrow">事实核查 · Claims</p>
                    <h2>关键声明清单</h2>
                </div>
                <small>把正文里的数字、公司、市场判断、政策判断逐一记录，发布前确认每条都有来源。</small>
            </header>

            <?php if (!empty($claims)): ?>
                <div class="claims-list">
                    <?php foreach ($claims as $claim): ?>
                        <div class="claim-row is-<?= e((string) $claim['status']) ?>">
                            <div>
                                <span class="claim-type"><?= e($claimTypes[$claim['claim_type']] ?? $claim['claim_type']) ?></span>
                                <strong><?= e((string) $claim['content']) ?></strong>
                                <?php if (!empty($claim['source_url'])): ?>
                                    <small><a href="<?= e((string) $claim['source_url']) ?>" target="_blank" rel="noopener"><?= e((string) $claim['source_url']) ?></a></small>
                                <?php endif; ?>
                            </div>
                            <div class="claim-actions">
                                <span class="claim-status-pill is-<?= e((string) $claim['status']) ?>">
                                    <?= $claim['status'] === 'verified' ? '已核实' : ($claim['status'] === 'disputed' ? '存疑' : '未核实') ?>
                                </span>
                                <?php if ($claim['status'] !== 'verified'): ?>
                                    <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/claims/' . $claim['id'] . '/verify')) ?>">
                                        <button type="submit" class="link-button">标记已核实</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($claim['status'] !== 'disputed'): ?>
                                    <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/claims/' . $claim['id'] . '/dispute')) ?>">
                                        <button type="submit" class="link-button">标记存疑</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/claims/' . $claim['id'] . '/delete')) ?>">
                                    <button type="submit" class="link-button is-danger" data-confirm="删除这条 claim？" data-confirm-variant="danger" data-confirm-title="删除 claim" data-confirm-confirm="删除">删除</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-hint"><small>还没有 claim 记录。可以从下方建议中快速添加，或手动补充。</small></p>
            <?php endif; ?>

            <details class="claims-suggestions">
                <summary>从正文里自动提取的候选（点击添加）</summary>
                <div class="claims-suggestions-body">
                    <?php foreach ($claimTypes as $key => $label): ?>
                        <?php $items = $suggestedClaims[$key] ?? []; if (!$items) continue; ?>
                        <div class="suggestion-group">
                            <h4><?= e($label) ?></h4>
                            <ul>
                                <?php foreach ($items as $item): ?>
                                    <li>
                                        <form method="post" action="<?= e(url('admin/articles/' . $articleId . '/claims/add')) ?>">
                                            <input type="hidden" name="claim_type" value="<?= e($key) ?>">
                                            <input type="hidden" name="content" value="<?= e((string) $item) ?>">
                                            <button type="submit" class="link-button">+ <?= e(mb_substr((string) $item, 0, 60, 'UTF-8')) ?></button>
                                        </form>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>

            <form class="claim-add-form" method="post" action="<?= e(url('admin/articles/' . $articleId . '/claims/add')) ?>">
                <select name="claim_type" required>
                    <?php foreach ($claimTypes as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="content" placeholder="例如：2026 Q1 美联储利率维持在 5.25-5.5%" required>
                <input type="url" name="source_url" placeholder="来源 URL（可选）">
                <button type="submit" class="button button-small">添加 claim</button>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($mode === 'edit' && $auditLogs): ?>
        <section class="audit-panel">
            <p class="eyebrow">审计记录</p>
            <h2>状态变更记录</h2>
            <div class="audit-list">
                <?php foreach ($auditLogs as $log): ?>
                    <div class="audit-item">
                        <strong><?= e((string) $log['action']) ?></strong>
                        <span><?= e((string) ($log['from_status'] ?: '-')) ?> → <?= e((string) ($log['to_status'] ?: '-')) ?></span>
                        <small><?= e((string) $log['actor_email']) ?> · <?= e(date('Y-m-d H:i', strtotime((string) $log['created_at']))) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</section>
