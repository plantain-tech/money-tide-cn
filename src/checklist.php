<?php

declare(strict_types=1);

/**
 * 《新移民理财清单（美国）》 — the free download that gives readers a reason to subscribe.
 *
 *   /checklist        public sign-up page (?from=xhs tags which post sent the reader)
 *   /checklist/read   the checklist itself, opened with the link we show and email
 *
 * The gate is deliberately soft: everyone gets the same link, so a reader who
 * forwards it never exposes their own email address.
 *
 * YEARLY UPDATE: the IRS publishes new limits every October/November. Update
 * checklist_numbers(), the amounts in checklist_sections(), checklist_deadlines(),
 * and both constants below.
 */

const CHECKLIST_CHECKED_ON = '2026-12-24';   // last time every figure was compared with its source
const CHECKLIST_VALID_UNTIL = '2027-12-31';  // after this the page warns that figures may be old

/** @return array<string,string> reader situations used by the filter */
function checklist_audiences(): array
{
    return ['gc' => '绿卡', 'work' => '工作签证', 'student' => '留学生'];
}

/** @return list<array{id:string,title:string,when:string,items:list<array<string,mixed>>}> */
function checklist_sections(): array
{
    $all = ['gc', 'work', 'student'];
    $earners = ['gc', 'work'];

    return [
        ['id' => 'arrive', 'title' => '先把基础办好', 'when' => '落地 30 天内', 'items' => [
            ['id' => 'ssn', 'short' => 'SSN', 'who' => $all, 'title' => '拿到社会安全号（SSN）',
                'text' => '移民签证申请表上勾选过 SSN 的，卡片通常在入境后三周内寄到，没收到就联系 SSA。持工作签证的，入境约 10 天后再申请。不能申请 SSN、但需要报税的，改为申请 ITIN。',
                'sources' => [['SSA 中文说明', 'https://www.ssa.gov/pubs/CH-05-10096.pdf'], ['IRS：ITIN', 'https://www.irs.gov/tin/itin/individual-taxpayer-identification-number-itin']]],
            ['id' => 'bank', 'short' => '银行账户', 'who' => $all, 'title' => '开一个支票账户和一个储蓄账户',
                'text' => '带上护照、签证和住址证明。各家银行要求不同，去之前先问两件事：没有 SSN 能不能开户，怎样免月费。选有 FDIC 保险的银行：每人在每家银行的每类账户至少保 25 万美元，不要求是公民或居民。',
                'sources' => [['FDIC：存款保险', 'https://www.fdic.gov/resources/deposit-insurance/faq']]],
            ['id' => 'health', 'short' => '医保', 'who' => $all, 'title' => '确认医疗保险从哪天开始',
                'text' => '有工作的，向 HR 问清入保截止日。留学生先看学校的保险。都没有的，从国外搬到美国后通常有 60 天可以在 Marketplace 买保险。2027 年起，保费补贴只给绿卡持有者等少数身份，持签证的人仍可全价购买。',
                'sources' => [['HealthCare.gov：移民身份', 'https://www.healthcare.gov/immigrants/lawfully-present-immigrants/'], ['特殊投保期', 'https://www.healthcare.gov/coverage-outside-open-enrollment/special-enrollment-period/']]],
            ['id' => 'snapshot', 'short' => '资产记录', 'who' => $all, 'title' => '给国内资产做一份记录',
                'text' => '列出国内每个银行、证券和基金账户，记下账号和当年最高余额。股票和房产再记下买入价与日期。以后申报海外账户、卖出资产算税，都要用到。',
                'sources' => [['IRS：FBAR 说明', 'https://www.irs.gov/businesses/small-businesses-self-employed/report-of-foreign-bank-and-financial-accounts-fbar']]],
        ]],
        ['id' => 'settle', 'title' => '建立信用和安全垫', 'when' => '前 90 天', 'items' => [
            ['id' => 'credit', 'short' => '信用卡', 'who' => $all, 'title' => '开始积累信用，每月全额还款',
                'text' => '没有信用记录，可以从押金信用卡（secured card）开始，申请前确认发卡行会向信用局报告。设好自动还款，按时还款对分数影响最大。用掉的额度最好低于三成。不需要为了刷分而欠款付利息。',
                'sources' => [['CFPB：怎样保持好信用', 'https://www.consumerfinance.gov/ask-cfpb/how-do-i-get-and-keep-a-good-credit-score-en-318/'], ['CFPB：从零开始', 'https://files.consumerfinance.gov/f/documents/201612_cfpb_credit_invisible_checklist.PDF']]],
            ['id' => 'report', 'short' => '信用报告', 'who' => $all, 'title' => '免费查信用报告，再冻结信用',
                'text' => '三大信用局的报告每周都可以免费查一次，官方网站只有 AnnualCreditReport.com。近期不申请贷款或信用卡的话，可以分别在三家免费冻结信用，防止别人冒名开户；要申请时再临时解冻。',
                'sources' => [['AnnualCreditReport.com', 'https://www.annualcreditreport.com/'], ['USA.gov：信用冻结', 'https://www.usa.gov/credit-freeze']]],
            ['id' => 'w4', 'short' => 'W-4', 'who' => $earners, 'title' => '入职时填对 W-4',
                'text' => 'W-4 决定每次发薪预扣多少税，填错了，报税时可能要补一大笔。配偶也工作或有多份收入的，用 IRS 的计算器核对一次。还不是税务居民的人，要按 IRS Notice 1392 的特别说明填写。',
                'sources' => [['IRS：预扣税计算器', 'https://www.irs.gov/individuals/tax-withholding-estimator'], ['Notice 1392', 'https://www.irs.gov/forms-pubs/about-notice-1392']]],
            ['id' => 'emergency', 'short' => '应急金', 'who' => $all, 'title' => '存一笔应急金',
                'text' => '刚到美国时，工作、身份和住处都可能变化。先存够一个月的必要开支，再慢慢加到常说的 3 到 6 个月。放在随时能取的储蓄账户里，和日常花的钱分开。',
                'sources' => [['CFPB：应急金指南', 'https://www.consumerfinance.gov/an-essential-guide-to-building-an-emergency-fund/']]],
        ]],
        ['id' => 'year1', 'title' => '弄清税务身份，用好账户', 'when' => '第一年', 'items' => [
            ['id' => 'residency', 'short' => '税务居民', 'who' => $all, 'title' => '判断自己是不是税务居民',
                'text' => '税务居民和移民身份是两回事。有绿卡就是。没有绿卡的，看在美天数：今年至少 31 天，并且今年天数 + 去年的 1/3 + 前年的 1/6 达到 183 天。F、J 签证的学生通常前 5 个日历年不计天数，但要交 Form 8843。',
                'sources' => [['IRS：居留天数测试', 'https://www.irs.gov/individuals/international-taxpayers/substantial-presence-test'], ['Form 8843', 'https://www.irs.gov/forms-pubs/about-form-8843']]],
            ['id' => '401k', 'short' => '401(k)', 'who' => $earners, 'title' => '问清公司的 401(k) 匹配',
                'text' => '问 HR 三个问题：公司匹配多少，我要存多少才能拿满，工作多久后这笔钱才完全归我。2027 年个人最多存 25,500 美元，50 岁以上可以更多。59 岁半之前取出，除了照常缴所得税，一般还要多缴 10%，打算回国的人要先算清楚。',
                'sources' => [['IRS：2027 年上限', 'https://content.govdelivery.com/accounts/USIRS/bulletins/4328e49'], ['提前取款', 'https://www.irs.gov/retirement-plans/plan-participant-employee/retirement-topics-exceptions-to-tax-on-early-distributions']]],
            ['id' => 'ira', 'short' => 'IRA', 'who' => $earners, 'title' => '了解 IRA 和 Roth IRA',
                'text' => '有劳动收入就可以自己开，2026 和 2027 年上限都是 7,500 美元，50 岁以上可多存 1,100 美元。2026 年度的额度在 2027 年 4 月 15 日前仍可存入。Roth IRA 有收入限制：2027 年单身超过 158,000 美元、夫妻合报超过 250,000 美元后，可存金额逐步减少。',
                'sources' => [['IRS：2027 年上限', 'https://content.govdelivery.com/accounts/USIRS/bulletins/4328e49'], ['IRA 存款规则', 'https://www.irs.gov/retirement-plans/plan-participant-employee/retirement-topics-ira-contribution-limits']]],
            ['id' => 'pfic', 'short' => '国内基金', 'who' => $earners, 'title' => '买卖国内基金前先问税务师',
                'text' => '成为税务居民后，中国的公募基金、货币基金和理财产品可能被美国视为 PFIC（被动外国投资公司），税率和申报都很麻烦，需要交 Form 8621。手里已有的，先别急着加仓或卖出，请找熟悉中美税务的 CPA 看一遍。',
                'sources' => [['IRS：Form 8621', 'https://www.irs.gov/instructions/i8621']]],
            ['id' => 'kids', 'short' => '儿童账户', 'who' => $earners, 'title' => '有孩子的，查一下 1,000 美元政府存款',
                'text' => '2025 到 2028 年出生、有 SSN 的美国公民孩子，可以在 Trump Account 里得到政府一次性存入的 1,000 美元。即使账户已自动开好，这笔钱仍要家长主动申请。',
                'sources' => [['IRS：Trump Accounts', 'https://www.irs.gov/trumpaccounts']]],
        ]],
        ['id' => 'cross', 'title' => '中美之间的钱', 'when' => '有国内资产或跨境转账时', 'items' => [
            ['id' => 'fbar', 'short' => 'FBAR', 'who' => $earners, 'title' => '海外账户合计超过 1 万美元：申报 FBAR',
                'text' => '税务居民的所有海外账户加起来，一年中任何一天超过 10,000 美元，就要申报，没有收入也一样。4 月 15 日截止，自动延期到 10 月 15 日。它不随税表提交，要在 FinCEN 网站免费填报。漏报可能面临高额罚款。',
                'sources' => [['IRS：FBAR 说明', 'https://www.irs.gov/businesses/small-businesses-self-employed/report-of-foreign-bank-and-financial-accounts-fbar'], ['FinCEN 填报', 'https://bsaefiling.fincen.gov/']]],
            ['id' => 'f8938', 'short' => 'Form 8938', 'who' => $earners, 'title' => '海外资产更多时：再交 Form 8938',
                'text' => '住在美国的单身税务居民，海外金融资产年末超过 50,000 美元，或年内任何时候超过 75,000 美元，要随税表交 Form 8938。夫妻合报的门槛是 100,000 和 150,000 美元。交了它，FBAR 仍然要报。',
                'sources' => [['IRS：两份表对比', 'https://www.irs.gov/businesses/comparison-of-form-8938-and-fbar-requirements']]],
            ['id' => 'f3520', 'short' => '父母赠与', 'who' => $earners, 'title' => '收到国内父母的大额赠与：申报 Form 3520',
                'text' => '税务居民一年内从外国个人收到的赠与合计超过 100,000 美元，要单独交 Form 3520。有亲属关系的人要加在一起算，比如父亲和母亲。这是申报，收赠与的人通常不用为此缴所得税；但漏报每月罚 5%，最高 25%。',
                'sources' => [['IRS：外国人赠与', 'https://www.irs.gov/businesses/gifts-from-foreign-person']]],
            ['id' => 'safe', 'short' => '购汇额度', 'who' => $all, 'title' => '从中国汇款，守住 5 万美元额度的规矩',
                'text' => '中国境内个人每年购汇的便利化额度是等值 5 万美元，凭身份证办理。购汇不能用于境外买房、证券投资，也不要借亲友的额度分拆汇款。超出额度的，先问银行需要哪些证明材料。',
                'sources' => [['国家外汇管理局问答', 'https://www.safe.gov.cn/beijing/file/file/20191127/b29df7fa63504266b9ccb23429185d40.pdf']]],
            ['id' => 'remit', 'short' => '汇款税', 'who' => $all, 'title' => '从美国汇出，别用现金付款',
                'text' => '2026 年起，用现金、汇票（money order）或银行本票付款的国际汇款，要多缴 1% 的税。从美国的银行账户转账，或用美国发行的借记卡、信用卡付款，不用缴。汇款前还要比较手续费和汇率差。',
                'sources' => [['联邦公报：汇款税', 'https://www.federalregister.gov/documents/2026/04/13/2026-07085/excise-tax-on-remittance-transfers']]],
        ]],
        ['id' => 'yearly', 'title' => '报税和防骗', 'when' => '每年', 'items' => [
            ['id' => 'file', 'short' => '免费报税', 'who' => $all, 'title' => '4 月 15 日前报税，先看免费渠道',
                'text' => '税务居民用 1040，申报全球收入，国内的工资、利息和房租也算；已在中国缴的税可能可以抵免。非税务居民用 1040-NR。调整后总收入不超过 95,000 美元，可用 IRS Free File 免费软件，2027 年 1 月开放。收入约 70,244 美元以下，还可以找 VITA 志愿者免费帮忙。',
                'sources' => [['IRS Free File', 'https://www.irs.gov/e-file-do-your-taxes-for-free'], ['VITA', 'https://www.irs.gov/individuals/free-tax-return-preparation-for-qualifying-taxpayers'], ['非税务居民', 'https://www.irs.gov/individuals/international-taxpayers/taxation-of-nonresident-aliens']]],
            ['id' => 'scam', 'short' => '防骗', 'who' => $all, 'title' => '记住：先挂电话，再核实',
                'text' => '冒充 IRS、领事馆和公安的电话专找新来的人。IRS 不会在没有寄信通知的情况下直接打电话。对方催你马上转账、买礼品卡或保密，就是骗子。挂断后，自己到官网查电话打回去。',
                'sources' => [['IRS：税务诈骗', 'https://www.irs.gov/help/tax-scams']]],
        ]],
    ];
}

/** @return list<array{0:string,1:string,2:string}> label, figure, source */
function checklist_numbers(): array
{
    $limits = 'https://content.govdelivery.com/accounts/USIRS/bulletins/4328e49';
    $infl = 'https://www.irs.gov/newsroom/irs-releases-tax-inflation-adjustments-for-tax-year-2027-taxpayers-continue-to-benefit-from-the-working-families-tax-cuts';
    return [
        ['401(k) 个人存款上限（50 岁以下）', '$25,500', $limits],
        ['IRA 存款上限（50 岁以下）', '$7,500', $limits],
        ['标准扣除额：单身', '$16,600', $infl],
        ['标准扣除额：夫妻合报', '$33,200', $infl],
        ['每年给每个人的免申报赠与额', '$20,000', $infl],
        ['给非公民配偶的赠与额', '$201,000', 'https://www.irs.gov/pub/irs-drop/rp-26-35.pdf'],
    ];
}

/** Upcoming dates only; past ones drop off by themselves. */
function checklist_deadlines(?string $today = null): array
{
    $today ??= (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
    return array_values(array_filter([
        ['2027-01-31', 'HealthCare.gov 2027 年医保投保截止。部分州有自己的平台，日期可能不同。'],
        ['2027-04-15', '2026 年报税、FBAR、Form 3520 截止，也是存入 2026 年度 IRA 的最后一天。'],
        ['2027-10-15', '报税延期（需先申请）和 FBAR 自动延期的最后期限。'],
    ], static fn (array $d): bool => $d[0] >= $today));
}

function checklist_item_count(): int
{
    return array_sum(array_map(static fn (array $s): int => count($s['items']), checklist_sections()));
}

/** "xhs" from /checklist?from=xhs becomes the subscriber source "checklist-xhs". */
function checklist_source($from): string
{
    $from = is_string($from) ? strtolower($from) : '';
    $from = substr((string) preg_replace('/[^a-z0-9_-]/', '', $from), 0, 24);
    return $from === '' ? 'checklist' : 'checklist-' . $from;
}

function checklist_source_label(string $source): string
{
    $tag = $source === 'checklist' ? '' : substr($source, strlen('checklist-'));
    return ['' => '未标记来源', 'home' => '首页卡片', 'nav' => '顶部菜单', 'article' => '文章页卡片', 'wealth' => '理财文章', 'tax' => '报税文章', 'immigration' => '移民文章', 'housing' => '住房文章', 'saving' => '省钱文章', 'living' => '生活文章', 'life' => '北美生活页', 'share' => '读者分享',
        'xhs' => '小红书', 'wechat' => '微信', 'telegram' => 'Telegram'][$tag] ?? $tag;
}

function checklist_access_key(): string
{
    return substr(hash_hmac('sha256', 'newcomer-checklist', monetize_link_secret()), 0, 16);
}

function checklist_read_url(): string
{
    return canonical_url('checklist/read?k=' . checklist_access_key());
}

function ensure_checklist_schema(): void
{
    static $done = false;
    $pdo = db();
    if ($done || !$pdo instanceof PDO) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS checklist_sends (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            ip_hash CHAR(16) NOT NULL,
            status VARCHAR(10) NOT NULL,
            message VARCHAR(500) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_checklist_email (email, created_at),
            INDEX idx_checklist_ip (ip_hash, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done = true;
    } catch (Throwable $exception) {
    }
}

/**
 * Email the checklist link. Anyone can type anyone's address into a public form,
 * so sends are limited: once a day per address, 10 an hour per visitor, and never
 * beyond the daily quota shared with the digest. Being limited is harmless: the
 * reader still sees the checklist on screen.
 */
function checklist_send_email(string $email): bool
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return false;
    }
    ensure_checklist_schema();
    $email = strtolower(trim($email));
    $ipHash = substr(hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''), monetize_link_secret()), 0, 16);
    try {
        $byEmail = $pdo->prepare("SELECT COUNT(*) FROM checklist_sends WHERE email = :v AND status = 'sent' AND created_at >= NOW() - INTERVAL 24 HOUR");
        $byEmail->execute(['v' => $email]);
        if ((int) $byEmail->fetchColumn() > 0) {
            return true; // already in their inbox
        }
        $byIp = $pdo->prepare('SELECT COUNT(*) FROM checklist_sends WHERE ip_hash = :v AND created_at >= NOW() - INTERVAL 1 HOUR');
        $byIp->execute(['v' => $ipHash]);
        if ((int) $byIp->fetchColumn() >= 10 || digest_emails_sent_last_24h() >= digest_settings()['daily_cap']) {
            return false;
        }
    } catch (Throwable $exception) {
        return false; // cannot check the limits, so do not send
    }

    $result = send_email_via_provider($email, '你的《新移民理财清单》在这里', checklist_email_html($email));
    try {
        $pdo->prepare('INSERT INTO checklist_sends (email, ip_hash, status, message) VALUES (:e, :i, :s, :m)')->execute([
            'e' => $email, 'i' => $ipHash, 's' => $result['ok'] ? 'sent' : 'failed',
            'm' => mb_substr((string) ($result['message'] ?? ''), 0, 500, 'UTF-8'),
        ]);
    } catch (Throwable $exception) {
    }
    return (bool) $result['ok'];
}

function checklist_email_html(string $email): string
{
    $link = e(checklist_read_url());
    $base = e(site_base_url());
    $host = e(site_host());
    $unsub = e(site_base_url() . '/unsubscribe?token=' . rawurlencode(generate_unsubscribe_token($email)));
    $count = checklist_item_count();
    $dates = '';
    foreach (checklist_deadlines() as [$date, $text]) {
        $label = e((new DateTimeImmutable($date))->format('Y 年 n 月 j 日'));
        $dates .= '<p style="margin:0 0 12px;padding-left:12px;border-left:3px solid #dcff00;font-size:15px;line-height:1.6;color:#222;"><strong>' . $label . '</strong><br>' . e($text) . '</p>';
    }
    if ($dates !== '') {
        $dates = '<p style="margin:26px 0 12px;font-size:16px;font-weight:700;color:#0a0a0a;">接下来的重要日期</p>' . $dates;
    }
    return <<<HTML
<!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>新移民理财清单</title></head>
<body style="margin:0;padding:0;background:#f6f4ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'PingFang SC','Microsoft YaHei',sans-serif;">
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#f6f4ee;padding:24px 0;"><tr><td align="center">
<table cellpadding="0" cellspacing="0" border="0" width="600" style="max-width:600px;width:100%;background:#ffffff;border:2px solid #0a0a0a;">
<tr><td style="padding:26px 26px 22px;">
<h1 style="margin:0 0 12px;font-size:24px;line-height:1.35;color:#0a0a0a;">新移民理财清单（美国）</h1>
<p style="margin:0 0 18px;font-size:16px;line-height:1.65;color:#222;">{$count} 件事，按时间排好。每件都附官方来源，做完一件勾一件。</p>
<p style="margin:0;"><a href="{$link}" style="display:inline-block;background:#dcff00;color:#0a0a0a;border:2px solid #0a0a0a;font-weight:700;font-size:16px;text-decoration:none;padding:12px 20px;">打开清单</a></p>
{$dates}
<p style="margin:24px 0 0;font-size:14px;line-height:1.6;color:#555;">你也订阅了钱潮早报，每天一封中文财经简报。不想收，点下面的退订即可，清单仍然可以看。</p>
</td></tr>
<tr><td style="padding:16px 26px;background:#0a0a0a;color:#f6f4ee;font-size:12px;line-height:1.7;text-align:center;">
钱潮 Money Tide · <a href="{$base}" style="color:#dcff00;text-decoration:none;">{$host}</a> · <a href="{$unsub}" style="color:#dcff00;">一键退订</a><br>
<span style="color:#999;">内容仅供参考，不构成税务、法律或投资建议。</span>
</td></tr></table>
</td></tr></table>
</body></html>
HTML;
}

/** @return array{ok:bool,message?:string,emailed?:bool} */
function checklist_signup(array $input): array
{
    if (trim((string) ($input['website'] ?? '')) !== '') {
        return ['ok' => false, 'message' => '提交失败，请刷新页面再试。']; // honeypot
    }
    $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
    $result = subscribe_email($email, [], checklist_source($input['from'] ?? ''));
    if (empty($result['ok'])) {
        return ['ok' => false, 'message' => (string) $result['message']];
    }
    return ['ok' => true, 'emailed' => checklist_send_email($email)];
}

/** Visits and new subscribers per source over the last 30 days, for /admin/analytics. */
function checklist_stats(): array
{
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    $rows = [];
    try {
        foreach ($pdo->query("SELECT source, COUNT(DISTINCT ua_hash, DATE(created_at)) AS n FROM analytics_events
            WHERE event_type = 'checklist_view' AND created_at >= NOW() - INTERVAL 30 DAY GROUP BY source") as $r) {
            $rows[(string) $r['source']]['views'] = (int) $r['n'];
        }
        foreach ($pdo->query("SELECT source, COUNT(*) AS n FROM subscribers
            WHERE (source = 'checklist' OR source LIKE 'checklist-%') AND created_at >= NOW() - INTERVAL 30 DAY GROUP BY source") as $r) {
            $rows[(string) $r['source']]['subs'] = (int) $r['n'];
        }
    } catch (Throwable $exception) {
    }
    $out = [];
    foreach ($rows as $source => $r) {
        $out[] = ['source' => (string) $source, 'views' => $r['views'] ?? 0, 'subs' => $r['subs'] ?? 0];
    }
    usort($out, static fn (array $a, array $b): int => [$b['subs'], $b['views']] <=> [$a['subs'], $a['views']]);
    return array_slice($out, 0, 12);
}
