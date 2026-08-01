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

use Sabre\CalDAV\CalendarRoot;

final class MovableCalendarRoot extends CalendarRoot
{
	public function getChildForPrincipal(array $principal)
	{
		return new MovableCalendarHome($this->caldavBackend, $principal);
	}
}
