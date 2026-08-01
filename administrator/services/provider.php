<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use OliverOehme\Component\FreeCalDav\Administrator\Extension\FreeCalDavComponent;

return new class implements ServiceProviderInterface
{
	public function register(Container $container): void
	{
		$container->registerServiceProvider(
			new MVCFactory('\\OliverOehme\\Component\\FreeCalDav')
		);
		$container->registerServiceProvider(
			new ComponentDispatcherFactory('\\OliverOehme\\Component\\FreeCalDav')
		);

		$container->set(
			ComponentInterface::class,
			static function (Container $container): FreeCalDavComponent {
				$component = new FreeCalDavComponent(
					$container->get(ComponentDispatcherFactoryInterface::class)
				);
				$component->setMVCFactory(
					$container->get(MVCFactoryInterface::class)
				);

				return $component;
			}
		);
	}
};
