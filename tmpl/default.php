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
$optionsJson    = $options ?? [];

// Tip HTML is sanitized server-side by TipsHelper per the REQUIREMENTS.md §3
// contract before it reaches this template; it is emitted as-is here.
$firstTip = $tipsData[0]['html'];
?>
<div class="ystip<?php echo $moduleClassSfx; ?>" id="<?php echo $rootId; ?>" data-ystip-module="<?php echo $moduleId; ?>">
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
			<span class="ystip-bulb" aria-hidden="true">&#128161;</span>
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
		<span class="ystip-bulb" aria-hidden="true">&#128161;</span>
	</button>

	<div class="ystip-popup" id="<?php echo $popupId; ?>" role="dialog" aria-modal="false" hidden
		aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_SHOWALL'); ?>">
		<button type="button" class="ystip-popup-close"
			title="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_CLOSE'); ?>"
			aria-label="<?php echo $escAttr('MOD_YSTIPOFTHEDAY_CLOSE'); ?>">&times;</button>
		<ul class="ystip-popup-list">
			<?php foreach ($tipsData as $i => $tip) : ?>
				<li class="ystip-popup-item<?php echo $i === 0 ? ' ystip-current' : ''; ?>" data-ystip-idx="<?php echo $i; ?>">
					<?php echo $tip['html']; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</div>
