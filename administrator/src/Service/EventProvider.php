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
use Joomla\CMS\Mail\MailHelper;
use stdClass;

final class EventProvider
{
	/**
	 * @var array<int, array<string, array<string, int|string>>>
	 */
	private array $cache = [];

	public function __construct(
		private readonly CMSApplication $application,
		private readonly CalendarExtensionAvailability $availability,
		private readonly CalendarProvider $calendars,
		private readonly ComponentParameters $parameters,
		private readonly UidCodec $uidCodec
	) {
	}

	/**
	 * @return array<string, array<string, int|string>>
	 */
	public function all(int $calendarId): array
	{
		if (isset($this->cache[$calendarId]))
		{
			return $this->cache[$calendarId];
		}

		if ($this->calendars->get($calendarId) === null)
		{
			return $this->cache[$calendarId] = [];
		}

		$component = $this->availability->boot();
		$model = $component->getMVCFactory()->createModel(
			'Events',
			'Site',
			['ignore_request' => true]
		);
		$this->configureModel($model, $calendarId);

		$events = $model->getItems();
		$resources = [];

		foreach (is_array($events) ? $events : [] as $event)
		{
			if (!$event instanceof stdClass || (int) ($event->original_id ?? 0) > 0)
			{
				continue;
			}

			$resource = $this->toResource($event);
			$resources[(string) $resource['uri']] = $resource;
		}

		return $this->cache[$calendarId] = $resources;
	}

	/**
	 * @return array<string, int|string>|null
	 */
	public function get(int $calendarId, string $resourceName): ?array
	{
		return $this->all($calendarId)[$resourceName] ?? null;
	}

	/**
	 * @return array<string, int|string>|null
	 */
	public function getById(int $calendarId, int $eventId): ?array
	{
		if ($this->calendars->get($calendarId) === null || $eventId < 1)
		{
			return null;
		}

		$model = $this->availability->boot()
			->getMVCFactory()
			->createModel('Event', 'Site', ['ignore_request' => true]);
		$event = $model->getItem($eventId);

		if (!$event instanceof stdClass
			|| (int) ($event->catid ?? 0) !== $calendarId
			|| (int) ($event->original_id ?? 0) > 0)
		{
			return null;
		}

		return $this->toResource($event);
	}

	/**
	 * @return array<string, int|string>|null
	 */
	public function findByUid(string $uid): ?array
	{
		$uid = $this->uidCodec->normalize($uid);

		foreach ($this->calendars->all() as $calendar)
		{
			foreach ($this->all($calendar->id) as $resource)
			{
				if (hash_equals((string) $resource['uid'], $uid))
				{
					return $resource;
				}
			}
		}

		return null;
	}

	public function clear(?int $calendarId = null): void
	{
		if ($calendarId === null)
		{
			$this->cache = [];

			return;
		}

		unset($this->cache[$calendarId]);
	}

	/**
	 * @param   object  $model  DPCalendar EventsModel.
	 */
	private function configureModel(object $model, int $calendarId): void
	{
		$model->setState('category.id', $calendarId);
		$model->setState('category.recursive', false);
		$model->setState('list.limit', $this->parameters->objectLimit());
		$model->setState('filter.ongoing', true);
		$model->setState('filter.state', 1);
		$model->setState('filter.c.published', 1);
		$model->setState('filter.publish_date', true);
		$model->setState('filter.language', $this->application->getLanguage()->getTag());
		$model->setState('filter.expand', false);
		$model->setState('list.start-date', '0');
		$model->setState('list.end-date', '2038-01-01 00:00:00');
		$model->setState('list.ordering', 'start_date');
		$model->setState('list.direction', 'asc');
	}

	/**
	 * @return array<string, int|string>
	 */
	private function toResource(stdClass $event): array
	{
		$component = $this->availability->boot();
		$icalModel = $component->getMVCFactory()->createModel(
			'Ical',
			'Administrator',
			['ignore_request' => true]
		);
		$ical = $icalModel->createIcalFromEvents([$event], false);
		$ical = MailHelper::convertRelativeToAbsoluteUrls((string) $ical);
		$ical = preg_replace(
			'/^X-HITS:[^\r\n]*(?:\r\n|\r|\n)?/mi',
			'',
			$ical
		) ?? $ical;
		$ical = preg_replace('/\r\n|\r|\n/', "\r\n", trim($ical)) . "\r\n";

		$uid = $this->uidCodec->normalize((string) ($event->uid ?? ''));
		$id = (int) ($event->id ?? 0);
		$uri = $this->uidCodec->resourceName($uid, $id);
		$modified = strtotime((string) ($event->modified ?? $event->created ?? 'now'));

		return [
			'id' => $id,
			'uri' => $uri,
			'calendarid' => 'calendar-' . (int) $event->catid,
			'lastmodified' => $modified === false ? time() : $modified,
			'etag' => '"' . hash('sha256', $ical) . '"',
			'size' => strlen($ical),
			'component' => 'vevent',
			'calendardata' => $ical,
			'uid' => $uid,
		];
	}
}
