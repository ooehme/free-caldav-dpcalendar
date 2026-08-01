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
use Joomla\CMS\User\User;
use Sabre\DAV\Exception\BadRequest;
use Sabre\DAV\Exception\Conflict;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use stdClass;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\CheckedOut;
use OliverOehme\Component\FreeCalDav\Administrator\Value\EventMutation;
use OliverOehme\Component\FreeCalDav\Administrator\Value\EventPayload;

final class EventWriter
{
	public function __construct(
		private readonly CMSApplication $application,
		private readonly CalendarExtensionAvailability $availability,
		private readonly CalendarProvider $calendars,
		private readonly EventProvider $events,
		private readonly AccessContext $accessContext,
		private readonly ComponentParameters $parameters,
		private readonly UidCodec $uidCodec,
		private readonly EventPayloadMapper $payloadMapper,
		private readonly CalendarStateRepository $calendarState
	) {
	}

	public function create(int $calendarId, string $objectUri, string $calendarData): string
	{
		$this->assertTokenWriteAccess($calendarId);

		if (!$this->user()->authorise(
			'core.create',
			'com_dpcalendar.category.' . $calendarId
		))
		{
			throw new Forbidden('DPCalendar does not allow event creation.');
		}

		$payload = $this->payloadMapper->parse($calendarData);
		$uid = $this->uidCodec->normalize($payload->uid);

		if (!hash_equals($this->uidCodec->resourceName($uid, 0), $objectUri))
		{
			throw new Conflict('The calendar object URI must match its UID.');
		}

		if ($this->events->findByUid($uid) !== null)
		{
			throw new Conflict('An event with this UID already exists.');
		}

		$data = $this->mutationData($payload->master, null, $calendarId, $uid);
		$data['state'] = 1;
		$eventId = $this->save($data);

		try
		{
			$this->saveExceptions($payload, $calendarId, $eventId);
		}
		finally
		{
			$this->calendarState->bump($calendarId);
		}

		return $this->etag($calendarId, $eventId);
	}

	public function update(
		int $calendarId,
		string $objectUri,
		string $calendarData
	): string {
		$this->assertTokenWriteAccess($calendarId);
		$resource = $this->events->get($calendarId, $objectUri);

		if ($resource === null)
		{
			throw new NotFound('Calendar object not found.');
		}

		$event = $this->event((int) $resource['id']);
		$this->assertEditable($calendarId, $event);
		$payload = $this->payloadMapper->parse($calendarData);
		$uid = $this->uidCodec->normalize($payload->uid);

		if (!hash_equals($this->uidCodec->normalize((string) $event->uid), $uid))
		{
			throw new Conflict('The UID of an existing event cannot be changed.');
		}

		$data = $this->mutationData($payload->master, $event, $calendarId, $uid);
		$eventId = $this->save($data);

		try
		{
			$this->saveExceptions($payload, $calendarId, $eventId);
		}
		finally
		{
			$this->calendarState->bump($calendarId);
		}

		return $this->etag($calendarId, $eventId);
	}

	public function delete(int $calendarId, string $objectUri): void
	{
		$this->assertTokenWriteAccess($calendarId);
		$resource = $this->events->get($calendarId, $objectUri);

		if ($resource === null)
		{
			throw new NotFound('Calendar object not found.');
		}

		$event = $this->event((int) $resource['id']);
		$this->assertDeletable($calendarId, $event);
		$component = $this->availability->boot();
		$table = $component->getMVCFactory()->createTable('Event', 'Administrator');

		if (!$table->load((int) $event->id)
			|| (int) ($table->catid ?? 0) !== $calendarId)
		{
			throw new NotFound('DPCalendar event not found.');
		}

		if (!$table->delete((int) $event->id))
		{
			throw new BadRequest('DPCalendar could not delete the event.');
		}

		$this->calendarState->bump($calendarId);
		$this->events->clear($calendarId);
	}

	public function move(
		int $sourceCalendarId,
		string $sourceObjectUri,
		int $targetCalendarId,
		string $targetObjectUri
	): void {
		if ($sourceCalendarId === $targetCalendarId)
		{
			throw new Conflict('The source and target calendars must be different.');
		}

		if (!hash_equals($sourceObjectUri, $targetObjectUri))
		{
			throw new Conflict('The calendar object URI cannot be changed during a move.');
		}

		$this->assertTokenWriteAccess($sourceCalendarId);
		$this->assertTokenWriteAccess($targetCalendarId);
		$resource = $this->events->get($sourceCalendarId, $sourceObjectUri);

		if ($resource === null)
		{
			throw new NotFound('Calendar object not found.');
		}

		$event = $this->event((int) $resource['id']);
		$this->assertDeletable($sourceCalendarId, $event);

		if (!$this->user()->authorise(
			'core.create',
			'com_dpcalendar.category.' . $targetCalendarId
		))
		{
			throw new Forbidden('DPCalendar does not allow event creation in the target calendar.');
		}

		$component = $this->availability->boot();
		$table = $component->getMVCFactory()->createTable('Event', 'Administrator');

		if (!$table->load((int) $event->id)
			|| (int) ($table->catid ?? 0) !== $sourceCalendarId)
		{
			throw new NotFound('DPCalendar event not found.');
		}

		$table->catid = $targetCalendarId;

		if (!$table->store())
		{
			throw new BadRequest('DPCalendar could not move the event.');
		}

		$this->calendarState->bump($sourceCalendarId, $targetCalendarId);
		$this->events->clear($sourceCalendarId);
		$this->events->clear($targetCalendarId);
	}

	private function assertTokenWriteAccess(int $calendarId): void
	{
		if ($this->calendars->get($calendarId) === null
			|| $this->accessContext->permission($calendarId) !== 'rw')
		{
			throw new Forbidden('This device has read-only access to the calendar.');
		}
	}

	private function assertEditable(int $calendarId, stdClass $event): void
	{
		$this->assertUnlocked($event);
		$user = $this->user();
		$asset = 'com_dpcalendar.category.' . $calendarId;
		$canEdit = $user->authorise('core.edit', $asset);
		$canEditOwn = $user->authorise('core.edit.own', $asset)
			&& (int) $event->created_by === (int) $user->id;

		if (!$canEdit && !$canEditOwn)
		{
			throw new Forbidden('DPCalendar does not allow this event to be edited.');
		}
	}

	private function assertDeletable(int $calendarId, stdClass $event): void
	{
		$this->assertUnlocked($event);
		$user = $this->user();
		$asset = 'com_dpcalendar.category.' . $calendarId;
		$canDelete = $user->authorise('core.delete', $asset);

		if (!$canDelete)
		{
			throw new Forbidden('DPCalendar does not allow this event to be deleted.');
		}
	}

	private function assertUnlocked(stdClass $event): void
	{
		$checkedOut = (int) ($event->checked_out ?? 0);

		if ($checkedOut > 0 && $checkedOut !== (int) $this->user()->id)
		{
			throw new CheckedOut(
				'The DPCalendar event is checked out by Joomla user ' . $checkedOut . '.'
			);
		}
	}

	private function user(): User
	{
		$user = $this->application->getIdentity();

		if (!$user instanceof User || $user->guest === 1)
		{
			throw new Forbidden('Authentication is required.');
		}

		return $user;
	}

	private function event(int $eventId): stdClass
	{
		$model = $this->availability->boot()
			->getMVCFactory()
			->createModel('Event', 'Administrator', ['ignore_request' => true]);
		$event = $model->getItem($eventId);

		if (!$event instanceof stdClass || (int) ($event->id ?? 0) < 1)
		{
			throw new NotFound('DPCalendar event not found.');
		}

		return $event;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function mutationData(
		EventMutation $mutation,
		?stdClass $event,
		int $calendarId,
		string $uid
	): array {
		return [
			'id' => (int) ($event->id ?? 0),
			'catid' => $calendarId,
			'uid' => $uid,
			'title' => $mutation->title,
			'description' => $mutation->description,
			'start_date' => $mutation->startDate,
			'end_date' => $mutation->endDate,
			'all_day' => $mutation->allDay ? 1 : 0,
			'show_end_time' => $mutation->showEndTime ? 1 : 0,
			'rrule' => $mutation->rrule,
			'exdates' => $mutation->exdates,
			'url' => $mutation->url,
			'color' => $mutation->color,
			'location_ids' => $this->locationIds($mutation, $event),
			'host_ids' => array_values(
				array_filter(array_map('intval', (array) ($event->host_ids ?? [])))
			),
		];
	}

	/**
	 * @return int[]
	 */
	private function locationIds(EventMutation $mutation, ?stdClass $event): array
	{
		if ($mutation->location === null || trim($mutation->location) === '')
		{
			return [];
		}

		$factory = $this->availability->boot()->getMVCFactory();
		$geoModel = $factory->createModel('Geo', 'Administrator', ['ignore_request' => true]);
		$existingIds = array_values(
			array_filter(array_map('intval', (array) ($event->location_ids ?? [])))
		);

		if ($existingIds !== [])
		{
			$existing = $geoModel->getLocations($existingIds);

			if ($this->locationsMatch($mutation, $existing, $geoModel))
			{
				return $existingIds;
			}
		}

		$model = $factory->createModel(
			'Locations',
			'Administrator',
			['ignore_request' => true]
		);
		$model->getState();
		$model->setState('list.limit', 10000);
		$locations = $model->getItems();

		foreach (is_array($locations) ? $locations : [] as $location)
		{
			if ($location instanceof stdClass
				&& $this->locationsMatch($mutation, [$location], $geoModel))
			{
				return [(int) $location->id];
			}
		}

		throw new BadRequest(
			'LOCATION must reference an existing DPCalendar location.'
		);
	}

	/**
	 * @param   stdClass[]  $locations  DPCalendar locations.
	 */
	private function locationsMatch(
		EventMutation $mutation,
		array $locations,
		object $geoModel
	): bool {
		if ($locations === [])
		{
			return false;
		}

		if ($mutation->geo !== null)
		{
			$first = reset($locations);

			if ($first instanceof stdClass
				&& abs((float) ($first->latitude ?? 0) - $mutation->geo['latitude']) < 0.000001
				&& abs((float) ($first->longitude ?? 0) - $mutation->geo['longitude']) < 0.000001)
			{
				return true;
			}
		}

		$needle = $this->normalizeLocation((string) $mutation->location);
		$formatted = $this->normalizeLocation((string) $geoModel->format($locations));

		if ($needle === $formatted)
		{
			return true;
		}

		foreach ($locations as $location)
		{
			if ($needle === $this->normalizeLocation((string) ($location->title ?? ''))
				|| $needle === $this->normalizeLocation((string) ($location->alias ?? '')))
			{
				return true;
			}
		}

		return false;
	}

	private function normalizeLocation(string $value): string
	{
		$value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

		return mb_strtolower($value);
	}

	private function save(array $data): int
	{
		$model = $this->formModel();

		if (!$model->save($data))
		{
			$error = method_exists($model, 'getError') ? (string) $model->getError() : '';

			throw new BadRequest(
				$error !== '' ? $error : 'DPCalendar could not save the event.'
			);
		}

		$eventId = (int) $model->getState('event.id');

		if ($eventId < 1)
		{
			throw new BadRequest('DPCalendar did not return a saved event ID.');
		}

		return $eventId;
	}

	private function formModel(): object
	{
		$model = $this->availability->boot()
			->getMVCFactory()
			->createModel(
				'Form',
				'Site',
				[
					'ignore_request' => true,
					'event_before_save' => 'nooperationtocatch',
					'event_after_save' => 'nooperationtocatch',
					'event_before_delete' => 'nooperationtocatch',
					'event_after_delete' => 'nooperationtocatch',
				]
			);
		$model->getState();

		return $model;
	}

	private function saveExceptions(
		EventPayload $payload,
		int $calendarId,
		int $eventId
	): void {
		if ($payload->exceptions === [])
		{
			return;
		}

		$children = [];

		foreach ($this->children($calendarId, $eventId) as $child)
		{
			if ($child instanceof stdClass && (string) ($child->recurrence_id ?? '') !== '')
			{
				$children[(string) $child->recurrence_id] = $child;
			}
		}

		sleep(1);

		foreach ($payload->exceptions as $recurrenceId => $mutation)
		{
			$child = $children[$recurrenceId] ?? null;

			if (!$child instanceof stdClass)
			{
				throw new BadRequest(
					'DPCalendar could not resolve recurrence exception ' . $recurrenceId . '.'
				);
			}

			$data = $this->mutationData(
				$mutation,
				$this->event((int) $child->id),
				$calendarId,
				$this->uidCodec->normalize($payload->uid)
			);
			$data['original_id'] = $eventId;
			$data['recurrence_id'] = $recurrenceId;
			$data['rrule'] = null;
			$data['exdates'] = [];
			$this->save($data);
		}
	}

	/**
	 * @return stdClass[]
	 */
	private function children(int $calendarId, int $eventId): array
	{
		$model = $this->availability->boot()
			->getMVCFactory()
			->createModel('Events', 'Site', ['ignore_request' => true]);
		$model->setState('category.id', $calendarId);
		$model->setState('category.recursive', false);
		$model->setState('list.limit', $this->parameters->objectLimit());
		$model->setState('filter.ongoing', true);
		$model->setState('filter.state', 1);
		$model->setState('filter.expand', true);
		$model->setState('filter.children', $eventId);
		$model->setState('list.start-date', '0');
		$model->setState('list.end-date', '2038-01-01 00:00:00');
		$events = $model->getItems();

		return is_array($events) ? $events : [];
	}

	private function etag(int $calendarId, int $eventId): string
	{
		$this->events->clear($calendarId);
		$resource = $this->events->getById($calendarId, $eventId);

		if ($resource === null)
		{
			throw new BadRequest('The saved event is not readable through DPCalendar.');
		}

		return (string) $resource['etag'];
	}
}
