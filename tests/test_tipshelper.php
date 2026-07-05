<?php

/**
 * Standalone test harness for TipsHelper (Phase 3 data layer).
 * Stubs the Joomla classes the helper uses, then exercises the public API
 * (getLayoutVariables) against crafted data files in a temp site root.
 * Run with: php tests/test_tipshelper.php. No Joomla installation is needed.
 */

namespace Joomla\CMS\Log {
    class Log
    {
        public const ALL = 0;
        public const ERROR = 1;
        public const WARNING = 2;

        public static array $entries = [];

        public static function addLogger(array $options, int $priorities = self::ALL, array $categories = []): void
        {
        }

        public static function add(string $message, int $priority = self::WARNING, string $category = ''): void
        {
            self::$entries[] = $message;
        }
    }
}

namespace Joomla\CMS {
    class Factory
    {
        public static object $app;

        public static function getApplication(): object
        {
            return self::$app;
        }
    }
}

namespace Joomla\Registry {
    class Registry
    {
        public function __construct(private array $data = [])
        {
        }

        public function get(string $key, $default = null)
        {
            return $this->data[$key] ?? $default;
        }
    }
}

namespace {

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Registry\Registry;

error_reporting(E_ALL);

$siteRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mod_ystipoftheday_tests' . DIRECTORY_SEPARATOR . 'site';
@mkdir($siteRoot . '/media/mod_ystipoftheday/data', 0777, true);

define('_JEXEC', 1);
define('JPATH_ROOT', $siteRoot);

Factory::$app = new class {
    public function get(string $key, $default = null)
    {
        return $key === 'offset' ? 'Europe/Dublin' : $default;
    }
};

require dirname(__DIR__) . '/src/Helper/TipsHelper.php';

use Joomla\Module\Ystipoftheday\Site\Helper\TipsHelper;

const DEFAULT_COLOR = ['#FFFFFF', '#0b4f6c', '#14789f', '#1d94b8'];

$failures = 0;
$checks = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $checks;
    $checks++;
    if (!$ok) {
        $failures++;
        echo "FAIL: $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    } else {
        echo "ok:   $name\n";
    }
}

function run(array $params = []): array
{
    Log::$entries = [];
    $helper = new TipsHelper();
    $module = new stdClass();
    $module->id = 152;

    return $helper->getLayoutVariables(new Registry($params), $module);
}

function writeData(string $siteRoot, $data, string $rel = 'media/mod_ystipoftheday/data/tips.json'): string
{
    $path = $siteRoot . '/' . $rel;
    file_put_contents($path, is_string($data) ? $data : json_encode($data));
    clearstatcache();

    return $path;
}

$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Dublin'));
$yesterday = $now->modify('-1 day')->format('Y-m-d H:i:s');
$tomorrow = $now->modify('+1 day')->format('Y-m-d H:i:s');

// --- 1. Missing file: silent empty state -----------------------------------
@unlink($siteRoot . '/media/mod_ystipoftheday/data/tips.json');
clearstatcache();
$r = run();
check('missing file -> empty tips', $r['tips'] === []);
check('missing file -> empty fp/listFp', $r['options']['fp'] === '' && $r['options']['listFp'] === '');
check('missing file -> no log entries', Log::$entries === [], implode(' | ', Log::$entries));
check('missing file -> period still computed', preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['options']['period']) === 1);

// --- 2. Malformed JSON: logged, empty ---------------------------------------
writeData($siteRoot, '{"categories": [');
$r = run();
check('malformed JSON -> empty tips', $r['tips'] === []);
check('malformed JSON -> logged', count(Log::$entries) === 1, implode(' | ', Log::$entries));

// --- 3. Wrong root shape -----------------------------------------------------
writeData($siteRoot, '["not an object"]');
$r = run();
check('wrong root shape -> empty + logged', $r['tips'] === [] && count(Log::$entries) === 1);

// --- 4. BOM tolerated --------------------------------------------------------
writeData($siteRoot, "\xEF\xBB\xBF" . json_encode(['categories' => [['priority' => 0, 'tips' => ['BOM tip']]]]));
$r = run();
check('BOM tolerated', count($r['tips']) === 1 && $r['tips'][0]['html'] === 'BOM tip', json_encode($r['tips']));
check('BOM file -> no logs', Log::$entries === []);

// --- 5. Ordering: priority asc, file order within ---------------------------
writeData($siteRoot, ['categories' => [
    ['priority' => 2, 'tips' => ['C1', 'C2']],
    ['priority' => 0, 'tips' => ['A']],
    ['priority' => 2, 'tips' => ['D']],
    ['priority' => 1, 'tips' => ['B']],
]]);
$r = run();
check('priority order + stable file order', array_column($r['tips'], 'html') === ['A', 'B', 'C1', 'C2', 'D'], json_encode(array_column($r['tips'], 'html')));

// --- 6. Hidden priority -1 and windows --------------------------------------
writeData($siteRoot, ['categories' => [
    ['priority' => -1, 'tips' => ['hidden']],
    ['priority' => 0, 'tips' => ['windowed out'], 'from' => '2026-07-01 00:00:00', 'to' => '2026-07-01 23:59:59'],
    ['priority' => 0, 'tips' => ['open from'], 'from' => $yesterday],
    ['priority' => 0, 'tips' => ['open to'], 'to' => $tomorrow],
    ['priority' => 0, 'tips' => ['future'], 'from' => $tomorrow],
    ['priority' => 0, 'tips' => ['expired'], 'to' => $yesterday],
]]);
$r = run();
check('visibility filtering', array_column($r['tips'], 'html') === ['open from', 'open to'], json_encode(array_column($r['tips'], 'html')));
check('hidden/windowed produce no logs', Log::$entries === [], implode(' | ', Log::$entries));

// --- 7. Validation: bad priority, bad tips, bad dates ------------------------
writeData($siteRoot, '{"categories": ['
    . '{"priority": "1", "tips": ["string priority"]},'
    . '{"priority": 1.0, "tips": ["float priority"]},'
    . json_encode(['tips' => ['no priority']]) . ','
    . implode(',', array_map('json_encode', [
    ['priority' => 0, 'tips' => []],
    ['priority' => 0, 'tips' => ['ok', '', 42, '   ']],
    ['priority' => 0, 'tips' => ['bad date'], 'from' => '2026-13-01 00:00:00'],
    ['priority' => 0, 'tips' => ['bad date 2'], 'to' => '01/07/2026'],
    ['priority' => 0, 'tips' => ['bad date 3'], 'from' => 20260701],
    'not a category',
])) . ']}');
$r = run();
check('validation skips', array_column($r['tips'], 'html') === ['ok'], json_encode(array_column($r['tips'], 'html')));
check('validation logged (11 messages)', count(Log::$entries) === 11, count(Log::$entries) . ': ' . implode(' | ', Log::$entries));

// --- 8. Color validation -----------------------------------------------------
writeData($siteRoot, ['categories' => [
    ['priority' => 0, 'tips' => ['good color'], 'color' => ['#FFE066', '#7A0C0C', '#B3200E', '#D95F02']],
    ['priority' => 1, 'tips' => ['short hex'], 'color' => ['#FFF', '#000', '#abc', '#123']],
    ['priority' => 2, 'tips' => ['three entries'], 'color' => ['#FFF', '#000', '#abc']],
    ['priority' => 3, 'tips' => ['bad hex'], 'color' => ['#GGG', '#000', '#abc', '#123']],
    ['priority' => 4, 'tips' => ['css injection'], 'color' => ['red;} body{display:none', '#000', '#abc', '#123']],
    ['priority' => 5, 'tips' => ['not array'], 'color' => 'teal'],
    ['priority' => 6, 'tips' => ['no color']],
]]);
$r = run();
check('valid 6-hex color kept', $r['tips'][0]['color'] === ['#FFE066', '#7A0C0C', '#B3200E', '#D95F02']);
check('valid 3-hex color kept', $r['tips'][1]['color'] === ['#FFF', '#000', '#abc', '#123']);
check('3-entry color discarded -> default', $r['tips'][2]['color'] === DEFAULT_COLOR);
check('bad hex discarded -> default', $r['tips'][3]['color'] === DEFAULT_COLOR);
check('css injection discarded -> default', $r['tips'][4]['color'] === DEFAULT_COLOR);
check('non-array color discarded -> default', $r['tips'][5]['color'] === DEFAULT_COLOR);
check('absent color -> default materialized', $r['tips'][6]['color'] === DEFAULT_COLOR);
check('color problems logged (4)', count(Log::$entries) === 4, count(Log::$entries) . ': ' . implode(' | ', Log::$entries));
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['x'], 'color' => DEFAULT_COLOR]]]);
$r = run();
$explicitDefaultListFp = $r['options']['listFp'];
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['x']]]]);
$r = run();
check('explicit default color == absent color listFp', $r['options']['listFp'] === $explicitDefaultListFp);

// --- 9. Sanitization ---------------------------------------------------------
$cases = [
    // [input, expected, name]
    ['Plain tip', 'Plain tip', 'plain text unchanged'],
    ['Fish & chips <b>bold</b>', 'Fish &amp; chips bold', 'ampersand escaped, b stripped'],
    ['Read the <a href="/documents/x">guide</a>.', 'Read the <a href="/documents/x">guide</a>.', 'internal link kept'],
    ['<a href="/x" title="Guide">g</a>', '<a href="/x" title="Guide">g</a>', 'title kept'],
    ['<a href="/x" target="_blank" class="c" onclick="evil()" style="color:red" data-x="1">g</a>', '<a href="/x">g</a>', 'disallowed attributes stripped'],
    ['<a href="javascript:alert(1)">g</a>', 'g', 'javascript: href stripped'],
    ['<a href="https://evil.com/">g</a>', 'g', 'external absolute stripped'],
    ['<a href="//evil.com/">g</a>', 'g', 'protocol-relative stripped'],
    ['<a href="/\\evil.com/">g</a>', 'g', 'backslash protocol-relative stripped'],
    ['<a href="relative/path">g</a>', 'g', 'non-rooted relative stripped'],
    ['<a>no href</a>', 'no href', 'missing href stripped'],
    ['<script>alert(1)</script>Tip', 'alert(1)Tip', 'script tag stripped, text kept'],
    ['<img src=x onerror=alert(1)>Tip', 'Tip', 'img stripped'],
    ['<b><a href="/x">nested ok</a></b>', '<a href="/x">nested ok</a>', 'valid link inside stripped tag kept'],
    ['<a href="/x"><b>inner</b> text</a>', '<a href="/x">inner text</a>', 'markup inside link stripped to text'],
    ['5 < 6 knots', '5 &lt; 6 knots', 'stray lt escaped'],
    ['<a href="/x?a=1&b=2">q</a>', '<a href="/x?a=1&amp;b=2">q</a>', 'query string amp escaped'],
    ['<a href="/x&quot;onmouseover=&quot;evil()">g</a>', '<a href="/x&quot;onmouseover=&quot;evil()">g</a>', 'entity-encoded quote stays escaped in attribute'],
];
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => array_column($cases, 0)]]]);
$r = run();
foreach ($cases as $i => [$input, $expected, $name]) {
    check("sanitize: $name", ($r['tips'][$i]['html'] ?? '(missing)') === $expected, json_encode($r['tips'][$i]['html'] ?? '(missing)'));
}

// --- 10. Tip emptied by sanitization is skipped ------------------------------
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['<img src=x>', 'real tip']]]]);
$r = run();
check('emptied tip skipped, logged', array_column($r['tips'], 'html') === ['real tip'] && count(Log::$entries) === 1);

// --- 11. Fingerprints and options payload ------------------------------------
$path = writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['fp tip']]]]);
$r = run(['cadence' => 'weekly', 'auto_expand' => 0]);
$expectedFp = filemtime($path) . '-' . filesize($path);
check('fp = mtime-size', $r['options']['fp'] === $expectedFp, $r['options']['fp'] . ' vs ' . $expectedFp);
check('listFp non-empty 16 hex', preg_match('/^[0-9a-f]{16}$/', $r['options']['listFp']) === 1, $r['options']['listFp']);
check('weekly period format', preg_match('/^\d{4}-W\d{2}$/', $r['options']['period']) === 1, $r['options']['period']);
check('options: moduleId/cadence/autoExpand', $r['options']['moduleId'] === 152 && $r['options']['cadence'] === 'weekly' && $r['options']['autoExpand'] === false);
check('options: tips embedded', $r['options']['tips'] === $r['tips']);
$listFp1 = $r['options']['listFp'];

// listFp changes when the visible list content changes
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['fp tip CHANGED']]]]);
$r = run(['cadence' => 'weekly']);
check('listFp changes with content', $r['options']['listFp'] !== $listFp1);

// listFp changes when only the color changes
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['fp tip'], 'color' => ['#FFF', '#000', '#abc', '#123']]]]);
$r = run(['cadence' => 'weekly']);
check('listFp changes with color', $r['options']['listFp'] !== $listFp1);

// invalid cadence falls back to daily
$r = run(['cadence' => 'monthly']);
check('invalid cadence -> daily', $r['options']['cadence'] === 'daily' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['options']['period']) === 1);

// daily period matches Europe/Dublin today
$r = run();
check('daily period = site-tz today', $r['options']['period'] === $now->format('Y-m-d'), $r['options']['period']);

// --- 12. All categories invisible -> empty list, fp still set ----------------
writeData($siteRoot, ['categories' => [['priority' => -1, 'tips' => ['hidden']]]]);
$r = run();
check('all hidden -> empty tips, fp set, listFp empty', $r['tips'] === [] && $r['options']['fp'] !== '' && $r['options']['listFp'] === '');

// --- 13. Path traversal ------------------------------------------------------
file_put_contents(dirname($siteRoot) . '/outside.json', json_encode(['categories' => [['priority' => 0, 'tips' => ['outside tip']]]]));
$r = run(['data_file' => '../outside.json']);
check('traversal outside root refused + logged', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));

$r = run(['data_file' => '']);
check('empty path -> silent nothing', $r['tips'] === [] && Log::$entries === []);

// --- 14. UTF-8 content survives ----------------------------------------------
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['Curragh — currach — báidín ⛵']]]]);
$r = run();
check('utf-8 preserved', $r['tips'][0]['html'] === 'Curragh — currach — báidín ⛵', json_encode($r['tips'][0]['html']));

// UTF-8 with markup goes through the DOM path
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['Báidín <a href="/x">Fheilimí</a> ⛵']]]]);
$r = run();
check('utf-8 preserved through DOM path', $r['tips'][0]['html'] === 'Báidín <a href="/x">Fheilimí</a> ⛵', json_encode($r['tips'][0]['html']));

// --- 16. Oversized data file refused (code review p7 v1) ---------------------
$bigTips = [];
for ($i = 0; $i < 20000; $i++) {
    $bigTips[] = 'padding tip number ' . $i . ' with some text to grow the file';
}
$bigPath = writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => $bigTips]]]);
check('oversized file is >512KB', filesize($bigPath) > 512 * 1024, (string) filesize($bigPath));
$r = run();
check('oversized file -> empty + logged', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));
check('oversized file log mentions limit', str_contains(Log::$entries[0] ?? '', 'limit'), Log::$entries[0] ?? '');

// a file just under the limit still loads
writeData($siteRoot, ['categories' => [['priority' => 0, 'tips' => ['small ok']]]]);
$r = run();
check('small file still loads', array_column($r['tips'], 'html') === ['small ok']);

// --- 17. "array" fields must be JSON lists, not objects (code review p7 v1) ---
// A non-zero / non-sequential key makes this a genuine JSON object, not a list.
writeData($siteRoot, '{"categories":{"1":{"priority":0,"tips":["object categories"]}}}');
$r = run();
check('object-shaped categories -> empty + logged', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));

writeData($siteRoot, '{"categories":[{"priority":0,"tips":{"1":"object tips"}}]}');
$r = run();
check('object-shaped tips -> category skipped', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));

// a genuine list is still accepted
writeData($siteRoot, '{"categories":[{"priority":0,"tips":["list tip"]}]}');
$r = run();
check('list-shaped categories/tips accepted', array_column($r['tips'], 'html') === ['list tip']);

// --- 18. Path containment variants (code review p7 v1) -----------------------
file_put_contents(dirname($siteRoot) . '/site_evil_sibling.json', json_encode(['categories' => [['priority' => 0, 'tips' => ['sibling']]]]));
// A sibling directory sharing the root's name prefix must not be treated as inside.
$r = run(['data_file' => '../site_evil_sibling.json']);
check('sibling-prefix path refused', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));

// Backslash traversal (Windows-style separators are normalized to '/'). The
// target file exists (outside.json above), so an empty result here proves the
// containment *refusal* fired — not silent missing-file behaviour.
$r = run(['data_file' => '..\\outside.json']);
check('backslash traversal refused + logged', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));

// Deep traversal to an existing file two levels above the root — again the file
// exists, so refusal (not a missing file) is what empties the result.
file_put_contents(dirname(dirname($siteRoot)) . '/evil_up2.json', json_encode(['categories' => [['priority' => 0, 'tips' => ['up two']]]]));
$r = run(['data_file' => '../../evil_up2.json']);
check('deep traversal to existing outside file refused + logged', $r['tips'] === [] && count(Log::$entries) === 1, implode(' | ', Log::$entries));

// --- 15. Shipped sample file loads cleanly ------------------------------------
copy(dirname(__DIR__) . '/media/data/tips.sample.json', $siteRoot . '/media/mod_ystipoftheday/data/tips.json');
clearstatcache();
$r = run();
check('sample: 2 visible tips today (warning windowed out, retired hidden)', count($r['tips']) === 2, json_encode(array_column($r['tips'], 'html')));
check('sample: link tip sanitized intact', str_contains($r['tips'][1]['html'] ?? '', '<a href="/documents/safety-guidelines">'), json_encode($r['tips'][1]['html'] ?? ''));
check('sample: no validation logs', Log::$entries === [], implode(' | ', Log::$entries));

echo "\n$checks checks, $failures failures\n";
exit($failures === 0 ? 0 : 1);
}
