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

use Sabre\CalDAV\Backend\AbstractBackend;
use Sabre\CalDAV\Plugin;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\PropPatch;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarProvider;
use OliverOehme\Component\FreeCalDav\Administrator\Service\EventProvider;
use OliverOehme\Component\FreeCalDav\Administrator\Service\EventWriter;

final class CalendarBackend extends AbstractBackend
{
	public function __construct(
		private readonly CalendarProvider $calendars,
		private readonly EventProvider $events,
		private readonly EventWriter $writer
	) {
	}

	public function getCalendarsForUser($principalUri)
	{
		$result = [];

		foreach ($this->calendars->all() as $calendar)
		{
			$properties = [
				'id' => $calendar->uri(),
				'uri' => $calendar->uri(),
				'principaluri' => $principalUri,
				'{DAV:}displayname' => $calendar->name,
				'{' . Plugin::NS_CALENDARSERVER . '}getctag'
					=> $calendar->ctag,
				'{' . Plugin::NS_CALDAV . '}calendar-description' => $calendar->description,
				'{' . Plugin::NS_CALDAV . '}supported-calendar-component-set'
					=> new SupportedCalendarComponentSet(['VEVENT']),
				'{http://apple.com/ns/ical/}calendar-color' => '#' . $calendar->color . 'FF',
				'{http://apple.com/ns/ical/}calendar-order' => 1,
			];

			if (!$calendar->writable)
			{
				$properties['{http://sabredav.org/ns}read-only'] = 1;
			}

			$result[] = $properties;
		}

		return $result;
	}

	public function createCalendar($principalUri, $calendarUri, array $properties)
	{
		throw new Forbidden('Calendars are read-only.');
	}

	public function updateCalendar($calendarId, PropPatch $propPatch)
	{
		throw new Forbidden('Calendars are read-only.');
	}

	public function deleteCalendar($calendarId)
	{
		throw new Forbidden('Calendars are read-only.');
	}

	public function getCalendarObjects($calendarId)
	{
		$id = $this->calendarId($calendarId);

		return $id === null ? [] : array_values($this->events->all($id));
	}

	public function getCalendarObject($calendarId, $objectUri)
	{
		$id = $this->calendarId($calendarId);

		return $id === null ? null : $this->events->get($id, (string) $objectUri);
	}

	public function getMultipleCalendarObjects($calendarId, array $uris)
	{
		$id = $this->calendarId($calendarId);

		if ($id === null)
		{
			return [];
		}

		$objects = [];

		foreach ($uris as $uri)
		{
			$object = $this->events->get($id, (string) $uri);

			if ($object !== null)
			{
				$objects[] = $object;
			}
		}

		return $objects;
	}

	public function calendarQuery($calendarId, array $filters)
	{
		return parent::calendarQuery($calendarId, $filters);
	}

	public function createCalendarObject($calendarId, $objectUri, $calendarData)
	{
		$id = $this->calendarId($calendarId);

		if ($id === null)
		{
			throw new Forbidden('The DPCalendar calendar is not available.');
		}

		return $this->writer->create($id, (string) $objectUri, (string) $calendarData);
	}

	public function updateCalendarObject($calendarId, $objectUri, $calendarData)
	{
		$id = $this->calendarId($calendarId);

		if ($id === null)
		{
			throw new Forbidden('The DPCalendar calendar is not available.');
		}

		return $this->writer->update($id, (string) $objectUri, (string) $calendarData);
	}

	public function deleteCalendarObject($calendarId, $objectUri)
	{
		$id = $this->calendarId($calendarId);

		if ($id === null)
		{
			throw new Forbidden('The DPCalendar calendar is not available.');
		}

		$this->writer->delete($id, (string) $objectUri);
	}

	public function moveCalendarObject(
		$sourceCalendarId,
		$sourceObjectUri,
		$targetCalendarId,
		$targetObjectUri
	): void {
		$sourceId = $this->calendarId($sourceCalendarId);
		$targetId = $this->calendarId($targetCalendarId);

		if ($sourceId === null || $targetId === null)
		{
			throw new Forbidden('The DPCalendar calendar is not available.');
		}

		$this->writer->move(
			$sourceId,
			(string) $sourceObjectUri,
			$targetId,
			(string) $targetObjectUri
		);
	}

	public function getCalendarObjectByUID($principalUri, $uid)
	{
		$resource = $this->events->findByUid((string) $uid);

		if ($resource !== null)
		{
			return (string) $resource['calendarid'] . '/' . $resource['uri'];
		}

		return null;
	}

	private function calendarId(mixed $calendarId): ?int
	{
		if (!is_string($calendarId)
			|| preg_match('/^calendar-([1-9][0-9]*)$/', $calendarId, $matches) !== 1)
		{
			return null;
		}

		$id = (int) $matches[1];

		return $this->calendars->get($id) === null ? null : $id;
	}

}
