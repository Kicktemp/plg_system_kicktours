<?php

/**
 * @package     Kicktemp.Plugin
 * @subpackage  System.KickTours
 *
 * @copyright   (C) 2026 Kicktemp GmbH <https://www.kicktemp.com>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Kicktemp\Plugin\System\KickTours\Extension;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Kick Tours: liefert Guided Tours aus dem Ordner tours/ aus (siehe script.php)
 * und startet Touren per Link, z. B.
 * administrator/index.php?option=com_content&view=articles&starttour=plg_system_kicktours.weihnachtsangebot
 */
final class KickTours extends CMSPlugin implements SubscriberInterface
{
    /**
     * Name des URL-Parameters, der eine Tour startet.
     */
    public const URL_PARAMETER = 'starttour';

    /**
     * Wir laufen bewusst spät, damit wir die Autostart-Tour des Core-Plugins
     * für diesen einen Seitenaufruf übersteuern können.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeCompileHead' => ['onBeforeCompileHead', Priority::LOW],
        ];
    }

    public function onBeforeCompileHead(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator') || !(int) $this->params->get('link_start', 1)) {
            return;
        }

        $user = $app->getIdentity();

        if ($user === null || (int) $user->id === 0) {
            return;
        }

        $uid = trim($app->getInput()->getString(self::URL_PARAMETER, ''));

        // Tour-Kennungen bestehen nur aus Buchstaben, Ziffern, Punkt, Binde- und Unterstrich.
        if ($uid === '' || \strlen($uid) > 400 || !preg_match('/^[a-z0-9][a-z0-9._-]*$/i', $uid)) {
            return;
        }

        if (!PluginHelper::isEnabled('system', 'guidedtours')) {
            return;
        }

        $document = $app->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $wa = $document->getWebAssetManager();

        if (!$wa->assetExists('script', 'plg_system_guidedtours.guidedtours')) {
            return;
        }

        // Ein per Link angeforderter Tourstart hat auf dieser Seite Vorrang vor einer Autostart-Tour.
        $document->addScriptOptions('com_guidedtours.autotour', '', false);

        $wa->usePreset('plg_system_guidedtours.guidedtours');

        $script = sprintf(
            <<<'JS'
            const uid = %s;
            const param = %s;
            const url = new URL(window.location.href);
            url.searchParams.delete(param);
            window.history.replaceState(window.history.state, '', url.toString());
            const button = document.createElement('button');
            button.type = 'button';
            button.hidden = true;
            button.className = 'button-start-guidedtour';
            button.dataset.gtUid = uid;
            document.body.appendChild(button);
            button.click();
            button.remove();
            JS,
            json_encode($uid, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            json_encode(self::URL_PARAMETER)
        );

        $wa->addInlineScript(
            $script,
            ['name' => 'plg_system_kicktours.starttour'],
            ['type' => 'module'],
            ['plg_system_guidedtours.guidedtours']
        );
    }
}
