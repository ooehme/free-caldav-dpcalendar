<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\CalDAV;

defined('_JEXEC') or die;

use Sabre\CalDAV\CalendarHome;

final class MovableCalendarHome extends CalendarHome
{
	public function getChild($name)
	{
		foreach ($this->caldavBackend->getCalendarsForUser(
			$this->principalInfo['uri']
		) as $calendar)
		{
			if ((string) $calendar['uri'] === (string) $name)
			{
				return new MovableCalendar($this->caldavBackend, $calendar);
			}
		}

		return parent::getChild($name);
	}
}
