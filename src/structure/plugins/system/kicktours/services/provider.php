<?php

/**
 * @package     Kicktemp.Plugin
 * @subpackage  System.KickTours
 *
 * @copyright   (C) 2026 Kicktemp GmbH <https://www.kicktemp.com>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Kicktemp\Plugin\System\KickTours\Extension\KickTours;

return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container) {
                $plugin = new KickTours((array) PluginHelper::getPlugin('system', 'kicktours'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
