<?php

/**
 * @package     Joomla.Site
 * @subpackage  mod_ystipoftheday
 *
 * @copyright   (C) 2026 Yak Shaver https://www.kayakshaver.com/
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Module\Ystipoftheday\Site\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Helper for mod_ystipoftheday: data loading, filtering and fingerprinting.
 *
 * Loads the configured JSON data file, validates it per the REQUIREMENTS.md §3
 * contract, sanitizes tip HTML per the Tip HTML contract, filters categories
 * by priority and from/to window (site timezone), and computes the file
 * fingerprint, visible-list signature and cadence period id that the rotation
 * JS (Phase 4) compares against its stored state.
 *
 * Joomla applies no automatic sanitization to module layout output
 * (InputFilter covers request input and editor content only), so the
 * sanitization done here is the security boundary for tip HTML: everything
 * the template and the JS render comes out of sanitizeTipHtml().
 *
 * @since  0.1.0
 */
class TipsHelper
{
    /**
     * Exact format required for the category from/to window bounds.
     *
     * @var    string
     * @since  0.1.0
     */
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * Valid CSS hex color: #RGB or #RRGGBB. Only values matching this may
     * ever reach CSS custom properties (REQUIREMENTS.md §3, data validation).
     *
     * @var    string
     * @since  0.1.0
     */
    private const COLOR_PATTERN = '/^#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/';

    /**
     * Maximum size of the data file that will be read (bytes). The file is read
     * and JSON-decoded on every render that includes the module; a generous cap
     * (a tip file is plain text and never approaches this) fails closed against
     * a data path accidentally or maliciously pointed at a large file under the
     * site root (code review p7 v1, JSON size finding).
     *
     * @var    integer
     * @since  0.1.0
     */
    private const MAX_FILE_BYTES = 512 * 1024;

    /**
     * Default teal color scheme [text, gradient-left, -middle, -right]
     * (REQUIREMENTS.md §2), materialized into the visible list when a
     * category has no valid color of its own: listFp must sign the rendered
     * color values, not a fallback sentinel — an explicit color equal to the
     * default and an absent color render identically and must fingerprint
     * identically (code review p3 v3, finding 1).
     *
     * @var    string[]
     * @since  0.1.0
     */
    private const DEFAULT_COLOR = ['#FFFFFF', '#0b4f6c', '#14789f', '#1d94b8'];

    /**
     * Whether the module log channel has been registered.
     *
     * @var    boolean
     * @since  0.1.0
     */
    private static bool $loggerRegistered = false;

    /**
     * Returns the variables for the module layout.
     *
     * @param   Registry   $params  The module parameters.
     * @param   \stdClass  $module  The module instance.
     *
     * @return  array
     *
     * @since   0.1.0
     */
    public function getLayoutVariables(Registry $params, \stdClass $module): array
    {
        $timezone = $this->getSiteTimezone();
        $now      = new \DateTimeImmutable('now', $timezone);

        $configuredPath = (string) $params->get('data_file', 'media/mod_ystipoftheday/data/tips.json');
        $filePath       = $this->resolveDataFilePath($configuredPath);

        // Ordered visible tip list; each entry carries the sanitized HTML and
        // the validated per-category color scheme (default teal materialized).
        $tips = [];
        $fp   = '';

        if ($filePath !== null) {
            $categories = $this->loadCategories($filePath);

            if ($categories !== null) {
                $tips = $this->buildVisibleList($categories, $now, $timezone);
                $fp   = $this->computeFileFingerprint($filePath);
            }
        }

        $cadence = $params->get('cadence', 'daily') === 'weekly' ? 'weekly' : 'daily';

        // Options payload for the rotation JS (Phase 4). listFp signs exactly
        // what renders: the ordered visible list after validation,
        // sanitization and color fallback (REQUIREMENTS.md §4.5.1).
        $options = [
            'moduleId'   => (int) $module->id,
            'cadence'    => $cadence,
            'autoExpand' => (bool) $params->get('auto_expand', 1),
            'fp'         => $fp,
            'listFp'     => $tips === [] ? '' : $this->computeListFingerprint($tips),
            'period'     => $this->computePeriod($cadence, $now),
            'tips'       => $tips,
        ];

        return [
            'tips'    => $tips,
            'options' => $options,
        ];
    }

    /**
     * Returns the timezone used for visibility windows and cadence periods:
     * the site timezone from the global configuration ("server timezone" in
     * REQUIREMENTS.md §4.1.1/§4.2.1 — PHP itself runs on UTC under Joomla).
     *
     * @return  \DateTimeZone
     *
     * @since   0.1.0
     */
    private function getSiteTimezone(): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));
        } catch (\Throwable $exception) {
            return new \DateTimeZone('UTC');
        }
    }

    /**
     * Resolves the configured data file path (relative to the Joomla root)
     * to an absolute path, or null when the file does not exist — the
     * expected fresh-install state, handled silently (REQUIREMENTS.md §3).
     * A path resolving outside the site root is refused and logged.
     *
     * @param   string  $configured  The configured path, relative to JPATH_ROOT.
     *
     * @return  string|null
     *
     * @since   0.1.0
     */
    private function resolveDataFilePath(string $configured): ?string
    {
        $relative = trim(str_replace('\\', '/', $configured));

        if ($relative === '') {
            return null;
        }

        $root = realpath(rtrim(JPATH_ROOT, '/\\'));
        $real = realpath(rtrim(JPATH_ROOT, '/\\') . '/' . ltrim($relative, '/'));

        if ($real === false || !is_file($real)) {
            return null;
        }

        if ($root === false || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
            $this->log('Data file path resolves outside the site root, refusing: ' . $configured);

            return null;
        }

        return $real;
    }

    /**
     * Reads and decodes the data file, tolerating a UTF-8 BOM. Returns the
     * categories array, or null when the file is unreadable or malformed
     * (logged; visitors see nothing, REQUIREMENTS.md §3).
     *
     * @param   string  $filePath  Absolute path to the data file.
     *
     * @return  array|null
     *
     * @since   0.1.0
     */
    private function loadCategories(string $filePath): ?array
    {
        $size = @filesize($filePath);

        if ($size !== false && $size > self::MAX_FILE_BYTES) {
            $this->log(
                'Data file exceeds the ' . self::MAX_FILE_BYTES . '-byte limit (' . $size . '), refusing: ' . $filePath
            );

            return null;
        }

        // Read at most one byte past the limit as defence in depth (guards the
        // case where filesize() is unavailable, e.g. a stream wrapper).
        $raw = @file_get_contents($filePath, false, null, 0, self::MAX_FILE_BYTES + 1);

        if ($raw === false) {
            $this->log('Data file exists but could not be read: ' . $filePath);

            return null;
        }

        if (\strlen($raw) > self::MAX_FILE_BYTES) {
            $this->log('Data file exceeds the ' . self::MAX_FILE_BYTES . '-byte limit, refusing: ' . $filePath);

            return null;
        }

        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }

        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $this->log('Data file is not valid JSON (' . $exception->getMessage() . '): ' . $filePath);

            return null;
        }

        if (
            !\is_array($data)
            || !isset($data['categories'])
            || !\is_array($data['categories'])
            || !array_is_list($data['categories'])
        ) {
            $this->log('Data file must be an object with a "categories" array: ' . $filePath);

            return null;
        }

        return $data['categories'];
    }

    /**
     * Validates the categories per the REQUIREMENTS.md §3 contract, filters
     * them by priority and visibility window, and flattens the survivors to
     * the ordered visible tip list (priority ascending, file order within a
     * priority level — §4.1.2).
     *
     * @param   array               $categories  Raw categories from the data file.
     * @param   \DateTimeImmutable  $now         Current time in the site timezone.
     * @param   \DateTimeZone       $timezone    Site timezone for window bounds.
     *
     * @return  array  List of ['html' => string, 'color' => string[]] entries
     *                 (color is the validated scheme or DEFAULT_COLOR).
     *
     * @since   0.1.0
     */
    private function buildVisibleList(array $categories, \DateTimeImmutable $now, \DateTimeZone $timezone): array
    {
        $visible  = [];
        $position = 0;

        foreach (array_values($categories) as $index => $category) {
            $label = 'Category #' . ($index + 1);

            if (!\is_array($category)) {
                $this->log($label . ' skipped: not an object.');
                continue;
            }

            // priority must be an integer; otherwise the category is skipped.
            if (!isset($category['priority']) || !\is_int($category['priority'])) {
                $this->log($label . ' skipped: "priority" is required and must be an integer.');
                continue;
            }

            $priority = $category['priority'];

            // Unparseable window bounds fail closed: a mis-typed window must
            // not make a warning show at the wrong time.
            $window = [];

            foreach (['from', 'to'] as $bound) {
                if (!\array_key_exists($bound, $category)) {
                    continue;
                }

                $parsed = \is_string($category[$bound])
                    ? $this->parseWindowBound($category[$bound], $timezone)
                    : null;

                if ($parsed === null) {
                    $this->log($label . ' skipped: "' . $bound . '" does not parse as ' . self::DATE_FORMAT . '.');
                    continue 2;
                }

                $window[$bound] = $parsed;
            }

            // tips must be a non-empty array of non-empty strings; invalid
            // entries are skipped, a category left with no valid tips too.
            if (
                !isset($category['tips'])
                || !\is_array($category['tips'])
                || $category['tips'] === []
                || !array_is_list($category['tips'])
            ) {
                $this->log($label . ' skipped: "tips" is required and must be a non-empty array.');
                continue;
            }

            $sanitizedTips = [];

            foreach (array_values($category['tips']) as $tipIndex => $tip) {
                if (!\is_string($tip) || trim($tip) === '') {
                    $this->log($label . ' tip #' . ($tipIndex + 1) . ' skipped: not a non-empty string.');
                    continue;
                }

                $sanitized = $this->sanitizeTipHtml($tip);

                if (trim($sanitized) === '') {
                    $this->log($label . ' tip #' . ($tipIndex + 1) . ' skipped: nothing left after HTML sanitization.');
                    continue;
                }

                $sanitizedTips[] = $sanitized;
            }

            if ($sanitizedTips === []) {
                $this->log($label . ' skipped: no valid tips.');
                continue;
            }

            $color = $this->validateColor($category['color'] ?? null, $label);

            // Hidden and windowed-out categories are valid — just not visible.
            if ($priority < 0) {
                continue;
            }

            if ((isset($window['from']) && $now < $window['from']) || (isset($window['to']) && $now > $window['to'])) {
                continue;
            }

            $visible[] = [
                'priority' => $priority,
                'position' => $position++,
                'tips'     => $sanitizedTips,
                'color'    => $color ?? self::DEFAULT_COLOR,
            ];
        }

        // PHP sorts are stable (8.0+), but keep the file-order tiebreak
        // explicit — §4.1.2 is a contract, not an implementation detail.
        usort(
            $visible,
            static fn (array $a, array $b): int => $a['priority'] <=> $b['priority'] ?: $a['position'] <=> $b['position']
        );

        $list = [];

        foreach ($visible as $category) {
            foreach ($category['tips'] as $html) {
                $list[] = [
                    'html'  => $html,
                    'color' => $category['color'],
                ];
            }
        }

        return $list;
    }

    /**
     * Parses a from/to window bound, requiring the exact §3 format (the
     * round-trip comparison also rejects out-of-range dates like month 13).
     *
     * @param   string         $value     The raw bound value.
     * @param   \DateTimeZone  $timezone  Site timezone.
     *
     * @return  \DateTimeImmutable|null
     *
     * @since   0.1.0
     */
    private function parseWindowBound(string $value, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $value, $timezone);

        if ($parsed === false || $parsed->format(self::DATE_FORMAT) !== $value) {
            return null;
        }

        return $parsed;
    }

    /**
     * Validates a category color scheme: exactly four valid CSS hex colors
     * (#RGB or #RRGGBB), anything else discards the whole value and null is
     * returned — the caller materializes DEFAULT_COLOR. Only values
     * validated here (or the constant) may ever reach CSS custom properties
     * — there is no other path from file data into styles.
     *
     * @param   mixed   $color  The raw color value from the data file.
     * @param   string  $label  Category label for log messages.
     *
     * @return  string[]|null
     *
     * @since   0.1.0
     */
    private function validateColor($color, string $label): ?array
    {
        if ($color === null) {
            return null;
        }

        if (\is_array($color) && \count($color) === 4 && array_keys($color) === [0, 1, 2, 3]) {
            $valid = true;

            foreach ($color as $value) {
                if (!\is_string($value) || !preg_match(self::COLOR_PATTERN, $value)) {
                    $valid = false;
                    break;
                }
            }

            if ($valid) {
                return array_values($color);
            }
        }

        $this->log($label . ': "color" discarded (must be exactly four #RGB/#RRGGBB values); default scheme applies.');

        return null;
    }

    /**
     * Sanitizes one tip per the Tip HTML contract (REQUIREMENTS.md §3):
     * only <a> elements survive, with href (site-root-relative: starts with
     * "/", not "//") and optionally title; any other tag, attribute or href
     * is stripped keeping the text content. Applied before the tip reaches
     * the template or the JS payload — banner and popup both render only
     * sanitized HTML.
     *
     * @param   string  $html  The raw tip string from the data file.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private function sanitizeTipHtml(string $html): string
    {
        // Fast path: plain text without markup or entities.
        if (strpos($html, '<') === false && strpos($html, '&') === false) {
            return htmlspecialchars($html, ENT_QUOTES, 'UTF-8');
        }

        $document       = new \DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        $loaded = $document->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            . '</head><body>' . $html . '</body></html>',
            LIBXML_NONET
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        if (!$loaded) {
            // Unparseable markup: fall back to the text content only.
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }

        $body = $document->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        $output = '';

        foreach ($body->childNodes as $node) {
            $output .= $this->serializeSanitized($node);
        }

        return trim($output);
    }

    /**
     * Recursively re-serializes a parsed DOM node keeping only what the Tip
     * HTML contract allows. Text is re-escaped on output, so nothing from
     * the file reaches the page unescaped; comments, CDATA and processing
     * instructions are dropped entirely.
     *
     * @param   \DOMNode  $node  The node to serialize.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private function serializeSanitized(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return htmlspecialchars($node->nodeValue, ENT_QUOTES, 'UTF-8');
        }

        if (!$node instanceof \DOMElement) {
            return '';
        }

        $children = '';

        foreach ($node->childNodes as $child) {
            $children .= $this->serializeSanitized($child);
        }

        if (strtolower($node->tagName) === 'a' && $this->isAllowedHref($node->getAttribute('href'))) {
            $attributes = ' href="' . htmlspecialchars($node->getAttribute('href'), ENT_QUOTES, 'UTF-8') . '"';

            if ($node->hasAttribute('title')) {
                $attributes .= ' title="' . htmlspecialchars($node->getAttribute('title'), ENT_QUOTES, 'UTF-8') . '"';
            }

            return '<a' . $attributes . '>' . $children . '</a>';
        }

        // Disallowed tag or rejected href: strip the tag, keep the content.
        return $children;
    }

    /**
     * Checks an href against the contract: site-root-relative internal URLs
     * only — must start with "/" and not "//". Anything with a scheme
     * (javascript:, data:, http(s)://) cannot start with "/" and is thereby
     * rejected; "/\" is refused too because browsers normalize backslashes
     * to slashes, which would make it protocol-relative.
     *
     * @param   string  $href  The href attribute value (entity-decoded by the DOM parser).
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    private function isAllowedHref(string $href): bool
    {
        if ($href === '' || $href[0] !== '/') {
            return false;
        }

        if (isset($href[1]) && ($href[1] === '/' || $href[1] === '\\')) {
            return false;
        }

        // Control characters never belong in an internal path.
        return !preg_match('/[\x00-\x1F\x7F]/', $href);
    }

    /**
     * Computes the cheap whole-file fingerprint: mtime + size
     * (REQUIREMENTS.md §4.2.4). No content hash — listFp catches what this
     * misses.
     *
     * @param   string  $filePath  Absolute path to the data file.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private function computeFileFingerprint(string $filePath): string
    {
        $mtime = @filemtime($filePath);
        $size  = @filesize($filePath);

        if ($mtime === false || $size === false) {
            return '';
        }

        return $mtime . '-' . $size;
    }

    /**
     * Computes the visible-list signature: a content signature of the
     * ordered visible tips and their colors, taken after validation,
     * sanitization and color fallback — it signs exactly what renders
     * (REQUIREMENTS.md §4.5.1).
     *
     * @param   array  $tips  The ordered visible tip list.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private function computeListFingerprint(array $tips): string
    {
        return substr(hash('sha256', json_encode($tips)), 0, 16);
    }

    /**
     * Computes the current cadence period id in the site timezone: daily →
     * YYYY-MM-DD, weekly → ISO week YYYY-Www (REQUIREMENTS.md §4.2.1). The
     * JS only ever compares this against its stored value.
     *
     * @param   string              $cadence  'daily' or 'weekly'.
     * @param   \DateTimeImmutable  $now      Current time in the site timezone.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private function computePeriod(string $cadence, \DateTimeImmutable $now): string
    {
        if ($cadence === 'weekly') {
            return $now->format('o') . '-W' . $now->format('W');
        }

        return $now->format('Y-m-d');
    }

    /**
     * Logs a data problem to the module's Joomla log channel. Problems never
     * surface to visitors (REQUIREMENTS.md §3) — they land in
     * administrator/logs/mod_ystipoftheday.log.php.
     *
     * @param   string   $message   The log message.
     * @param   integer  $priority  A Log:: priority constant.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    private function log(string $message, int $priority = Log::WARNING): void
    {
        if (!self::$loggerRegistered) {
            Log::addLogger(['text_file' => 'mod_ystipoftheday.log.php'], Log::ALL, ['mod_ystipoftheday']);
            self::$loggerRegistered = true;
        }

        Log::add($message, $priority, 'mod_ystipoftheday');
    }
}
