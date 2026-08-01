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

use Sabre\CalDAV\Calendar;
use Sabre\CalDAV\CalendarObject;
use Sabre\DAV\IMoveTarget;
use Sabre\DAV\INode;
use Sabre\Uri;

final class MovableCalendar extends Calendar implements IMoveTarget
{
	public function moveInto(
		$targetName,
		$sourcePath,
		INode $sourceNode
	): bool {
		if (!$sourceNode instanceof CalendarObject
			|| !$this->caldavBackend instanceof CalendarBackend)
		{
			return false;
		}

		[$sourceDirectory, $sourceName] = Uri\split((string) $sourcePath);
		[, $sourceCalendarId] = Uri\split($sourceDirectory);
		$this->caldavBackend->moveCalendarObject(
			$sourceCalendarId,
			$sourceName,
			$this->calendarInfo['id'],
			(string) $targetName
		);

		return true;
	}
}
