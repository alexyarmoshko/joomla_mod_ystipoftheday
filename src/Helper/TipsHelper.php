<?php

/**
 * @package     Joomla.Site
 * @subpackage  mod_ystipoftheday
 *
 * @copyright   (C) 2026 Yak Shaver https://www.kayakshaver.com/
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Module\Ystipoftheday\Site\Helper;

use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Helper for mod_ystipoftheday: data loading, filtering and fingerprinting.
 *
 * Phase 2 scaffold: returns a static placeholder tip so the installed skeleton
 * renders. The real data layer (JSON loading, validation, sanitization,
 * fingerprints, cadence period) lands in Phase 3 — see docs/execution_plan.md.
 *
 * @since  0.1.0
 */
class TipsHelper
{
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
        // Ordered visible tip list; each entry carries the sanitized HTML and
        // the validated per-category color scheme (null = default teal).
        $tips = [
            [
                'html'  => 'Module scaffold installed — data layer arrives in Phase 3.',
                'color' => null,
            ],
        ];

        // Options payload embedded for the rotation JS (Phase 4). fp/listFp/
        // period are placeholders until the Phase 3 data layer computes them.
        $options = [
            'moduleId'   => (int) $module->id,
            'cadence'    => $params->get('cadence', 'daily'),
            'autoExpand' => (bool) $params->get('auto_expand', 1),
            'fp'         => '',
            'listFp'     => '',
            'period'     => '',
        ];

        return [
            'tips'    => $tips,
            'options' => $options,
        ];
    }
}
