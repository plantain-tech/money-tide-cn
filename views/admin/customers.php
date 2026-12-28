<?php
$pageTitle = '客户与收款 - 钱潮 Money Tide';
$paying = array_filter($orders, static fn (array $o): bool => (int) $o['live'] === 1 && in_array($o['status'], ['active', 'trialing'], true));
$monthly = (int) round(array_sum(array_map(static fn (array $o): int => (int) $o['cancel_at_end'] ? 0 : (int) $o['amount'], $paying)) / 100);
$goal = 500;
$need = $monthly < $goal ? (int) ceil(($goal - $monthly) / $price) : 0;
?>
<section class="admin-shell desk">
    <div class="admin-topbar">
        <div>
            <h1>客户与收款</h1>
            <p>客户在企业服务页付款，Stripe 收款后转到你的银行账户。</p>
        </div>
        <div class="admin-actions">
            <a class="ghost-link" href="<?= e(url('services')) ?>" target="_blank" rel="noopener">看服务页</a>
            <a class="ghost-link" href="<?= e(url('admin')) ?>">工作台</a>
        </div>
    </div>

    <?php if ($flash !== ''): ?><div class="status-banner is-ready" role="status"><strong>提示</strong><span><?= e($flash) ?></span></div><?php endif; ?>

    <?php if ($mode === 'off'): ?>
        <div class="status-banner is-warning"><strong>网上付款还没开通</strong><span>服务页现在只显示「免费要一篇样稿」。</span></div>
        <ol class="cust-setup">
            <li><strong>开通 Stripe 账户</strong><span>在 <a href="https://dashboard.stripe.com/register" target="_blank" rel="noopener">dashboard.stripe.com</a> 注册，国家选你的银行账户所在地。</span></li>
            <li><strong>拿到测试密钥</strong><span>在 Stripe 的沙盒（sandbox）里打开 <a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener">API keys</a>，新建一个密钥。</span></li>
            <li><strong>填进 config.php</strong><span>放在网站根目录的 config.php 里：<code>'payments' =&gt; ['stripe_secret_key' =&gt; '你的密钥'],</code></span></li>
        </ol>
    <?php elseif (!$sync['ok']): ?>
        <div class="status-banner is-error"><strong>没有连上 Stripe</strong><span><?= e($sync['message']) ?></span></div>
    <?php elseif ($mode === 'test'): ?>
        <div class="status-banner is-warning"><strong>测试模式</strong><span>已连上 Stripe。只有登录后台的你能看到付款按钮。在服务页用测试卡 4242 4242 4242 4242 付一次，成功后把 config.php 里的密钥换成正式密钥（live）。</span></div>
    <?php else: ?>
        <div class="status-banner is-ready"><strong>正在收款</strong><span>已连上 Stripe，客户可以直接付款。</span></div>
    <?php endif; ?>

    <div class="desk-today" style="--done:<?= min(5, round($monthly / $goal * 5, 2)) ?>">
        <p><strong>每月 $<?= number_format($monthly) ?></strong><span><?= $need > 0 ? '目标 $' . $goal . '，按现在的价格还差 ' . $need . ' 位客户。' : '已达到每月 $' . $goal . ' 的目标。' ?></span></p>
        <i aria-hidden="true"></i>
    </div>

    <?php if ($orders): ?>
        <h2>客户</h2>
        <ul class="desk-list">
        <?php foreach ($orders as $order): [$state, $tone] = service_order_state($order); ?>
            <li class="desk-item cust">
                <details>
                    <summary>
                        <strong><?= e($order['business'] ?: $order['email']) ?></strong>
                        <span>每月 $<?= e(number_format($order['amount'] / 100, $order['amount'] % 100 ? 2 : 0)) ?><?= (int) $order['live'] ? '' : '，测试' ?></span>
                        <em class="is-<?= e($tone) ?>"><?= e($state) ?></em>
                        <span><?= trim((string) $order['topics']) !== '' ? '已填主题' : '还没填主题' ?></span>
                    </summary>
                    <dl>
                        <dt>邮箱</dt><dd><a href="mailto:<?= e($order['email']) ?>"><?= e($order['email']) ?></a></dd>
                        <dt>付款时间</dt><dd><?= time_ago_html((string) $order['created_at']) ?></dd>
                        <?php foreach (['topics' => '想写的主题', 'rules' => '不能写的内容', 'website' => '网站'] as $key => $label): if (trim((string) $order[$key]) !== ''): ?>
                            <dt><?= e($label) ?></dt><dd class="pre"><?= e((string) $order[$key]) ?></dd>
                        <?php endif; endforeach; ?>
                        <dt>链接</dt><dd><a href="<?= e(url('services/order/' . $order['token'])) ?>" target="_blank" rel="noopener">客户看到的订单页</a><?php if ($order['customer_id'] !== ''): ?>，<a href="https://dashboard.stripe.com/<?= (int) $order['live'] ? '' : 'test/' ?>customers/<?= e(rawurlencode($order['customer_id'])) ?>" target="_blank" rel="noopener">在 Stripe 里查看</a><?php endif; ?></dd>
                    </dl>
                </details>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="empty-state"><strong>还没有客户</strong><p>有人付款后会出现在这里，你也会收到邮件。</p></div>
    <?php endif; ?>

    <h2>价格</h2>
    <form class="cms-form cust-price" method="post" action="<?= e(url('admin/customers')) ?>">
        <label>每月价格（美元）<input type="number" name="price" min="1" max="9999" step="1" required value="<?= $price ?>"></label>
        <button class="button" type="submit">保存价格</button>
        <p>服务页、首页和付款页会一起更新。老客户继续按原来的价格续费。</p>
    </form>
</section>
