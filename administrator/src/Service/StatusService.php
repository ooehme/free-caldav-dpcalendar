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
use Throwable;

final class StatusService
{
	public function __construct(
		private readonly CMSApplication $application,
		private readonly CalendarExtensionAvailability $availability,
		private readonly ComponentParameters $parameters,
		private readonly AccessRepository $access,
		private readonly CalendarStateRepository $calendarState
	) {
	}

	/**
	 * @return array<string, bool|int|string>
	 */
	public function get(): array
	{
		$available = false;
		$message = '';
		$calendarCount = 0;

		try
		{
			$this->availability->boot();
			$available = true;
			$calendarCount = count(
				(new CalendarProvider(
					$this->application,
					$this->availability,
					$this->parameters,
					$this->calendarState
				))->all()
			);
		}
		catch (Throwable $exception)
		{
			$message = $exception->getMessage();
		}

		$transport = new TransportUri($this->application, $this->parameters);
		$runtime = is_file(
			JPATH_ADMINISTRATOR . '/components/com_freecaldav/vendor/autoload.php'
		);
		$profileCount = $this->access->profileCount();
		$tokenCount = $this->access->tokenCount();
		$credentialsReady = $this->parameters->accessMode() !== 'tokens'
			|| $tokenCount > 0;

		return [
			'active' => $available && $runtime && $calendarCount > 0
				&& $credentialsReady,
			'calendarExtension' => $available,
			'calendarExtensionVersion' => $this->availability->version(),
			'runtime' => $runtime,
			'calendarCount' => $calendarCount,
			'profileCount' => $profileCount,
			'tokenCount' => $tokenCount,
			'message' => $message,
			'directEndpoint' => $transport->directEndpoint(),
			'rewriteEndpoint' => $transport->rewriteEndpoint(),
		];
	}
}
