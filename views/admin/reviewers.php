<?php
$pageTitle = '请人代审 - 钱潮 Money Tide';
$here = url('admin/reviewers');
$active = array_filter($people, static fn (array $p): bool => (int) $p['paused'] === 0);
$initial = static fn (string $name): string => mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
$planOpen = $op === 'plan';
?>
<section class="admin-shell desk rv">
    <div class="admin-topbar">
        <div>
            <h1>请人代审</h1>
            <p>没时间审稿时，请信得过的人帮你看文章、早报和社交文案。每人收到一封邀请信和临时密码，只能打开自己的审稿页，进不了后台。单次邀请的密码 <?= GUEST_HOURS ?> 小时有效；安排一段时间的代审，密码一直用到最后一天。</p>
        </div>
        <div class="admin-actions"><a class="ghost-link" href="<?= e(url('admin/review-queue')) ?>">审稿台</a></div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner <?= $flashBad ? 'is-warning' : 'is-ready' ?>" role="status"><strong>提示</strong><span><?= e($flash) ?></span></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="status-banner is-warning" role="alert"><strong>没有保存</strong><span><?= e($error) ?></span></div><?php endif; ?>

    <?php if ($plan): ?>
        <div class="rv-plan<?= $plan['running'] ? ' is-running' : '' ?>">
            <i aria-hidden="true"></i>
            <div><strong><?= $plan['running'] ? '正在代审' : '已安排代审' ?></strong>
                <p><?= e(beijing_time((int) $plan['starts_at'], 'n月j日')) ?>到<?= e(beijing_time((int) $plan['ends_at'] - 1, 'n月j日')) ?>，<?= e(implode('、', array_column($plan['people'], 'name')) ?: '名单里已经没有人') ?>。<?= (int) $plan['can_publish'] === 1 ? '可以直接发布。' : '只提意见，文章等你回来发布。' ?>每人一个链接和密码，用到<?= e(beijing_time((int) $plan['ends_at'] - 1, 'n月j日 H:i')) ?>（北京时间）。</p></div>
            <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="plan-end"><button class="button button-small button-ghost" type="submit" data-confirm="结束代审？" data-confirm-sub="不再自动发邀请，这次安排发出的链接马上失效。" data-confirm-title="结束代审" data-confirm-confirm="结束"><?= $plan['running'] ? '提前结束' : '取消安排' ?></button></form>
        </div>
    <?php endif; ?>

    <?php if ($active): ?>
        <div class="rv-ways">
            <a class="rv-way" href="<?= e(url('admin/reviewers/invite')) ?>"><strong>现在请人看几篇</strong><span>选人，选稿件，AI 写好邀请信，你看过再发。现在有 <?= (int) $waiting ?> 篇可以选。</span><b>写邀请 →</b></a>
            <a class="rv-way" href="#plan" data-open="#plan"><strong>我要离开一段时间</strong><span>选几天到几个月。期间一有新稿，系统自动写信请他们来看。</span><b>安排时间 →</b></a>
        </div>
    <?php endif; ?>

    <h2 id="people">代审名单</h2>
    <?php if (!$people): ?><p class="news-action-hint">先加一个人，就可以发邀请了。加入名单不会发邮件。</p><?php endif; ?>
    <?php if ($people): ?>
        <ul class="rv-people">
            <?php foreach ($people as $p): $off = (int) $p['paused'] === 1; $editing = $op === 'edit' && $form['id'] === (int) $p['id']; ?>
                <li<?= $off ? ' class="is-off"' : '' ?>>
                    <span class="rv-face" aria-hidden="true"><?= e($initial($p['name'])) ?></span>
                    <div class="rv-who"><strong><?= e($p['name']) ?></strong><span><?= e($p['email']) ?></span>
                        <small><?= $off ? '已暂停，不会收到邀请' : ($p['invited_at'] ? time_ago_html((int) $p['invited_at']) . '邀请过，一共看了 ' . (int) $p['reviewed'] . ' 篇' : '还没有邀请过') ?></small></div>
                    <div class="rv-do">
                        <?php if (!$off): ?><a class="button button-small" href="<?= e(url('admin/reviewers/invite') . '?people[]=' . (int) $p['id']) ?>">邀请</a><?php endif; ?>
                        <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="<?= $off ? 'resume' : 'pause' ?>"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="link-button" type="submit"><?= $off ? '恢复' : '暂停' ?></button></form>
                        <form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="remove"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="link-button" type="submit" data-confirm="移除<?= e($p['name']) ?>？" data-confirm-sub="这个人的链接马上失效。以前的意见会保留。" data-confirm-title="移除代审人" data-confirm-confirm="移除">移除</button></form>
                    </div>
                    <details<?= $editing ? ' open' : '' ?>><summary>修改</summary>
                        <form class="rv-form" method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="edit"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <label><span>称呼</span><input name="name" required maxlength="40" value="<?= e($editing ? $form['name'] : $p['name']) ?>"></label>
                            <label><span>邮箱</span><input type="email" name="email" required maxlength="190" value="<?= e($editing ? $form['email'] : $p['email']) ?>"></label>
                            <button class="button button-small" type="submit">保存</button></form></details>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <form class="rv-form rv-box" method="post" action="<?= e($here) ?>">
        <input type="hidden" name="op" value="add">
        <label><span>称呼</span><input name="name" required maxlength="40" autocomplete="off" value="<?= e($op === 'add' ? $form['name'] : '') ?>" placeholder="邀请信会这样称呼对方"></label>
        <label><span>邮箱</span><input type="email" name="email" required maxlength="190" autocomplete="off" value="<?= e($op === 'add' ? $form['email'] : '') ?>" placeholder="name@example.com"></label>
        <button class="button" type="submit">加入名单</button>
    </form>

    <?php if ($active): ?>
        <details class="desk-more" id="plan"<?= $planOpen ? ' open' : '' ?>>
            <summary>安排一段时间的代审</summary>
            <form class="rv-box rv-plan-form" method="post" action="<?= e($here) ?>" data-plan-form>
                <input type="hidden" name="op" value="plan">
                <fieldset><legend>请谁帮忙</legend><div class="rv-chips"><?php foreach ($active as $p): ?><label><input type="checkbox" name="people[]" value="<?= (int) $p['id'] ?>"<?= in_array((string) $p['id'], $form['people'], true) || count($active) === 1 ? ' checked' : '' ?>><span><?= e($p['name']) ?></span></label><?php endforeach; ?></div></fieldset>
                <label class="rv-date"><span>从哪天开始</span><input type="date" name="from" required value="<?= e($form['from']) ?>"></label>
                <fieldset><legend>多久</legend><div class="rv-chips"><?php foreach (['1' => '1 天', '3' => '3 天', '7' => '1 周', '14' => '2 周', '30' => '1 个月', '0' => '自己选日期'] as $value => $label): ?><label><input type="radio" name="days" value="<?= $value ?>"<?= $form['days'] === (string) $value ? ' checked' : '' ?>><span><?= $label ?></span></label><?php endforeach; ?></div></fieldset>
                <label class="rv-date" data-plan-to><span>到哪天为止（只在选「自己选日期」时用，包含当天）</span><input type="date" name="to" value="<?= e($form['to']) ?>"></label>
                <?php $canPublish = $form['can_publish']; require __DIR__ . '/partials/reviewer-rights.php'; ?>
                <label class="rv-note"><span>想顺便说的话（可以不填）</span><textarea name="note" rows="2" maxlength="300" placeholder="例如：我下周出差，回来请你吃饭。AI 会自然地写进信里。"><?= e($form['note']) ?></textarea></label>
                <p class="news-action-hint">这段时间里的邀请信由 AI 写好后直接发出，不再逐封给你看。每人每天最多一封，没有新稿就不发。每人从头到尾用同一个链接和密码，最后一天结束时（北京时间）失效。<?= $plan ? '保存后会代替现在的安排：旧链接马上失效，对方会收到新的链接和密码。' : '' ?></p>
                <button class="button" type="submit">开始安排</button>
            </form>
        </details>
    <?php endif; ?>

    <?php if ($invites): ?>
        <h2 id="invites">邀请记录</h2>
        <ul class="rv-invites">
            <?php foreach ($invites as $i): [$state, $label] = review_invite_state($i); $live = in_array($state, ['sent', 'open'], true); ?>
                <li><span class="rv-state is-<?= $state ?>"><?= e($label) ?></span>
                    <div><strong><?= e($i['name'] ?? '已移除的人') ?></strong><span><?= $i['items'] === null ? '所有待审稿件' : count((array) json_decode((string) $i['items'], true)) . ' 篇' ?>，<?= (int) $i['can_publish'] === 1 ? '可以直接发布' : '只提意见' ?>，看完 <?= (int) $i['done'] ?> 篇</span>
                        <small><?= time_ago_html((int) $i['created_at']) ?>发出<?= $live ? '，' . e(beijing_time((int) $i['expires_at'], 'n月j日 H:i')) . '（北京时间）过期' : '' ?><?= $live && (int) $i['mailed_at'] > (int) $i['created_at'] + 60 ? '，最近一封邮件是' . time_ago_html((int) $i['mailed_at']) : '' ?></small></div>
                    <div class="rv-do">
                        <?php if (isset($people[$i['person_id']]) && (int) $i['paused'] === 0 && $state !== 'open'): ?><form method="post" action="<?= e($here) ?>" data-busy-form><input type="hidden" name="op" value="resend"><input type="hidden" name="id" value="<?= (int) $i['id'] ?>"><button class="link-button" type="submit" data-busy="正在发送…">重新发送</button></form><?php endif; ?>
                        <?php if ($live): ?><form method="post" action="<?= e($here) ?>"><input type="hidden" name="op" value="revoke"><input type="hidden" name="id" value="<?= (int) $i['id'] ?>"><button class="link-button" type="submit" data-confirm="收回这份邀请？" data-confirm-sub="链接和密码马上失效。已经提交的意见会保留。" data-confirm-title="收回邀请" data-confirm-confirm="收回">收回</button></form><?php endif; ?>
                    </div></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
