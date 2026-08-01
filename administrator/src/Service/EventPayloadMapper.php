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

use DateTimeImmutable;
use DateTimeZone;
use Sabre\DAV\Exception\BadRequest;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;
use Sabre\VObject\Reader;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\Value\EventMutation;
use OliverOehme\Component\FreeCalDav\Administrator\Value\EventPayload;

final class EventPayloadMapper
{
	public function __construct(private readonly DateTimeZone $floatingTimezone)
	{
	}

	public function parse(string $calendarData): EventPayload
	{
		try
		{
			$calendar = Reader::read($calendarData);
		}
		catch (Throwable $exception)
		{
			throw new BadRequest('The request does not contain valid iCalendar data.', 0, $exception);
		}

		if (!$calendar instanceof VCalendar)
		{
			throw new BadRequest('Only VCALENDAR resources are supported.');
		}

		$master = null;
		$uid = null;
		$exceptions = [];

		foreach ($calendar->select('VEVENT') as $event)
		{
			if (!$event instanceof VEvent)
			{
				continue;
			}

			$eventUid = trim((string) $event->UID);

			if ($eventUid === '')
			{
				throw new BadRequest('Every VEVENT needs a UID.');
			}

			if ($uid !== null && !hash_equals($uid, $eventUid))
			{
				throw new BadRequest('All VEVENT components in one resource need the same UID.');
			}

			$uid = $eventUid;
			$mutation = $this->mutation($event);

			if ($mutation->recurrenceId === null)
			{
				if ($master !== null)
				{
					throw new BadRequest('A calendar resource can contain only one master VEVENT.');
				}

				$master = $mutation;

				continue;
			}

			if (isset($exceptions[$mutation->recurrenceId]))
			{
				throw new BadRequest('A recurrence exception occurs more than once.');
			}

			$exceptions[$mutation->recurrenceId] = $mutation;
		}

		if ($uid === null || !$master instanceof EventMutation)
		{
			throw new BadRequest('A master VEVENT is required.');
		}

		if ($exceptions !== [] && $master->rrule === null)
		{
			throw new BadRequest('RECURRENCE-ID components require a recurring master event.');
		}

		return new EventPayload($uid, $master, $exceptions);
	}

	private function mutation(VEvent $event): EventMutation
	{
		if (!$event->DTSTART instanceof DateTimeProperty)
		{
			throw new BadRequest('VEVENT requires a valid DTSTART.');
		}

		if ($event->select('RDATE') !== [])
		{
			throw new BadRequest('RDATE recurrences are not supported by DPCalendar.');
		}

		foreach ($event->getComponents() as $component)
		{
			if (strtoupper((string) $component->name) !== 'VALARM')
			{
				throw new BadRequest(
					'Only VALARM is allowed as a nested VEVENT component.'
				);
			}
		}

		$allDay = !$event->DTSTART->hasTime();
		$start = $event->DTSTART->getDateTime($this->floatingTimezone);

		if (!$start instanceof DateTimeImmutable)
		{
			throw new BadRequest('VEVENT contains an invalid DTSTART.');
		}

		$hasEnd = $event->DTEND instanceof DateTimeProperty || isset($event->DURATION);
		$end = $this->endDate($event, $start, $allDay);

		if ($end < $start)
		{
			throw new BadRequest('DTEND must not be earlier than DTSTART.');
		}

		$recurrenceId = null;

		if ($event->{'RECURRENCE-ID'} instanceof DateTimeProperty)
		{
			if (isset($event->{'RECURRENCE-ID'}['RANGE']))
			{
				throw new BadRequest('RANGE recurrence updates are not supported.');
			}

			$recurrenceDate = $event->{'RECURRENCE-ID'}->getDateTime(
				$this->floatingTimezone
			);

			if (!$recurrenceDate instanceof DateTimeImmutable)
			{
				throw new BadRequest('VEVENT contains an invalid RECURRENCE-ID.');
			}

			$recurrenceId = $event->{'RECURRENCE-ID'}->hasTime()
				? $recurrenceDate->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z')
				: $recurrenceDate->format('Ymd');
		}

		$rrule = isset($event->RRULE) ? trim((string) $event->RRULE) : null;

		if ($recurrenceId !== null && $rrule !== null && $rrule !== '')
		{
			throw new BadRequest('A recurrence exception must not contain RRULE.');
		}

		$color = ltrim(trim((string) ($event->{'X-COLOR'} ?? '')), '#');

		if ($color !== '' && (strlen($color) !== 6 || !ctype_xdigit($color)))
		{
			throw new BadRequest('X-COLOR must contain a six-digit hexadecimal color.');
		}

		return new EventMutation(
			trim((string) ($event->SUMMARY ?? '')) ?: '(no title)',
			(string) ($event->DESCRIPTION ?? ''),
			$this->sqlDate($start, $allDay),
			$this->sqlDate($end, $allDay),
			$allDay,
			$rrule === '' ? null : $rrule,
			$this->exdates($event),
			trim((string) ($event->URL ?? '')),
			strtoupper($color),
			isset($event->{'X-SHOW-END-TIME'})
				? (bool) (int) (string) $event->{'X-SHOW-END-TIME'}
				: $hasEnd,
			isset($event->LOCATION) ? trim((string) $event->LOCATION) : null,
			$this->geo($event),
			$recurrenceId
		);
	}

	private function endDate(
		VEvent $event,
		DateTimeImmutable $start,
		bool $allDay
	): DateTimeImmutable {
		if ($event->DTEND instanceof DateTimeProperty)
		{
			$end = $event->DTEND->getDateTime($this->floatingTimezone);
		}
		elseif (isset($event->DURATION))
		{
			$end = $start->add(DateTimeParser::parseDuration((string) $event->DURATION));
		}
		else
		{
			$end = $allDay ? $start->modify('+1 day') : $start;
		}

		if (!$end instanceof DateTimeImmutable)
		{
			throw new BadRequest('VEVENT contains an invalid end date.');
		}

		return $allDay ? $end->modify('-1 day') : $end;
	}

	/**
	 * @return array<int, array{date: string}>
	 */
	private function exdates(VEvent $event): array
	{
		$dates = [];

		foreach ($event->select('EXDATE') as $property)
		{
			if (!$property instanceof DateTimeProperty)
			{
				continue;
			}

			foreach ($property->getDateTimes($this->floatingTimezone) as $date)
			{
				$dates[$date->format('Y-m-d')] = ['date' => $date->format('Y-m-d')];
			}
		}

		return array_values($dates);
	}

	/**
	 * @return array{latitude: float, longitude: float}|null
	 */
	private function geo(VEvent $event): ?array
	{
		if (!isset($event->GEO))
		{
			return null;
		}

		$parts = explode(';', (string) $event->GEO);

		if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1]))
		{
			throw new BadRequest('GEO must contain latitude and longitude.');
		}

		return [
			'latitude' => (float) $parts[0],
			'longitude' => (float) $parts[1],
		];
	}

	private function sqlDate(DateTimeImmutable $date, bool $allDay): string
	{
		if ($allDay)
		{
			return $date->format('Y-m-d 00:00:00');
		}

		return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}
}
