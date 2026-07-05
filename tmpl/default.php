<?php

/**
 * @package     Joomla.Site
 * @subpackage  mod_ystipoftheday
 *
 * @copyright   (C) 2026 Yak Shaver https://www.kayakshaver.com/
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$tipsData = $tips ?? [];

// No visible tips: the module renders nothing at all (REQUIREMENTS.md §4.1.3).
if (empty($tipsData)) {
    return;
}

/** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $app->getDocument()->getWebAssetManager();
$wa->registerAndUseStyle('mod_ystipoftheday', 'mod_ystipoftheday/ystipoftheday.css');
$wa->registerAndUseScript('mod_ystipoftheday', 'mod_ystipoftheday/ystipoftheday.js', [], ['defer' => true]);

// Language strings are data (overridable in the admin); escape for the
// attribute context.
$escAttr = static fn (string $key): string => htmlspecialchars(Text::_($key), ENT_QUOTES, 'UTF-8');

$moduleClassSfx = htmlspecialchars($params->get('moduleclass_sfx', ''), ENT_QUOTES, 'UTF-8');
$moduleId       = (int) $module->id;
$rootId         = 'ystip-' . $moduleId;
$popupId        = 'ystip-popup-' . $moduleId;
$popupTitleId   = 'ystip-popup-title-' . $moduleId;
$optionsJson    = $options ?? [];

// The "show all" popup carries a title bar; its text is the module title, so it
// is configurable per instance without a dedicated field. Fall back to the
// "Show all tips" label when the instance has no title set.
$popupTitleRaw = trim((string) ($module->title ?? ''));
$popupTitle    = $popupTitleRaw !== ''
    ? htmlspecialchars($popupTitleRaw, ENT_QUOTES, 'UTF-8')
    : $escAttr('MOD_YSTIPOFTHEDAY_SHOWALL');

// Tip HTML is sanitized server-side by TipsHelper per the REQUIREMENTS.md §3
// contract before it reaches this template; it is emitted as-is here.
$firstTip = $tipsData[0]['html'];

// Seed the root color scheme from the first visible tip so the server-rendered
// banner paints in that tip's colors before the deferred JS runs applyColors()
// (review p5 v1 finding 1 — otherwise a warning flashes teal). The four values
// are the PHP-validated per-category scheme (default teal materialized,
// REQUIREMENTS.md §3), never raw file data: [text, grad-left, grad-mid,
// grad-right]. They are hex-validated in TipsHelper; still escaped for the
// attribute context as defence in depth — nothing else reaches CSS.
$firstColor = $tipsData[0]['color'];
$styleVars  = sprintf(
    '--ystip-text:%s;--ystip-grad-left:%s;--ystip-grad-mid:%s;--ystip-grad-right:%s',
    htmlspecialchars($firstColor[0], ENT_QUOTES, 'UTF-8'),
    htmlspecialchars($firstColor[1], ENT_QUOTES, 'UTF-8'),
    htmlspecialchars($firstColor[2], ENT_QUOTES, 'UTF-8'),
    htmlspecialchars($firstColor[3], ENT_QUOTES, 'UTF-8')
);
?>
<div class="ystip<?php echo $moduleClassSfx; ?>" id="<?php echo $rootId; ?>" data-ystip-module="<?php echo $moduleId; ?>" style="<?php echo $styleVars; ?>">
	<script type="application/json" class="ystip-options">
		<?php echo json_encode($optionsJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
	</script>
	<?php
	// Pre-paint no-flash guard (REQUIREMENTS.md §4.5.2). This synchronous inline
	// script runs BEFORE the banner markup below is parsed, so a banner the user
	// switched OFF is never painted expanded: it adds the ystip-is-collapsed
	// class to the root, and the stylesheet hides the banner / shows the tab off
	// that class. It only ever collapses; the deferred script owns the full
	// lifecycle, syncs the hidden/aria attributes, and may still expand it (a new
	// tip arriving is the intended "turn back ON", §4.3.3) — never the jarring
	// expanded-then-snapped-closed direction.
	?>
	<script class="ystip-prepaint">
	(function () {
		try {
			var raw = window.localStorage.getItem('mod_ystipoftheday:<?php echo $moduleId; ?>');
			if (!raw) { return; }
			var s = JSON.parse(raw);
			if (!s || s.collapsed !== true) { return; }
			var root = document.getElementById('<?php echo $rootId; ?>');
			if (root) { root.classList.add('ystip-is-collapsed'); }
		} catch (e) {}
	})();
	</script>

	<div class="ystip-banner" role="region" aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_ARIA_BANNER'); ?>">
		<button type="button" class="ystip-toggle" aria-expanded="true"
			title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_TOGGLE_OFF'); ?>"
			aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_TOGGLE_OFF'); ?>">
			<?php // ON state: filled lightbulb (REQUIREMENTS.md §2). ?>
			<svg class="ystip-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
				<path fill="currentColor" d="M12 2a7 7 0 0 0-4 12.74c.63.44 1 1.16 1 1.93V17h6v-.33c0-.77.37-1.49 1-1.93A7 7 0 0 0 12 2z"/>
				<path fill="currentColor" d="M9 18.5h6a1 1 0 0 1 0 2h-.35a2 2 0 0 1-1.82 1.5h-1.66a2 2 0 0 1-1.82-1.5H9a1 1 0 0 1 0-2z"/>
			</svg>
		</button>

		<button type="button" class="ystip-prev"
			title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_PREV'); ?>"
			aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_PREV'); ?>">&#8249;</button>

		<div class="ystip-text"><?php echo $firstTip; ?></div>

		<button type="button" class="ystip-next"
			title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_NEXT'); ?>"
			aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_NEXT'); ?>">&#8250;</button>

		<button type="button" class="ystip-showall" aria-haspopup="dialog" aria-controls="<?php echo $popupId; ?>"
			title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_SHOWALL'); ?>"
			aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_SHOWALL'); ?>">&#9776;</button>
	</div>

	<button type="button" class="ystip-tab" hidden aria-expanded="false"
		title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_TOGGLE_ON'); ?>"
		aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_TOGGLE_ON'); ?>">
		<?php // OFF state: outline lightbulb with a slash (REQUIREMENTS.md §2). ?>
		<svg class="ystip-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
			<path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"
				d="M12 3a7 7 0 0 0-4 12.74c.63.44 1 1.16 1 1.93V18h6v-.33c0-.77.37-1.49 1-1.93A7 7 0 0 0 12 3z"/>
			<path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M10 20.5h4"/>
			<path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M4 4l16 16"/>
		</svg>
	</button>

	<div class="ystip-popup" id="<?php echo $popupId; ?>" role="dialog" aria-modal="false" hidden
		aria-labelledby="<?php echo $popupTitleId; ?>">
		<div class="ystip-popup-head">
			<span class="ystip-popup-title" id="<?php echo $popupTitleId; ?>"><?php echo $popupTitle; ?></span>
			<button type="button" class="ystip-popup-close"
				title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_CLOSE'); ?>"
				aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_CLOSE'); ?>">&times;</button>
		</div>
		<ul class="ystip-popup-list">
			<?php foreach ($tipsData as $i => $tip) : ?>
				<li class="ystip-popup-item<?php echo $i === 0 ? ' ystip-current' : ''; ?>" data-ystip-idx="<?php echo $i; ?>">
					<?php echo $tip['html']; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</div>
