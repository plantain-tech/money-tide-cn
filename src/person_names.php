<?php

declare(strict_types=1);

/**
 * 迈克尔·戴尔 → 迈克尔·戴尔 (Michael Dell): the English name next to a person's Chinese name.
 *
 * Runs as part of company_names(), so everything that is saved, scanned or undone there covers people too.
 * The English name comes from, in this order: the editor's own names, the checked list (person_list.php),
 * the article itself, or the article's original source, where the two spellings must sound alike.
 * The AI never supplies a name on its own. Not found = nothing is added, and the editor is told.
 */

// Chinese characters used to write foreign names, by the consonant they stand for.
const PERSON_SOUNDS = [
    'P' => '巴芭贝本比彼毕碧宾波伯博勃布鲍柏班邦保堡帕佩彭皮平珀普潘庞派培拜北彬泊朋蓬玻坡庇匹',
    'M' => '马玛麦迈曼梅美门蒙米密明莫默姆穆慕摩茂满缪玫芒弥',
    'F' => '法菲费芬弗福芙夫范凡方冯佛丰维瓦沃文威韦温伍华怀万旺魏薇翁武惠怀雯',
    'T' => '达戴丹道德登邓迪蒂丁东杜多顿特塔泰坦汤唐托陶图屯廷提田黛笛狄当敦铎腾滕代杰汀太苔帝迭涂',
    'N' => '纳娜乃南内尼妮宁努诺纽奈涅农拿',
    'L' => '拉莱兰朗劳勒雷蕾伦利莉莲林琳刘龙卢鲁露路罗洛吕里理丽列李尔儿黎立瑞荣若仁任让历连赖廉娄芮隆',
    'K' => '加盖甘冈高戈格葛贡古瓜圭卡凯坎考柯科克肯孔库夸奎昆基金吉康寇各丘迦姬阔',
    'S' => '吉杰詹朱珠乔琼贾京查恰彻茨策扎泽佐兹祖萨塞桑瑟森沙莎珊尚舍申圣史施舒斯丝司苏索孙夏谢辛欣西希席休奇齐切钱强约哲真芝曾赞茲肖香逊仙早松什绍珍茜琪撒山雪歇丘捷楚柴赛梭琴恰岑洁滋祺',
    'H' => '哈海汉豪赫亨胡霍侯希休惠怀黑洪荷汗',
    '' => '阿艾爱安昂奥欧埃伊以英因尤亚叶耶雅扬恩厄于由犹易乌翰罕娅严',
];
const PERSON_NASAL = '本宾班邦彭平潘庞彬曼门蒙明满芬范凡方冯丰文温万丹登邓丁东顿坦汤唐屯廷田敦当腾滕南宁农兰朗伦莲林琳龙仁任甘冈贡坎肯孔昆康詹琼京金桑森珊尚申圣孙欣辛钱强亨汉洪安昂英因扬恩真曾松逊仙朋蓬旺翁连珍山翰罕汀廉隆芒琴岑汗雯严';

/** The checked list plus the editor's names: ['zh' => name => [en, guard], 'pattern' => …, 'version' => …] */
function person_index(bool $fresh = false): array
{
    static $index = null;
    if ($index !== null && !$fresh) {
        return $index;
    }
    $zh = $learned = [];
    $raw = (string) require __DIR__ . '/person_list.php';
    $custom = person_custom_rows();
    foreach ($custom as $row) {
        $zh[$row['zh']] = ['en' => $row['en'], 'sure' => true, 'words' => '', 'not' => '', 'editor' => true];
    }
    foreach (person_learned() as $name => $en) {
        $learned[$name] = $en;
    }
    foreach (explode("\n", $raw) as $line) {
        [$en, $names] = array_pad(explode('|', $line, 2), 2, '');
        foreach (array_filter(explode(',', $names)) as $name) {
            // ?库克/苹果|iPhone/ = somebody else too, so the article must say who it is.
            [$plain, $words, $not] = array_pad(explode('/', ltrim($name, '?')), 3, '');
            $zh[$plain] ??= ['en' => $en, 'sure' => $name[0] !== '?', 'words' => $words, 'not' => $not];
        }
    }
    $names = array_map('strval', array_keys($zh));
    usort($names, static fn (string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
    $groups = [];
    foreach ($names as $name) {
        $groups[mb_substr($name, 0, 1, 'UTF-8')][] = preg_quote($name, '/');
    }
    return $index = ['zh' => $zh, 'learned' => array_diff_key($learned, $zh), 'pattern' => implode('|', array_map(static fn (array $g): string => implode('|', $g), $groups)),
        'version' => md5($raw . json_encode(array_map(static fn (array $r): array => [$r['zh'], $r['en']], $custom)) . 'p4')];
}

/** Names an editor added. */
function person_custom_rows(): array
{
    try {
        ensure_company_schema();
        return db() instanceof PDO ? db()->query("SELECT id, zh, en FROM person_names WHERE kind = 'editor' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $exception) {
        return [];
    }
}

/** Names whose English was found in an article's own source: 名·姓 => English. */
function person_learned(): array
{
    try {
        ensure_company_schema();
        return db() instanceof PDO ? db()->query("SELECT zh, en FROM person_names WHERE kind = 'source'")->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    } catch (Throwable $exception) {
        return [];
    }
}

/** Remember the names an article pairs with an English name that its source really has. */
function person_learn(string $about, string $source): void
{
    if ($source === '' || !db() instanceof PDO) {
        return;
    }
    foreach (person_full_names($about) as $name) {
        if (!isset(person_index()['zh'][$name]) && !isset(person_index()['learned'][$name])) {
            $en = person_lookup($name, $about, $source);
            if ($en !== '' && stripos($source, $en) !== false) {
                db()->prepare("INSERT INTO person_names (zh, en, kind) VALUES (?, ?, 'source') ON DUPLICATE KEY UPDATE en = IF(kind = 'missing', VALUES(en), en), kind = IF(kind = 'missing', 'source', kind)")->execute([$name, $en]);
            }
        }
    }
}

/** The original source text of the article being named, or '' when it is not known. */
function person_source(?string $text = null): string
{
    static $source = '';
    if ($text !== null) {
        $source = $text;
    }
    return $source;
}

/** @return list<string> one letter per consonant */
function person_sound_zh(string $name): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (PERSON_SOUNDS as $sound => $chars) {
            foreach (mb_str_split($chars, 1, 'UTF-8') as $c) {
                $map[$c] = ($map[$c] ?? '') . $sound;
            }
        }
        $map['·'] = '';
    }
    $out = [];
    foreach (mb_str_split($name, 1, 'UTF-8') as $c) {
        $sound = $map[$c] ?? '?';
        if ($sound !== '') {
            $out[] = $sound;
        }
        if (mb_strpos(PERSON_NASAL, $c, 0, 'UTF-8') !== false) {
            $out[] = 'N';
        }
    }
    return $out;
}

/** @return list<string> the sounds each consonant can have; lower case = may be silent */
function person_sound_en(string $word): array
{
    $word = strtr(mb_strtolower($word, 'UTF-8'), ['é' => 'e', 'è' => 'e', 'ö' => 'o', 'ü' => 'u', 'ä' => 'a', 'ß' => 's', 'ç' => 's', 'ñ' => 'n', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ø' => 'o', 'å' => 'a']);
    $word = (string) preg_replace('/([a-z])\1/', '$1', $word);
    preg_match_all('/sch|tch|sh|ch|ph|th|ck|gh|wh|[a-z]/', $word, $m);
    $sound = ['sch' => 'S', 'tch' => 'S', 'sh' => 'S', 'ch' => 'SK', 'ph' => 'F', 'th' => 'ST', 'ck' => 'K', 'gh' => 'k', 'wh' => 'FH', 'b' => 'P', 'p' => 'P', 'm' => 'M',
        'f' => 'F', 'v' => 'F', 'w' => $word !== '' && $word[0] === 'w' ? 'F' : 'f', 'd' => 'T', 't' => 'T', 'n' => 'N', 'l' => 'L', 'r' => 'l', 'g' => 'KS', 'k' => 'K', 'q' => 'K', 'c' => 'KS',
        'j' => 'S', 's' => 'S', 'x' => 'SK', 'z' => 'S', 'h' => $word !== '' && $word[0] === 'h' ? 'H' : 'h'];
    $out = [];
    foreach ($m[0] as $letter) {
        if (isset($sound[$letter])) {
            $out[] = $sound[$letter];
        }
    }
    return $out;
}

/** 0 to 1: how much a Chinese spelling sounds like an English word. */
function person_alike(string $zh, string $en): float
{
    $a = person_sound_zh($zh);
    $b = person_sound_en($en);
    if (!$a || !$b) {
        return !$a && !$b ? 1.0 : 0.0;
    }
    $row = array_fill(0, count($b) + 1, 0.0);
    foreach ($a as $x) {
        $last = $row;
        foreach ($b as $j => $y) {
            $same = strpbrk($x, strtoupper($y)) !== false;
            $row[$j + 1] = max($last[$j + 1], $row[$j], $last[$j] + ($same ? 1 : 0));
        }
    }
    $weight = array_sum(array_map(static fn (string $y): float => ctype_lower($y) ? 0.4 : 1.0, $b));
    return min(1.0, 2 * end($row) / (count($a) + max($weight, 0.4)));
}

/** A name starts with the same sound in both languages: 伯里 and Burry, not 伯里 and Curry. */
function person_starts(string $zh, string $en): float
{
    $a = person_sound_zh(mb_substr($zh, 0, 1, 'UTF-8'))[0] ?? '';
    $first = person_sound_en($en)[0] ?? '';
    $vowel = preg_match('/^[aeiouyéèöüäáíóøå]/iu', $en) === 1;
    if ($a === '' || $a === 'N' && mb_strpos(PERSON_SOUNDS[''], mb_substr($zh, 0, 1, 'UTF-8'), 0, 'UTF-8') !== false) {
        return $vowel || preg_match('/^(?:h|j|wr)/i', $en) === 1 ? 1.0 : 0.0;
    }
    return !$vowel && $first !== '' && strpbrk($a, strtoupper($first)) !== false ? 1.0 : 0.0;
}

/** Words that open a headline or name an institution, never a person. */
const PERSON_STOP = 'Janus|The|Then|This|That|These|Wall|Street|Journal|Reports?|Federal|Reserve|Interest|Cuts?|Rates?|Banks?|Stocks?|Shares|Markets?|Says|Said|Goldman|Sachs|Morgan|Stanley|Chase|Lynch|Fargo|Capital|Group|Partners|Research|Securities|Management|Investments?|Financial|Global|International|National|American|United|States|White|House|Supreme|Court|New|York|San|Los|Hong|Kong|South|North|East|West|Silicon|Valley|Big|Tech|Why|How|What|When|Where|Who|After|Before|With|From|Into|Over|And|But|For|Its|His|Her|Is|Are|Was|Will|Can|May|Could|Should|Inc|Corp|Ltd|Co|Company|Technologies|Systems|Energy|Motors?|Chief|Executive|Officer|President|Chair|Chairman|Secretary|Senator|Governor|Minister|Analysts?|Strategist|Economist|Founder|Investors?|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday|January|February|April|June|July|August|September|October|November|December';

/** People the source may be naming: runs of two or three capitalised words. */
function person_candidates(string $source): array
{
    static $cache = [];
    $key = md5($source);
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $word = "(?:[A-Z][a-zéèöüäñáíóøåç]+(?:[-’'][A-Z][a-zéèöüä]+)?|O[’'][A-Z][a-z]+|Mc[A-Z][a-z]+|Mac[A-Z][a-z]+|De[A-Z][a-z]+|[A-Z][a-z]+[A-Z][a-z]+|(?:[A-Z]\.){1,2})";
    $found = [];
    preg_match_all('/(?<![\w’\'-])(?=(' . $word . '(?: (?:de|van|von|der|la|bin|al|el|' . $word . ')){1,3}))/u', $source, $m);
    foreach ($m[1] as $run) {
        $words = explode(' ', $run);
        for ($n = 2; $n <= min(4, count($words)); $n++) {
            $last = $words[$n - 1];
            if (preg_match('/^[A-Z]/', $last) && !str_ends_with($last, '.') && !preg_match('/\b(?:' . PERSON_STOP . ')\b/', implode(' ', array_slice($words, 0, $n)))) {
                $found[implode(' ', array_slice($words, 0, $n))] = true;
            }
        }
    }
    $cache = [$key => array_map('strval', array_keys($found))];
    return $cache[$key];
}

/** The English name in the source that 迈克尔·伯里 stands for, or ''. Two that fit equally well = ''. */
function person_match(string $zh, string $source): string
{
    $parts = explode('·', $zh);
    if (count($parts) < 2 || $source === '') {
        return '';
    }
    $best = ['', 0.0];
    $second = 0.0;
    foreach (person_candidates($source) as $en) {
        $words = explode(' ', $en);
        if (in_array(0.0, [person_starts($parts[0], $words[0]), person_starts((string) end($parts), (string) end($words))], true)) {
            continue;
        }
        $first = person_alike($parts[0], $words[0]);
        $last = person_alike((string) end($parts), (string) end($words));
        if ($first < 0.65 || $last < 0.78) {
            continue;
        }
        $score = ($first + 1.4 * $last) / 2.4 - 0.04 * abs(count($words) - count($parts));
        if ($score > $best[1]) {
            $second = $best[0] !== '' && !person_same($best[0], $en) ? max($second, $best[1]) : $second;
            $best = [$en, $score];
        } elseif (!person_same($best[0], $en)) {
            $second = max($second, $score);
        }
    }
    return $best[1] >= 0.82 && $best[1] - $second >= 0.08 ? $best[0] : '';
}

/** Michael Burry, Michael J. Burry and Burry are one person. */
function person_same(string $a, string $b): bool
{
    $a = explode(' ', mb_strtolower(str_replace(['.', '’'], ['', "'"], $a), 'UTF-8'));
    $b = explode(' ', mb_strtolower(str_replace(['.', '’'], ['', "'"], $b), 'UTF-8'));
    if (end($a) !== end($b)) {
        return false;
    }
    return count($a) === 1 || count($b) === 1 || $a[0][0] === $b[0][0];
}

/** The few characters before a byte position. */
function person_before(string $text, int $at): string
{
    $from = max(0, $at - 30);
    while ($from > 0 && (ord($text[$from]) & 0xC0) === 0x80) {
        $from--;
    }
    return substr($text, $from, $at - $from);
}

/** Every 名·姓 in a text that is a person, not 伯克希尔·哈撒韦 or a list like 英伟达·博通. */
function person_full_names(string $text): array
{
    $names = [];
    preg_match_all('/' . person_full_pattern() . '/u', $text, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[0] as [$run, $at]) {
        $name = person_trim($run, person_before($text, (int) $at));
        if (person_is_full($name)) {
            $names[$name] = true;
        }
    }
    return array_map('strval', array_keys($names));
}

/** Firms and others written like a person. */
const PERSON_NOT = ['雷蒙德·詹姆斯', '派珀·桑德勒', '哈格里夫斯·兰斯多恩', '富兰克林·邓普顿', '伯克希尔·哈撒韦', '埃奎蒂·阿莫尔', '杰克·丹尼', '哈利·波特', '亚伯拉罕·林肯'];

function person_full_pattern(): string
{
    static $pattern = null;
    if ($pattern === null) {
        $set = '[' . implode('', PERSON_SOUNDS) . ']';
        $pattern = "{$set}{1,8}(?:·{$set}{1,9}){1,4}";
    }
    return $pattern;
}

/**
 * Where the name starts and ends in a run of such characters: 理|迈克尔·伯里|因 → 迈克尔·伯里.
 * $left is the text before the run. A known name inside the run wins.
 */
function person_trim(string $run, string $left = ''): string
{
    $index = person_index();
    $length = mb_strlen($run, 'UTF-8');
    $dot = mb_strpos($run, '·', 0, 'UTF-8');
    $lastDot = mb_strrpos($run, '·', 0, 'UTF-8');
    for ($from = 0; $from < $dot; $from++) {
        for ($to = $length; $to > $lastDot + 1; $to--) {
            $part = mb_substr($run, $from, $to - $from, 'UTF-8');
            if (isset($index['zh'][$part]) || isset($index['learned'][$part])) {
                return $part;
            }
        }
    }
    // Ends of everyday words written with the same characters: 总理, 主席, 富翁, 透露, 部门.
    if (!str_starts_with($run, '理查') && preg_match('/(?:[总经代管]理|[主首]席|富[翁豪]|[透披]露|面孔|[部热]门|[时现新前继上首主历候卸]任|[至对基由终]于|(?<![\x{4e00}-\x{9fff}])[由当以让于]|[，。、：；“”和与及]\s?[由当以让于])$/u', mb_substr($left, -1, 1, 'UTF-8') . mb_substr($run, 0, 1, 'UTF-8')) && $dot > 1) {
        $run = mb_substr($run, 1, null, 'UTF-8');
    } elseif ($dot > 2 && preg_match('/^(?:基于|由于|对于|关于|终于)/u', $run)) {
        $run = mb_substr($run, 2, null, 'UTF-8');
    }
    $parts = explode('·', $run);
    $last = count($parts) - 1;
    $parts[$last] = (string) preg_replace('/^(.+?)(?:' . PERSON_CUT . ').*$/u', '$1', $parts[$last]);
    return implode('·', $parts);
}

/** Words that can follow a name, written with the same characters. */
const PERSON_CUT = '因[特英美其对为涉未]|因$|提[出议醒前高供名到交及]|提$|以[及来其]|以$|于[周本近上当今]|于$|当[时天选前日]|当$|加[大码速仓息入强]|任[命职内期]|让|若|真正|早[期前在些]|强[调烈]|基[金于]|安排|约[为有]|约$|尤其|伯克希|特别|特斯拉|本[人周月次]|本$|维持|威胁|普遍|英伟|英国|亚马|京东|比特|高[盛调度层管]|高$|麦当|贝莱|明[确年示]|明$|密切|吉利|史[上无]|瑞[银士]|马上|马斯|华[尔为盛]|德[国意]|欧[洲盟]|美[国元股联]|法[国院官]|西[方部]|东[京方]|什么|曾$|代$';

function person_is_full(string $name): bool
{
    if ($name === '' || !str_contains($name, '·')) {
        return false;
    }
    $companies = company_index()['zh'];
    static $firms = null;
    $firms ??= array_merge(PERSON_NOT, array_filter(array_map('strval', array_keys($companies)), static fn (string $c): bool => str_contains($c, '·')));
    foreach ($firms as $firm) {
        if (str_contains($name, $firm)) {
            return false; // 伯克希尔·哈撒韦 with a stray character is still the firm
        }
    }
    $parts = explode('·', $name);
    return !isset($companies[$name]) && !(isset($companies[$parts[0]]) && isset($companies[end($parts)]));
}

/** English name for a Chinese one in this article, or ''. */
function person_lookup(string $name, string $about, string $source): string
{
    $index = person_index();
    if (isset($index['zh'][$name]) && str_contains($name, '·')) {
        return $index['zh'][$name]['en'];
    }
    // The article itself already says it somewhere.
    if (str_contains($name, '·') && preg_match('/' . preg_quote($name, '/') . '\s?[（(]([A-Z][^()（）\n,，;；]{2,40})[)）]/u', $about, $m) && person_looks($m[1])) {
        return trim($m[1]);
    }
    return $index['learned'][$name] ?? person_match($name, $source);
}

/** Does this text in brackets look like a person's name? */
function person_looks(string $en): bool
{
    return preg_match("/^(?:[A-Z][\w.’'\x{00c0}-\x{017f}-]*|de|van|von|der|la|bin|al|el|da|di)(?: (?:[A-Z][\w.’'\x{00c0}-\x{017f}-]*|de|van|von|der|la|bin|al|el|da|di)){1,4}$/u", trim($en)) === 1
        && !preg_match('/\b(?:Inc|Corp|Ltd|LLC|Group|Holdings|Bank|Capital|Partners|Fund|Foundation|Technologies|Institute|University)\b/', $en);
}

/** Add English names to the people in one text. Headlines stay short: people have no code to show there. */
function person_names(string $text, bool $head, array &$seen): string
{
    $text = strtr($text, ['弗urman' => '弗曼', '詹姆斯·亨德森 (Janus Henderson)' => '骏利亨德森 (Janus Henderson)']); // half-translated once: Jason Furman; a fund firm once written as a person
    if ($head || $text === '') {
        return $text;
    }
    $about = company_about() !== '' ? company_about() : $text;
    $source = person_source();
    $index = person_index();
    $companies = company_index()['zh'];
    static $short = ['', []];
    // 伯里 on its own is 迈克尔·伯里 when the same article names him in full.
    $key = md5($about . $source);
    if ($short[0] !== $key) {
        $alias = [];
        foreach (person_full_names($about) as $full) {
            $parts = explode('·', $full);
            $last = (string) end($parts);
            $en = person_lookup($full, $about, $source);
            if ($en !== '' && mb_strlen($last, 'UTF-8') > 1 && !isset($companies[$last])) {
                $alias[$last] = isset($alias[$last]) && !person_same($alias[$last], $en) ? '' : $en; // two people with one surname: neither
            }
        }
        $short = [$key, array_filter($alias)];
    }
    $alias = $short[1];
    uksort($alias, static fn (string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
    $single = implode('|', array_filter([implode('|', array_map(static fn ($n): string => preg_quote((string) $n, '/'), array_keys($alias))), $index['pattern']]));
    $pattern = '/(?<skip>https?:\/\/[^\s）)]+|【你[^】]*】)'
        . '|(?<full>' . person_full_pattern() . ')(?<gap>\s?)(?<note>[（(][^()（）\n]{1,60}[)）])?'
        . '|(?<paren>[（(][^()（）\n]*[)）])'
        . '|(?<name>' . $single . ')(?!·)(?<title>总统|主席|先生|女士|总理|首相)?(?<ngap>\s?)(?<nnote>[（(][^()（）\n]{1,60}[)）])?/u';
    $new = preg_replace_callback($pattern, static function (array $m) use ($index, $alias, $about, $source, $companies, $text, &$seen): string {
        $at = (int) $m[0][1];
        $m = array_map(static fn (array $g): string => (string) $g[0], $m);
        $before = $after = '';
        if (($m['full'] ?? '') !== '') {
            $name = person_trim($m['full'], person_before($text, $at));
            if (!person_is_full($name)) {
                return $m[0];
            }
            [$before, $after] = [(string) strstr($m['full'], $name, true), substr((string) strstr($m['full'], $name), strlen($name))];
            $en = person_lookup($name, $about, $source);
            [$gap, $note] = [$m['gap'] ?? '', $m['note'] ?? ''];
            if ($after !== '') {
                [$after, $gap, $note] = [$after . $gap . $note, '', ''];
            }
        } elseif (($m['name'] ?? '') !== '') {
            $name = $m['name'];
            $left = person_before($text, $at);
            $right = mb_scrub(substr($text, $at + strlen($name), 60), 'UTF-8');
            [$gap, $note] = [$m['ngap'] ?? '', $m['nnote'] ?? ''];
            $known = $index['zh'][$name] ?? null;
            if (!person_meant($name, $left, $right) || (($known['not'] ?? '') !== '' && preg_match('/^[' . $known['not'] . ']/u', $right))) {
                return $m[0];
            }
            $en = $alias[$name] ?? '';
            if ($en === '' && $known !== null && ($known['sure'] || person_confirmed($known, $about, $source))) {
                $en = $known['en'];
            }
        } else {
            return $m[0];
        }
        $inner = trim((string) preg_replace('/^[（(]|[)）]$/u', '', $note));
        if ($en === '') {
            return $m[0];
        }
        $name .= ($m['full'] ?? '') === '' ? ($m['title'] ?? '') : ''; // 特朗普总统 (Donald Trump)
        $id = 'p:' . mb_strtolower($en, 'UTF-8');
        if (isset($seen[$id])) {
            return $m[0];
        }
        if ($inner !== '' && preg_match('/^[A-Za-z]/', $inner)) {
            // (Burry) or a slip like (Michael Bury) becomes the full, right name. Anything else in brackets is left alone.
            $words = explode(' ', $en);
            $close = person_same($inner, $en) || levenshtein(strtolower($inner), strtolower($en)) <= 2
                || in_array(strtolower($inner), array_map('strtolower', $words), true) || levenshtein(strtolower($inner), strtolower((string) end($words))) <= 1;
            if (!$close && ($index['zh'][$name]['editor'] ?? false) && person_looks($inner)) {
                $seen[$id] = true; // the editor's own name for this person replaces another one
                return $before . $name . ' (' . $en . ')' . $after;
            }
            if ($close) {
                $seen[$id] = true;
                $keep = count(explode(' ', $inner)) > 1 && person_same($inner, $en);
                return $keep ? $m[0] : $before . $name . ' (' . $en . ')' . $after;
            }
            return $m[0];
        }
        $seen[$id] = true;
        return $before . $name . ' (' . $en . ')' . ($note !== '' ? $note : "\x01" . $gap) . $after;
    }, $text, -1, $count, PREG_OFFSET_CAPTURE);
    return is_string($new) ? (string) preg_replace(['/\x01\s?(?=[\x{4e00}-\x{9fff}A-Za-z0-9])/u', '/\x01/'], [' ', ''], $new) : $text;
}

/** 特朗普政府, 巴菲特指标, 沃什本人: is this about the person? */
function person_meant(string $name, string $left, string $right): bool
{
    if (str_ends_with($left, '·')) {
        return false; // somebody else with this surname
    }
    // 莫迪 in 阿莫迪, 蒂尔 in 帕兰蒂尔, 伯里 in 伯里安
    static $set = null;
    $set ??= '[' . implode('', PERSON_SOUNDS) . ']';
    if (preg_match('/' . $set . '$/u', $left) && !preg_match('/(?:[总经代管]理|[主首]席|富[翁豪]|[透披]露|[部热]门|[因由当以让于任早]|[英美法德]国|特斯拉|微软|高盛|伯克希尔|哈撒韦)$/u', $left)) {
        return false;
    }
    if (preg_match('/^' . $set . '/u', $right) && !preg_match('/^(?:' . str_replace('$', '', PERSON_CUT) . ')/u', $right)) {
        return false;
    }
    return !preg_match('/^(?:政府|媒体|集团|家族|账户|大厦|关税|税改|法案|时代|概念|交易|效应|指标|指数|主义|大学|奖|基金会|公司|定律|规则|学院|中心|酒店|航空|号|市|州|省|镇|县|街|山|河|湖|港|岛)/u', $right);
}

/** For names that are also somebody else's: the article or its source has to say who it is. */
function person_confirmed(array $known, string $about, string $source): bool
{
    if (stripos($source, $known['en']) !== false || stripos($about, $known['en']) !== false) {
        return true;
    }
    $words = explode(' ', $known['en']);
    return $known['words'] !== '' && preg_match('/' . $known['words'] . '/u', $about) === 1
        && ($source === '' || stripos($source, (string) end($words)) !== false);
}

/** People in an article without an English name, and English names the source does not have. */
function person_gaps(array $payload, string $source): array
{
    $missing = $unsure = $check = [];
    $fields = ['dek', 'brief', 'why_it_matters', 'body'];
    $about = implode("\n", array_map(static fn (string $f): string => function_exists('draft_field_text') ? draft_field_text($payload, $f) : (string) ($payload[$f] ?? ''), $fields));
    foreach (person_full_names($about) as $name) {
        if (preg_match('/' . preg_quote($name, '/') . '\s?[（(]([A-Z][^()（）\n]{2,40})[)）]/u', $about, $m)) {
            $words = explode(' ', trim($m[1]));
            $listed = isset(person_index()['zh'][$name]);
            if (!$listed && $source !== '' && stripos($source, (string) end($words)) === false) {
                $unsure[$name] = trim($m[1]);
            } elseif (!$listed && $source !== '') {
                $check[$name] = trim($m[1]);
            }
        } elseif (person_lookup($name, $about, $source) === '') {
            $missing[] = $name;
        }
    }
    return ['missing' => $missing, 'unsure' => $unsure, 'check' => $check];
}

/** Keep a list of people still without an English name, for the editor. */
function person_note_gaps(array $row, int $articleId, string $source): void
{
    $row = array_map(static fn ($v) => is_string($v) ? strtr($v, ['弗urman' => '弗曼']) : $v, $row);
    $row['body'] = implode("\n", array_filter((array) (json_decode((string) ($row['body'] ?? ''), true) ?: [(string) ($row['body'] ?? '')]), 'is_string'));
    person_learn(implode("\n", array_intersect_key($row, ['dek' => 1, 'brief' => 1, 'why_it_matters' => 1, 'body' => 1])), $source);
    foreach (person_gaps($row, $source)['missing'] as $name) {
        db()->prepare("INSERT IGNORE INTO person_names (zh, kind, article_id) VALUES (?, 'missing', ?)")->execute([$name, $articleId]);
    }
}

/** article or draft ids => source headlines, summaries and links. News items are kept for 30 days; links stay. */
function person_sources(string $table, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !in_array($table, ['articles', 'ai_drafts'], true) || !db() instanceof PDO) {
        return [];
    }
    $key = $table === 'articles' ? 'article_id' : 'id';
    $links = [];
    try {
        foreach (db()->query("SELECT {$key} AS k, source_links FROM ai_drafts WHERE {$key} IN (" . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $links[(int) $row['k']] = array_merge($links[(int) $row['k']] ?? [], json_decode((string) $row['source_links'], true) ?: []);
        }
    } catch (Throwable $exception) {
        return [];
    }
    return person_link_sources($links);
}

/** id => links to id => source text */
function person_link_sources(array $links): array
{
    $items = $texts = [];
    $hash = static fn (string $url): string => function_exists('news_url_hash') ? news_url_hash($url) : sha1($url);
    $links = array_map(static fn ($urls): array => array_values(array_filter((array) $urls, 'is_string')), $links);
    foreach (array_chunk(array_values(array_unique(array_map($hash, array_merge([], ...array_values($links))))), 200) as $chunk) {
        try {
            $st = db()->prepare('SELECT url_hash, title, summary FROM news_items WHERE url_hash IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
            $st->execute($chunk);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $items[$item['url_hash']] = html_entity_decode($item['title'] . ".\n" . $item['summary'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        } catch (Throwable $exception) {
        }
    }
    foreach ($links as $id => $urls) {
        $texts[$id] = trim(implode("\n", array_map(static fn (string $url): string => ($items[$hash($url)] ?? '') . "\n" . person_link_words($url), $urls)));
    }
    return $texts;
}

/** …/michael-burry-warns-on-nvidia.html → Michael Burry Warns On Nvidia */
function person_link_words(string $url): string
{
    $words = [];
    foreach (explode('/', (string) parse_url($url, PHP_URL_PATH)) as $part) {
        if (substr_count($part, '-') >= 2) {
            $words[] = ucwords((string) preg_replace('/\b[a-z0-9]*\d[a-z0-9]*\b|\.\w+$/', '', str_replace('-', ' ', strtolower($part))));
        }
    }
    return implode("\n", $words);
}

/** Before older content is looked at again: the open list starts fresh, and after a change to the character table so do learned names. */
function person_scan_starts(): void
{
    db()->exec("DELETE FROM person_names WHERE kind = 'missing'");
    $table = md5(implode('', PERSON_SOUNDS) . PERSON_CUT);
    if (pipeline_setting('person_table', '') !== $table) {
        db()->exec("DELETE FROM person_names WHERE kind = 'source'");
        set_pipeline_setting('person_table', $table);
        person_index(true);
    }
}

/** For the admin page: names without English, and names learned from a source. */
function person_rows(string $kind): array
{
    ensure_company_schema();
    $st = db()->prepare('SELECT id, zh, en, article_id FROM person_names WHERE kind = ? ORDER BY id DESC LIMIT 60');
    $st->execute([$kind]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** '' when saved, else what is wrong. */
function person_add(string $zh, string $en): string
{
    $zh = str_replace(['•', '・', '‧', '.'], '·', trim($zh));
    $en = trim((string) preg_replace('/\s+/', ' ', $en));
    if (!preg_match('/^[\x{4e00}-\x{9fff}]{1,8}(?:·[\x{4e00}-\x{9fff}]{1,8}){0,3}$/u', $zh) || mb_strlen($zh, 'UTF-8') < 2) {
        return '请填写中文人名，例如 迈克尔·戴尔。';
    }
    if (!person_looks($en)) {
        return '请填写完整的英文姓名，例如 Michael Dell。';
    }
    if (isset(company_index()['zh'][$zh])) {
        return '「' . $zh . '」是名单里的一家公司。请填写这个人的全名。';
    }
    ensure_company_schema();
    db()->prepare("INSERT INTO person_names (zh, en, kind) VALUES (?, ?, 'editor') ON DUPLICATE KEY UPDATE en = VALUES(en), kind = 'editor'")->execute([$zh, $en]);
    person_index(true);
    company_index(true);
    return '';
}
