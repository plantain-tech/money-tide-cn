<?php

declare(strict_types=1);

/**
 * Number & money fidelity (reader report 2026-12-23: "17 billion" was published
 * as "17 亿美元" instead of "170 亿美元", and a deal still in talks read as done).
 *
 * Three layers:
 *  1. ai_number_fidelity_rule() — appended to every AI prompt (via
 *     ai_proper_noun_rule()): explicit EN→ZH magnitude table + keep the
 *     source's uncertainty and attribution.
 *  2. number_fidelity_check() — deterministic, no AI: compares every amount in
 *     the English source material with the Chinese draft, auto-fixes clear
 *     magnitude slips (billion→亿 ×10, million→万 ×100) and reports anything
 *     unresolved, plus "in talks" stories that the draft states as settled.
 *  3. Drafts with unresolved issues are forced to 人工审核 (auto_review.php),
 *     so they can't be auto-published.
 */

function ai_number_fidelity_rule(): string
{
    return "\n\n【硬性要求 · 数字与金额换算（必须逐个核对）】"
        . "英文金额换成中文时，先换算再写，写完再反向核对位数：\n"
        . "  · 1 million = 100万；10 million = 1000万；100 million = 1亿\n"
        . "  · 1 billion = 10亿；1.5 billion = 15亿；17 billion = 170亿；100 billion = 1000亿\n"
        . "  · 1 trillion = 1万亿；2.5 trillion = 2.5万亿\n"
        . "  · 例：\$17 billion = 170亿美元（不是 17亿美元）；\$500 million = 5亿美元（不是 500万美元）；\$1.8 billion = 18亿美元\n"
        . "绝对禁止把「X billion」直接写成「X亿」、把「X million」直接写成「X万」。百分比、股数、人数等其他数字也必须与素材一致，不得编造或混用。"
        . "\n【硬性要求 · 保留不确定性与信息来源】"
        . "素材里是 in talks / in discussions / considering / weighing / plans to / reportedly / sources said / could / may 的，"
        . "中文必须相应写成「正在洽谈 / 正在商讨 / 考虑 / 计划 / 据报道 / 据知情人士 / 可能」，"
        . "不得把仍在谈判或未经证实的事项写成已经完成或已确认；条款未定时写明「具体条款尚未确定」。"
        . "转述媒体独家或传闻时注明来源，例如「据路透社 (Reuters) 报道」「据彭博社 (Bloomberg) 报道」。";
}

/** Normalise "1,200.5" → 1200.5 */
function nf_num(string $s): float
{
    return (float) str_replace([',', '，'], '', $s);
}

/** Format a value expressed in 亿 the way Chinese finance copy writes it. */
function nf_format_yi(float $yi): string
{
    $trim = static function (float $v): string {
        $s = rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        return $s === '' ? '0' : $s;
    };
    if ($yi >= 10000) {
        return $trim($yi / 10000) . '万亿';
    }
    if ($yi >= 1) {
        return $trim($yi) . '亿';
    }
    return $trim($yi * 10000) . '万';
}

/**
 * Amounts in English text, each as ['raw' => '17', 'unit' => 'billion', 'yi' => 170.0].
 * Matches "$17 billion", "17bn", "US$1.8B", "500 million", "€2.5 trillion".
 */
function nf_source_amounts(string $text): array
{
    $out = [];
    if (preg_match_all('/(?<![\w.])(\d{1,3}(?:,\d{3})*(?:\.\d+)?|\d+(?:\.\d+)?)[\s-]?(trillion|tn|billion|bn|million|mln|mn|[bmt])\b/i', $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $n = nf_num($hit[1]);
            $u = strtolower($hit[2]);
            // Bare b/m/t only count when written like "$17B" / "17B" right after a currency sign or digit.
            if (in_array($u, ['b', 'm', 't'], true) && !preg_match('/[$€£¥]\s?' . preg_quote($hit[1], '/') . '\s?' . preg_quote($hit[2], '/') . '/iu', $text)) {
                continue;
            }
            $unit = match (true) {
                in_array($u, ['trillion', 'tn', 't'], true) => 'trillion',
                in_array($u, ['billion', 'bn', 'b'], true) => 'billion',
                default => 'million',
            };
            $yi = match ($unit) {
                'trillion' => $n * 10000,
                'billion' => $n * 10,
                default => $n / 100,
            };
            $out[] = ['raw' => $hit[1], 'n' => $n, 'unit' => $unit, 'yi' => $yi];
        }
    }
    return $out;
}

/** Chinese amounts in a draft string: ['token' => '17亿', 'n' => 17.0, 'unit' => '亿', 'yi' => 17.0]. */
function nf_draft_amounts(string $text): array
{
    $out = [];
    if (preg_match_all('/(\d+(?:,\d{3})*(?:\.\d+)?)\s?(万亿|千亿|百亿|亿|千万|百万|万)/u', $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $n = nf_num($hit[1]);
            $mult = ['万亿' => 10000, '千亿' => 1000, '百亿' => 100, '亿' => 1, '千万' => 0.1, '百万' => 0.01, '万' => 0.0001][$hit[2]];
            $out[] = ['token' => $hit[0], 'n' => $n, 'unit' => $hit[2], 'yi' => $n * $mult];
        }
    }
    return $out;
}

function nf_close(float $a, float $b): bool
{
    return abs($a - $b) <= max(0.0001, 0.011 * max(abs($a), abs($b)));
}

/** All string leaves of a payload, joined (for scanning). */
function nf_payload_text(array $payload): string
{
    $parts = [];
    array_walk_recursive($payload, static function ($v) use (&$parts): void {
        if (is_string($v)) {
            $parts[] = $v;
        }
    });
    return implode("\n", $parts);
}

/** Replace a token in every string leaf of the payload. */
function nf_payload_replace(array $payload, string $from, string $to): array
{
    array_walk_recursive($payload, static function (&$v) use ($from, $to): void {
        if (is_string($v)) {
            // Digit-boundary aware: "17亿" must not touch "117亿" or "1.17亿".
            $v = (string) preg_replace('/(?<![\d.,])' . preg_quote($from, '/') . '/u', $to, $v);
        }
    });
    return $payload;
}

/**
 * Check a Chinese draft payload against its English source material.
 * Returns ['payload' => corrected payload, 'fixed' => [...], 'unresolved' => [...]].
 */
function number_fidelity_check(string $sourceText, array $payload): array
{
    $fixed = [];
    $unresolved = [];
    $sources = nf_source_amounts($sourceText);

    if ($sources) {
        $draft = nf_draft_amounts(nf_payload_text($payload));
        $seen = [];
        foreach ($draft as $d) {
            if (isset($seen[$d['token']])) {
                continue;
            }
            $seen[$d['token']] = true;
            // Legit: matches some source amount after proper conversion.
            $legit = false;
            foreach ($sources as $s) {
                if (nf_close($d['yi'], $s['yi'])) {
                    $legit = true;
                    break;
                }
            }
            if ($legit) {
                continue;
            }
            // Classic slips: same digits as a source amount, wrong magnitude.
            foreach ($sources as $s) {
                if (!nf_close($d['n'], $s['n'])) {
                    continue;
                }
                $slip = ($s['unit'] === 'billion' && $d['unit'] === '亿')
                    || ($s['unit'] === 'million' && in_array($d['unit'], ['万', '亿'], true))
                    || ($s['unit'] === 'trillion' && $d['unit'] === '亿');
                if ($slip) {
                    $correct = nf_format_yi($s['yi']);
                    $payload = nf_payload_replace($payload, $d['token'], $correct);
                    $fixed[] = $d['token'] . ' → ' . $correct . '（原文 ' . $s['raw'] . ' ' . $s['unit'] . '）';
                    continue 2;
                }
            }
        }
        // Anything still not matching a source amount after fixes? Flag big ones only
        // (small figures like "3亿用户" often come from background, so only flag
        // amounts that share digits with a source amount but differ in value).
        foreach (nf_draft_amounts(nf_payload_text($payload)) as $d) {
            foreach ($sources as $s) {
                if (nf_close($d['n'], $s['n']) && !nf_close($d['yi'], $s['yi'])) {
                    $ok = false;
                    foreach ($sources as $s2) {
                        if (nf_close($d['yi'], $s2['yi'])) {
                            $ok = true;
                            break;
                        }
                    }
                    if (!$ok) {
                        $unresolved[$d['token']] = '金额待核：「' . $d['token'] . '」与原文「' . $s['raw'] . ' ' . $s['unit'] . '」（= ' . nf_format_yi($s['yi']) . '）不符';
                    }
                }
            }
        }
    }

    // Uncertainty: source says the deal is in talks, draft never says so.
    if (preg_match('/\b(in talks|talks with|in discussions|negotiat\w*|weighing|considering|exploring)\b/i', $sourceText)) {
        $zh = nf_payload_text($payload);
        if (!preg_match('/洽谈|谈判|磋商|协商|商讨|讨论|考虑|探讨|尚未(确定|敲定|达成|完成)|据报道|据知情|消息人士/u', $zh)) {
            $unresolved['hedge'] = '原文是「洽谈中/考虑中」，草稿未体现不确定性，可能把未完成的交易写成了既成事实';
        }
    }

    return ['payload' => $payload, 'fixed' => $fixed, 'unresolved' => array_values($unresolved)];
}

/**
 * One-time corrections of already-published content (reader reports).
 * Each entry runs once (tracked in pipeline_setting 'content_corrections').
 */
function content_corrections(): array
{
    return [
        'anthropic-17b-2026-12-23' => [
            'slug' => 'ai-anthropic-5',
            'replace' => [
                '英伟达被曝出可能承担Anthropic高达17亿美元芯片贷款最高25%的损失'
                    => '据路透社 (Reuters) 报道，Anthropic 正洽谈约 170 亿美元的融资用于采购英伟达芯片（具体条款尚未确定），英伟达可能承担其中最高25%的损失',
                '近期市场消息显示，AI初创企业Anthropic正在协商筹集约17亿美元的贷款用于采购英伟达芯片'
                    => '据路透社 (Reuters) 报道，Anthropic 正洽谈约 170 亿美元的融资，用于采购英伟达芯片，具体条款尚未确定',
                '17亿美元' => '170亿美元',
            ],
            'note' => '【更正】本文此前将 Anthropic 拟议融资金额误写为 17 亿美元，正确金额约为 170 亿美元（17 billion 美元）；该交易仍在洽谈中，尚未完成。已于 2026 年 12 月 23 日更正，感谢读者指正。',
        ],
    ];
}

function apply_content_corrections(): array
{
    if (!function_exists('pipeline_setting') || !function_exists('set_pipeline_setting')) {
        return [];
    }
    $done = json_decode((string) pipeline_setting('content_corrections', ''), true);
    $done = is_array($done) ? $done : [];
    $pending = array_diff_key(content_corrections(), array_flip($done));
    if (!$pending) {
        return [];
    }
    $pdo = db();
    if (!$pdo instanceof PDO) {
        return [];
    }
    $report = [];
    foreach ($pending as $id => $c) {
        try {
            $st = $pdo->prepare('SELECT id, title, dek, brief, why_it_matters, body, seo_description FROM articles WHERE slug = :s LIMIT 1');
            $st->execute(['s' => $c['slug']]);
            $a = $st->fetch();
            if (!$a) {
                $done[] = $id; // nothing to fix
                continue;
            }
            $fix = static function (?string $v) use ($c): ?string {
                if ($v === null) {
                    return null;
                }
                foreach ($c['replace'] as $from => $to) {
                    $v = (string) preg_replace('/(?<![\d.,])' . preg_quote($from, '/') . '/u', $to, $v);
                }
                return $v;
            };
            $body = (string) $a['body'];
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $decoded = array_map(static fn ($p) => is_string($p) ? $fix($p) : $p, $decoded);
                $decoded[] = $c['note'];
                $body = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $body = $fix($body) . "\n\n" . $c['note'];
            }
            $pdo->prepare('UPDATE articles SET title = :t, dek = :d, brief = :b, why_it_matters = :w, body = :body,
                    seo_description = :seo, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
                ->execute([
                    't' => $fix((string) $a['title']), 'd' => $fix((string) $a['dek']), 'b' => $fix((string) $a['brief']),
                    'w' => $fix((string) $a['why_it_matters']), 'body' => $body, 'seo' => $fix($a['seo_description']),
                    'id' => (int) $a['id'],
                ]);
            // Newsletter issues keep their own copy of each article's blurb.
            $rows = $pdo->prepare('SELECT issue_id, blurb FROM newsletter_issue_articles WHERE article_id = :a');
            $rows->execute(['a' => (int) $a['id']]);
            $upd = $pdo->prepare('UPDATE newsletter_issue_articles SET blurb = :b WHERE issue_id = :i AND article_id = :a');
            $issues = 0;
            $issueUpd = $pdo->prepare('SELECT subject, intro, outro FROM newsletter_issues WHERE id = :i');
            $issueSave = $pdo->prepare('UPDATE newsletter_issues SET subject = :s, intro = :n, outro = :o WHERE id = :i');
            foreach ($rows->fetchAll() ?: [] as $r) {
                $upd->execute(['b' => $fix((string) $r['blurb']), 'i' => (int) $r['issue_id'], 'a' => (int) $a['id']]);
                $issueUpd->execute(['i' => (int) $r['issue_id']]);
                if ($iss = $issueUpd->fetch()) {
                    $issueSave->execute(['s' => $fix((string) $iss['subject']), 'n' => $fix($iss['intro']), 'o' => $fix($iss['outro']), 'i' => (int) $r['issue_id']]);
                }
                $issues++;
            }
            $done[] = $id;
            $report[] = $id . ': article #' . (int) $a['id'] . ' + ' . $issues . ' newsletter issue(s)';
        } catch (Throwable $exception) {
            $report[] = $id . ': ERROR ' . $exception->getMessage();
        }
    }
    set_pipeline_setting('content_corrections', json_encode(array_values(array_unique($done))));
    return $report;
}
