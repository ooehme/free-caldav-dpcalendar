<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\Exception\CalendarExtensionUnavailableException;

final class CalendarExtensionAvailability
{
	private ?object $component = null;

	public function __construct(private readonly CMSApplication $application)
	{
	}

	public function isEnabled(): bool
	{
		return ComponentHelper::isEnabled('com_dpcalendar');
	}

	public function boot(): object
	{
		if ($this->component !== null)
		{
			return $this->component;
		}

		if (!$this->isEnabled())
		{
			throw new CalendarExtensionUnavailableException(
				'DPCalendar is not installed or is disabled.'
			);
		}

		try
		{
			$component = $this->application->bootComponent('dpcalendar');
		}
		catch (Throwable $exception)
		{
			throw new CalendarExtensionUnavailableException(
				'DPCalendar could not be started.',
				0,
				$exception
			);
		}

		if (!method_exists($component, 'getMVCFactory')
			|| !method_exists($component, 'getCategory'))
		{
			throw new CalendarExtensionUnavailableException(
				'The installed DPCalendar version exposes no compatible public API.'
			);
		}

		$this->component = $component;

		return $component;
	}

	public function version(): string
	{
		$manifest = JPATH_ADMINISTRATOR . '/components/com_dpcalendar/dpcalendar.xml';

		if (!is_file($manifest))
		{
			return '–';
		}

		$xml = simplexml_load_file($manifest, null, LIBXML_NONET);

		return $xml === false ? '–' : (string) $xml->version;
	}
}
