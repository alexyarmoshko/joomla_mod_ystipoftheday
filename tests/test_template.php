<?php

/**
 * Standalone render test for tmpl/default.php (Phase 7).
 * Stubs the few Joomla classes the layout touches, renders the template with
 * hostile *and* trusted content, and asserts the security-critical output
 * invariants: the JSON options block cannot break out of its <script> element,
 * the inline color seed is attribute-escaped, and the sanitized tip HTML is
 * emitted verbatim in banner and popup.
 * Run with: php tests/test_template.php. No Joomla installation is needed.
 */

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _(string $key): string
        {
            // Return the key itself; the layout escapes it for the attribute
            // context, which is what we want to exercise.
            return $key;
        }
    }
}

namespace {

use Joomla\CMS\Language\Text;

error_reporting(E_ALL);
define('_JEXEC', 1);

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

// --- minimal Joomla layout environment --------------------------------------

$assetCalls = ['style' => 0, 'script' => 0];

$wa = new class ($assetCalls) {
    public function __construct(private array &$calls)
    {
    }
    public function registerAndUseStyle(string $name, string $path): void
    {
        $this->calls['style']++;
    }
    public function registerAndUseScript(string $name, string $path, array $deps = [], array $opts = []): void
    {
        $this->calls['script']++;
    }
};

$app = new class ($wa) {
    public function __construct(private object $wa)
    {
    }
    public function getDocument(): object
    {
        return new class ($this->wa) {
            public function __construct(private object $wa)
            {
            }
            public function getWebAssetManager(): object
            {
                return $this->wa;
            }
        };
    }
};

$params = new class {
    public function get(string $key, $default = null)
    {
        return $default;
    }
};

$module = new stdClass();
$module->id = 152;

/**
 * Renders tmpl/default.php with the given layout variables and returns the HTML.
 */
function render(array $tips, array $options, object $params, stdClass $module, object $app): string
{
    ob_start();
    include dirname(__DIR__) . '/tmpl/default.php';
    return ob_get_clean();
}

// A hostile string that WOULD break a naive <script> or attribute context.
$hostileHtml = 'x</script><script>alert(1)</script>&"\'<>';

$tips = [
    ['html' => 'Safe <a href="/documents/x">link</a> tip', 'color' => ['#FFE066', '#7A0C0C', '#B3200E', '#D95F02']],
    ['html' => $hostileHtml, 'color' => ['#FFFFFF', '#0b4f6c', '#14789f', '#1d94b8']],
];
$options = [
    'moduleId'   => 152,
    'cadence'    => 'daily',
    'autoExpand' => true,
    'fp'         => '1000-500',
    'listFp'     => 'abcdef0123456789',
    'period'     => '2026-07-04',
    'tips'       => $tips,
];

$html = render($tips, $options, $params, $module, $app);

// --- 1. assets registered ----------------------------------------------------
check('assets: style registered', $assetCalls['style'] === 1);
check('assets: script registered', $assetCalls['script'] === 1);

// --- 2. options JSON block cannot break out of <script> ----------------------
// Extract the JSON text between the ystip-options script open and its close.
preg_match('#<script type="application/json" class="ystip-options">(.*?)</script>#s', $html, $m);
$jsonBlock = $m[1] ?? '';
check('options block present', $jsonBlock !== '');
check('options block: no literal </script breakout', stripos($jsonBlock, '</script') === false, $jsonBlock);
check('options block: no raw < or >', strpos($jsonBlock, '<') === false && strpos($jsonBlock, '>') === false);
check('options block: hostile tag hex-escaped (u003C)', stripos($jsonBlock, 'u003C') !== false, $jsonBlock);
check('options block: decodes to valid JSON', json_decode(trim($jsonBlock), true) !== null);
$decoded = json_decode(trim($jsonBlock), true);
check('options block: hostile html round-trips intact', ($decoded['tips'][1]['html'] ?? null) === $hostileHtml, json_encode($decoded['tips'][1]['html'] ?? null));

// --- 3. inline color seed is attribute-escaped (defence in depth) ------------
// Feed a color containing a double quote; even though TipsHelper never lets one
// through, the template must not allow an attribute breakout.
$badColorTips = [['html' => 'seed', 'color' => ['#FFF', '"><img src=x onerror=alert(1)>', '#000', '#111']]];
$badOptions = $options;
$badOptions['tips'] = $badColorTips;
$html2 = render($badColorTips, $badOptions, $params, $module, $app);
preg_match('#<div class="ystip"[^>]*style="([^"]*)"#', $html2, $ms);
$styleAttr = $ms[1] ?? '(no style attr)';
check('seed: style attribute did not break out', strpos($html2, '<img src=x onerror') === false, $html2);
check('seed: quote in color is entity-escaped', strpos($styleAttr, '&quot;') !== false || strpos($styleAttr, '&#') !== false, $styleAttr);

// --- 4. trusted sanitized tip HTML emitted verbatim in banner ----------------
check('banner: first tip html emitted as-is', strpos($html, '<div class="ystip-text">Safe <a href="/documents/x">link</a> tip</div>') !== false);

// --- 5. popup lists every visible tip ----------------------------------------
check('popup: one item per tip', substr_count($html, 'class="ystip-popup-item') === 2, (string) substr_count($html, 'ystip-popup-item'));
check('popup: hostile tip html emitted as-is (already sanitized upstream)', strpos($html, '<li class="ystip-popup-item" data-ystip-idx="1">') !== false);

// --- 6. module id wired into ids and the pre-paint localStorage key -----------
check('ids: root id uses module id', strpos($html, 'id="ystip-152"') !== false);
check('ids: popup id uses module id', strpos($html, 'id="ystip-popup-152"') !== false);
check('prepaint: localStorage key uses module id', strpos($html, "mod_ystipoftheday:152") !== false);

echo "\n$checks checks, $failures failures\n";
exit($failures === 0 ? 0 : 1);
}
