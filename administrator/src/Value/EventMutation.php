<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Value;

defined('_JEXEC') or die;

final readonly class EventMutation
{
	/**
	 * @param   array<int, array{date: string}>  $exdates  Excluded recurrence dates.
	 * @param   array{latitude: float, longitude: float}|null  $geo  Coordinates.
	 */
	public function __construct(
		public string $title,
		public string $description,
		public string $startDate,
		public string $endDate,
		public bool $allDay,
		public ?string $rrule,
		public array $exdates,
		public string $url,
		public string $color,
		public bool $showEndTime,
		public ?string $location,
		public ?array $geo,
		public ?string $recurrenceId
	) {
	}
}
