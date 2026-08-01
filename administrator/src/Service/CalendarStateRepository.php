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

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Throwable;

final class CalendarStateRepository
{
	public function __construct(private readonly DatabaseInterface $database)
	{
	}

	public function bump(int ...$calendarIds): void
	{
		$calendarIds = array_values(
			array_unique(array_filter($calendarIds, static fn (int $id): bool => $id > 0))
		);

		if ($calendarIds === [])
		{
			return;
		}

		$table = $this->database->quoteName('#__freecaldav_calendar_state');
		$calendarIdColumn = $this->database->quoteName('calendar_id');
		$revisionColumn = $this->database->quoteName('revision');
		$modifiedColumn = $this->database->quoteName('modified');
		$this->database->transactionStart();

		try
		{
			foreach ($calendarIds as $calendarId)
			{
				$query = 'INSERT INTO ' . $table
					. ' (' . $calendarIdColumn . ', ' . $revisionColumn . ', '
					. $modifiedColumn . ') VALUES (' . $calendarId
					. ', 1, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE '
					. $revisionColumn . ' = ' . $revisionColumn . ' + 1, '
					. $modifiedColumn . ' = CURRENT_TIMESTAMP';
				$this->database->setQuery($query)->execute();
			}

			$this->database->transactionCommit();
		}
		catch (Throwable $exception)
		{
			$this->database->transactionRollback();

			throw $exception;
		}
	}

	/**
	 * @param   int[]  $calendarIds
	 *
	 * @return array<int, string>
	 */
	public function ctags(array $calendarIds): array
	{
		$calendarIds = array_values(
			array_unique(
				array_filter(
					array_map('intval', $calendarIds),
					static fn (int $id): bool => $id > 0
				)
			)
		);

		if ($calendarIds === [])
		{
			return [];
		}

		$query = $this->database->getQuery(true)
			->select(
				[
					$this->database->quoteName('c.id'),
					$this->database->quoteName('c.params'),
					'COALESCE(' . $this->database->quoteName('s.revision') . ', 0) AS '
						. $this->database->quoteName('revision'),
				]
			)
			->from($this->database->quoteName('#__categories', 'c'))
			->leftJoin(
				$this->database->quoteName('#__freecaldav_calendar_state', 's')
				. ' ON ' . $this->database->quoteName('s.calendar_id')
				. ' = ' . $this->database->quoteName('c.id')
			)
			->where(
				$this->database->quoteName('c.extension')
				. ' = ' . $this->database->quote('com_dpcalendar')
			)
			->where(
				$this->database->quoteName('c.id')
				. ' IN (' . implode(',', $calendarIds) . ')'
			);
		$rows = $this->database->setQuery($query)->loadObjectList();
		$ctags = [];

		foreach ($rows as $row)
		{
			$id = (int) $row->id;
			$params = new Registry((string) $row->params);
			$ctags[$id] = self::composeCtag(
				$id,
				(string) $params->get('etag', '1'),
				(int) $row->revision
			);
		}

		return $ctags;
	}

	public static function composeCtag(
		int $calendarId,
		string $externalRevision,
		int $internalRevision
	): string {
		return hash(
			'sha256',
			'freecaldav:v1:' . $calendarId . ':'
			. $externalRevision . ':' . $internalRevision
		);
	}
}
