<?php

/**
 * @package     Joomla.Site
 * @subpackage  mod_ystipoftheday
 *
 * @copyright   (C) 2026 Yak Shaver https://www.kayakshaver.com/
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Module\Ystipoftheday\Site\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Dispatcher class for mod_ystipoftheday.
 *
 * @since  0.1.0
 */
class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * Returns the layout data.
     *
     * @return  array
     *
     * @since   0.1.0
     */
    protected function getLayoutData(): array
    {
        $data = parent::getLayoutData();

        $helper = $this->getHelperFactory()->getHelper('TipsHelper');
        $data   = array_merge($data, $helper->getLayoutVariables($data['params'], $data['module']));

        return $data;
    }
}
