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

final readonly class CalendarRecord
{
	public function __construct(
		public int $id,
		public string $name,
		public string $description,
		public string $color,
		public string $ctag,
		public bool $writable
	) {
	}

	public function uri(): string
	{
		return 'calendar-' . $this->id;
	}
}
