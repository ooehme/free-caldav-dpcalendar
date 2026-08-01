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
use Joomla\CMS\Categories\CategoryNode;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use OliverOehme\Component\FreeCalDav\Administrator\Value\CalendarRecord;

final class CalendarProvider
{
	/**
	 * @var array<int, CalendarRecord>|null
	 */
	private ?array $calendars = null;

	public function __construct(
		private readonly CMSApplication $application,
		private readonly CalendarExtensionAvailability $availability,
		private readonly ComponentParameters $parameters,
		private readonly CalendarStateRepository $calendarState,
		private readonly ?AccessContext $accessContext = null
	) {
	}

	/**
	 * @return array<int, CalendarRecord>
	 */
	public function all(): array
	{
		if ($this->calendars !== null)
		{
			return $this->calendars;
		}

		$user = $this->application->getIdentity();

		if (!$user instanceof User || $user->guest === 1)
		{
			return $this->calendars = [];
		}

		$allowed = array_flip($this->parameters->calendarIds());
		$profileCalendarIds = $this->accessContext?->calendarIds();

		if ($profileCalendarIds !== null)
		{
			$allowed = array_intersect_key(
				$allowed,
				array_flip($profileCalendarIds)
			);
		}

		if ($allowed === [])
		{
			return $this->calendars = [];
		}

		$component = $this->availability->boot();

		/*
		 * DPCalendar may cache this tree before CalDAV authentication while the
		 * Joomla identity is still a guest. Apply the authenticated view levels
		 * explicitly below instead of accepting that stale access filter.
		 */
		$tree = $component->getCategory(['access' => false, 'published' => 1]);
		$root = $tree->get('root');

		if (!$root instanceof CategoryNode)
		{
			return $this->calendars = [];
		}

		$viewLevels = $user->getAuthorisedViewLevels();
		$ctags = $this->calendarState->ctags(array_keys($allowed));
		$records = [];

		foreach ($root->getChildren(true) as $category)
		{
			$id = (int) $category->id;

			if ($id < 1 || !isset($allowed[$id]) || (int) $category->published !== 1)
			{
				continue;
			}

			if (!$user->authorise('core.admin', 'com_dpcalendar')
				&& !in_array((int) $category->access, $viewLevels, true))
			{
				continue;
			}

			$params = new Registry($category->params);
			$color = $this->normalizeColor((string) $params->get('color', '3366CC'));
			$ctag = $ctags[$id] ?? CalendarStateRepository::composeCtag(
				$id,
				(string) $params->get('etag', '1'),
				0
			);
			$tokenWrite = $this->accessContext?->permission($id) === 'rw';
			$canCreate = $user->authorise(
				'core.create',
				'com_dpcalendar.category.' . $id
			);
			$canChange = $user->authorise(
				'core.edit',
				'com_dpcalendar.category.' . $id
			) || $user->authorise(
				'core.edit.own',
				'com_dpcalendar.category.' . $id
			) || $user->authorise(
				'core.delete',
				'com_dpcalendar.category.' . $id
			);
			$records[$id] = new CalendarRecord(
				$id,
				(string) $category->title,
				(string) $category->description,
				$color,
				$ctag,
				$tokenWrite && ($canCreate || $canChange)
			);
		}

		return $this->calendars = $records;
	}

	public function get(int $calendarId): ?CalendarRecord
	{
		return $this->all()[$calendarId] ?? null;
	}

	private function normalizeColor(string $color): string
	{
		$color = ltrim($color, '#');

		if (!in_array(strlen($color), [3, 6], true) || !ctype_xdigit($color))
		{
			return '3366CC';
		}

		if (strlen($color) === 3)
		{
			$color = $color[0] . $color[0]
				. $color[1] . $color[1]
				. $color[2] . $color[2];
		}

		return strtoupper($color);
	}
}
