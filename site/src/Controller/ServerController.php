<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\MVC\Controller\BaseController;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\Exception\CalendarExtensionUnavailableException;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalDavServerFactory;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarExtensionAvailability;

final class ServerController extends BaseController
{
	public function handle(): void
	{
		if (!$this->app instanceof CMSApplication)
		{
			$this->sendError(500, 'Unsupported Joomla application.');
		}

		try
		{
			$parameters = new ComponentParameters;
			$availability = new CalendarExtensionAvailability($this->app);
			$server = (new CalDavServerFactory(
				$this->app,
				$parameters,
				$availability
			))->create();
			$server->start();
		}
		catch (CalendarExtensionUnavailableException)
		{
			$this->sendError(503, 'DPCalendar is missing, disabled or incompatible.');
		}
		catch (Throwable)
		{
			$this->sendError(500, 'The CalDAV service is temporarily unavailable.');
		}

		$this->app->close();
	}

	private function sendError(int $status, string $message): never
	{
		http_response_code($status);
		header('Content-Type: text/plain; charset=utf-8', true);
		header('Cache-Control: no-store', true);
		echo $message;
		$this->app->close();
	}
}
