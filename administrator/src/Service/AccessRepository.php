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
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

final class AccessRepository
{
	public function __construct(private readonly DatabaseInterface $database)
	{
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function profiles(): array
	{
		$query = $this->database->getQuery(true)
			->select([
				$this->database->quoteName('p.id'),
				$this->database->quoteName('p.user_id'),
				$this->database->quoteName('p.name'),
				$this->database->quoteName('p.enabled'),
				$this->database->quoteName('p.created'),
				$this->database->quoteName('p.modified'),
				$this->database->quoteName('u.name', 'user_name'),
				$this->database->quoteName('u.username'),
				$this->database->quoteName('u.email'),
				$this->database->quoteName('u.block'),
				]
			)
			->from($this->database->quoteName('#__freecaldav_profiles', 'p'))
			->leftJoin(
				$this->database->quoteName('#__users', 'u')
				. ' ON ' . $this->database->quoteName('u.id')
				. ' = ' . $this->database->quoteName('p.user_id')
			)
			->order($this->database->quoteName('u.name') . ' ASC');

		$profiles = $this->database->setQuery($query)->loadAssocList();

		foreach ($profiles as &$profile)
		{
			$profile['calendar_ids'] = array_keys(
				$this->profileCalendarPermissions((int) $profile['id'])
			);
			$profile['tokens'] = $this->tokens((int) $profile['id']);
		}

		return $profiles;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function profile(int $profileId): ?array
	{
		$query = $this->database->getQuery(true)
			->select([
				$this->database->quoteName('p.id'),
				$this->database->quoteName('p.user_id'),
				$this->database->quoteName('p.name'),
				$this->database->quoteName('p.enabled'),
				$this->database->quoteName('p.created'),
				$this->database->quoteName('p.modified'),
				$this->database->quoteName('u.name', 'user_name'),
				$this->database->quoteName('u.username'),
				$this->database->quoteName('u.email'),
				$this->database->quoteName('u.block'),
				]
			)
			->from($this->database->quoteName('#__freecaldav_profiles', 'p'))
			->leftJoin(
				$this->database->quoteName('#__users', 'u')
				. ' ON ' . $this->database->quoteName('u.id')
				. ' = ' . $this->database->quoteName('p.user_id')
			)
			->where($this->database->quoteName('p.id') . ' = ' . $profileId);

		$profile = $this->database->setQuery($query)->loadAssoc();

		if (!is_array($profile))
		{
			return null;
		}

		$profile['calendar_ids'] = array_keys(
			$this->profileCalendarPermissions($profileId)
		);

		return $profile;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function profileForUser(int $userId): ?array
	{
		$query = $this->database->getQuery(true)
			->select([
				$this->database->quoteName('id'),
				$this->database->quoteName('enabled'),
				]
			)
			->from($this->database->quoteName('#__freecaldav_profiles'))
			->where($this->database->quoteName('user_id') . ' = ' . $userId);
		$profile = $this->database->setQuery($query)->loadAssoc();

		if (!is_array($profile))
		{
			return null;
		}

		$profile['calendar_permissions'] = $this->profileCalendarPermissions(
			(int) $profile['id']
		);

		return $profile;
	}

	/**
	 * @param   int[]  $calendarIds  Released calendar IDs.
	 */
	public function saveProfile(
		int $profileId,
		int $userId,
		string $name,
		array $calendarIds,
		bool $enabled
	): int {
		$this->assertUserExists($userId);
		$this->assertUniqueUser($userId, $profileId);
		$now = $this->now();
		$this->database->transactionStart();

		try
		{
			if ($profileId > 0)
			{
				if ($this->profile($profileId) === null)
				{
					throw new RuntimeException(
						Text::_('COM_FREECALDAV_ERROR_PROFILE_MISSING')
					);
				}

				$profile = (object) [
					'id' => $profileId,
					'user_id' => $userId,
					'name' => $name,
					'enabled' => $enabled ? 1 : 0,
					'modified' => $now,
				];
				$this->database->updateObject(
					'#__freecaldav_profiles',
					$profile,
					'id'
				);
			}
			else
			{
				$profile = (object) [
					'user_id' => $userId,
					'name' => $name,
					'enabled' => $enabled ? 1 : 0,
					'created' => $now,
				];
				$this->database->insertObject(
					'#__freecaldav_profiles',
					$profile,
					'id'
				);
				$profileId = (int) $profile->id;
			}

			$this->replaceProfileCalendars($profileId, $calendarIds);
			$this->removeUnavailableTokenCalendars($profileId, $calendarIds);
			$this->database->transactionCommit();
		}
		catch (Throwable $exception)
		{
			$this->database->transactionRollback();

			throw $exception;
		}

		return $profileId;
	}

	public function deleteProfile(int $profileId): void
	{
		$tokenIds = array_column($this->tokens($profileId), 'id');
		$this->database->transactionStart();

		try
		{
			if ($tokenIds !== [])
			{
				$query = $this->database->getQuery(true)
					->delete($this->database->quoteName('#__freecaldav_token_calendars'))
					->where(
						$this->database->quoteName('token_id')
						. ' IN (' . implode(',', array_map('intval', $tokenIds)) . ')'
					);
				$this->database->setQuery($query)->execute();
			}

			foreach ([
					['#__freecaldav_tokens', 'profile_id'],
					['#__freecaldav_profile_calendars', 'profile_id'],
					['#__freecaldav_profiles', 'id'],
				] as [$table, $column]
			)
			{
				$query = $this->database->getQuery(true)
					->delete($this->database->quoteName($table))
					->where($this->database->quoteName($column) . ' = ' . $profileId);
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
	 * @return array<int, array<string, mixed>>
	 */
	public function tokens(int $profileId): array
	{
		$query = $this->database->getQuery(true)
			->select([
				$this->database->quoteName('id'),
				$this->database->quoteName('name'),
				$this->database->quoteName('created'),
				$this->database->quoteName('last_used'),
				]
			)
			->from($this->database->quoteName('#__freecaldav_tokens'))
			->where($this->database->quoteName('profile_id') . ' = ' . $profileId)
			->order($this->database->quoteName('created') . ' DESC');
		$tokens = $this->database->setQuery($query)->loadAssocList();

		foreach ($tokens as &$token)
		{
			$token['calendar_permissions'] = $this->tokenCalendarPermissions(
				(int) $token['id']
			);
		}

		return $tokens;
	}

	/**
	 * @param   array<int, string>  $calendarPermissions  Permission by calendar ID.
	 */
	public function createToken(
		int $profileId,
		string $name,
		array $calendarPermissions
	): string {
		$profile = $this->profile($profileId);

		if ($profile === null || !(bool) $profile['enabled'])
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_PROFILE_DISABLED')
			);
		}

		$allowed = array_flip(array_map('intval', $profile['calendar_ids']));
		$permissions = [];

		foreach ($calendarPermissions as $calendarId => $permission)
		{
			$calendarId = (int) $calendarId;

			if ($calendarId > 0 && isset($allowed[$calendarId]))
			{
				$permissions[$calendarId] = $permission === 'rw' ? 'rw' : 'ro';
			}
		}

		if ($permissions === [])
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_DEVICE_CALENDAR_REQUIRED')
			);
		}

		$selector = $this->base64Url(random_bytes(12));
		$token = $selector . '.' . $this->base64Url(random_bytes(32));
		$record = (object) [
			'profile_id' => $profileId,
			'name' => $name,
			'selector' => $selector,
			'token_hash' => hash('sha256', $token),
			'created' => $this->now(),
		];
		$this->database->transactionStart();

		try
		{
			$this->database->insertObject('#__freecaldav_tokens', $record, 'id');
			$this->insertTokenCalendars((int) $record->id, $permissions);
			$this->database->transactionCommit();
		}
		catch (Throwable $exception)
		{
			$this->database->transactionRollback();

			throw $exception;
		}

		return $token;
	}

	public function revokeToken(int $profileId, int $tokenId): void
	{
		$query = $this->database->getQuery(true)
			->select('COUNT(*)')
			->from($this->database->quoteName('#__freecaldav_tokens'))
			->where($this->database->quoteName('id') . ' = ' . $tokenId)
			->where($this->database->quoteName('profile_id') . ' = ' . $profileId);

		if ((int) $this->database->setQuery($query)->loadResult() < 1)
		{
			return;
		}

		$this->database->transactionStart();

		try
		{
			$query = $this->database->getQuery(true)
				->delete($this->database->quoteName('#__freecaldav_token_calendars'))
				->where($this->database->quoteName('token_id') . ' = ' . $tokenId);
			$this->database->setQuery($query)->execute();

			$query = $this->database->getQuery(true)
				->delete($this->database->quoteName('#__freecaldav_tokens'))
				->where($this->database->quoteName('id') . ' = ' . $tokenId)
				->where($this->database->quoteName('profile_id') . ' = ' . $profileId);
			$this->database->setQuery($query)->execute();
			$this->database->transactionCommit();
		}
		catch (Throwable $exception)
		{
			$this->database->transactionRollback();

			throw $exception;
		}
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function authenticateToken(string $token): ?array
	{
		$selector = str_contains($token, '.') ? strstr($token, '.', true) : null;
		$candidateHash = hash('sha256', $token);
		$query = $this->database->getQuery(true)
			->select([
				$this->database->quoteName('t.id', 'token_id'),
				$this->database->quoteName('t.token_hash'),
				$this->database->quoteName('t.profile_id'),
				$this->database->quoteName('p.user_id'),
				$this->database->quoteName('p.enabled'),
				]
			)
			->from($this->database->quoteName('#__freecaldav_tokens', 't'))
			->innerJoin(
				$this->database->quoteName('#__freecaldav_profiles', 'p')
				. ' ON ' . $this->database->quoteName('p.id')
				. ' = ' . $this->database->quoteName('t.profile_id')
			);

		if (is_string($selector) && $selector !== '')
		{
			$query->where(
				$this->database->quoteName('t.selector')
				. ' = ' . $this->database->quote($selector)
			);
		}
		else
		{
			$query->where($this->database->quoteName('t.selector') . ' IS NULL')
				->where(
					$this->database->quoteName('t.token_hash')
					. ' = ' . $this->database->quote($candidateHash)
				);
		}

		$record = $this->database->setQuery($query, 0, 1)->loadAssoc();

		if (!is_array($record)
			|| !(bool) $record['enabled']
			|| !hash_equals((string) $record['token_hash'], $candidateHash))
		{
			return null;
		}

		$permissions = $this->tokenCalendarPermissions((int) $record['token_id']);

		if ($permissions === [] && $selector === null)
		{
			$permissions = $this->profileCalendarPermissions(
				(int) $record['profile_id']
			);
		}

		$this->touchToken((int) $record['token_id']);

		return [
			'token_id' => (int) $record['token_id'],
			'profile_id' => (int) $record['profile_id'],
			'user_id' => (int) $record['user_id'],
			'calendar_permissions' => $permissions,
			'legacy' => $selector === null,
		];
	}

	public function profileCount(): int
	{
		$query = $this->database->getQuery(true)
			->select('COUNT(*)')
			->from($this->database->quoteName('#__freecaldav_profiles'))
			->where($this->database->quoteName('enabled') . ' = 1');

		return (int) $this->database->setQuery($query)->loadResult();
	}

	public function tokenCount(): int
	{
		$query = $this->database->getQuery(true)
			->select('COUNT(*)')
			->from($this->database->quoteName('#__freecaldav_tokens', 't'))
			->innerJoin(
				$this->database->quoteName('#__freecaldav_profiles', 'p')
				. ' ON ' . $this->database->quoteName('p.id')
				. ' = ' . $this->database->quoteName('t.profile_id')
			)
			->where($this->database->quoteName('p.enabled') . ' = 1');

		return (int) $this->database->setQuery($query)->loadResult();
	}

	/**
	 * @return array<int, string>
	 */
	private function profileCalendarPermissions(int $profileId): array
	{
		$query = $this->database->getQuery(true)
			->select($this->database->quoteName('calendar_id'))
			->from($this->database->quoteName('#__freecaldav_profile_calendars'))
			->where($this->database->quoteName('profile_id') . ' = ' . $profileId);
		$calendarIds = $this->database->setQuery($query)->loadColumn();
		$permissions = [];

		foreach ($calendarIds as $calendarId)
		{
			$permissions[(int) $calendarId] = 'ro';
		}

		return $permissions;
	}

	/**
	 * @return array<int, string>
	 */
	private function tokenCalendarPermissions(int $tokenId): array
	{
		$query = $this->database->getQuery(true)
			->select([
				$this->database->quoteName('calendar_id'),
				$this->database->quoteName('permission'),
				]
			)
			->from($this->database->quoteName('#__freecaldav_token_calendars'))
			->where($this->database->quoteName('token_id') . ' = ' . $tokenId);
		$rows = $this->database->setQuery($query)->loadAssocList();
		$permissions = [];

		foreach ($rows as $row)
		{
			$permissions[(int) $row['calendar_id']] = $row['permission'] === 'rw'
				? 'rw'
				: 'ro';
		}

		return $permissions;
	}

	/**
	 * @param   int[]  $calendarIds  Calendar IDs.
	 */
	private function replaceProfileCalendars(int $profileId, array $calendarIds): void
	{
		$query = $this->database->getQuery(true)
			->delete($this->database->quoteName('#__freecaldav_profile_calendars'))
			->where($this->database->quoteName('profile_id') . ' = ' . $profileId);
		$this->database->setQuery($query)->execute();

		$calendarIds = array_values(array_unique(array_map('intval', $calendarIds)));

		foreach ($calendarIds as $calendarId)
		{
			$record = (object) [
				'profile_id' => $profileId,
				'calendar_id' => $calendarId,
			];
			$this->database->insertObject('#__freecaldav_profile_calendars', $record);
		}
	}

	/**
	 * @param   array<int, string>  $calendarPermissions  Permission by calendar ID.
	 */
	private function insertTokenCalendars(
		int $tokenId,
		array $calendarPermissions
	): void
	{
		foreach ($calendarPermissions as $calendarId => $permission)
		{
			$record = (object) [
				'token_id' => $tokenId,
				'calendar_id' => (int) $calendarId,
				'permission' => $permission === 'rw' ? 'rw' : 'ro',
			];
			$this->database->insertObject('#__freecaldav_token_calendars', $record);
		}
	}

	/**
	 * @param   int[]  $calendarIds  Calendar IDs.
	 */
	private function removeUnavailableTokenCalendars(
		int $profileId,
		array $calendarIds
	): void {
		$tokenIds = array_column($this->tokens($profileId), 'id');

		if ($tokenIds === [])
		{
			return;
		}

		$query = $this->database->getQuery(true)
			->delete($this->database->quoteName('#__freecaldav_token_calendars'))
			->where(
				$this->database->quoteName('token_id')
				. ' IN (' . implode(',', array_map('intval', $tokenIds)) . ')'
			);
		$calendarIds = array_values(array_unique(array_map('intval', $calendarIds)));

		if ($calendarIds !== [])
		{
			$query->where(
				$this->database->quoteName('calendar_id')
				. ' NOT IN (' . implode(',', $calendarIds) . ')'
			);
		}

		$this->database->setQuery($query)->execute();
	}

	private function assertUniqueUser(int $userId, int $profileId): void
	{
		$query = $this->database->getQuery(true)
			->select('COUNT(*)')
			->from($this->database->quoteName('#__freecaldav_profiles'))
			->where($this->database->quoteName('user_id') . ' = ' . $userId);

		if ($profileId > 0)
		{
			$query->where($this->database->quoteName('id') . ' <> ' . $profileId);
		}

		if ((int) $this->database->setQuery($query)->loadResult() > 0)
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_PROFILE_DUPLICATE')
			);
		}
	}

	private function assertUserExists(int $userId): void
	{
		$query = $this->database->getQuery(true)
			->select('COUNT(*)')
			->from($this->database->quoteName('#__users'))
			->where($this->database->quoteName('id') . ' = ' . $userId);

		if ((int) $this->database->setQuery($query)->loadResult() < 1)
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_USER_MISSING')
			);
		}
	}

	private function touchToken(int $tokenId): void
	{
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$threshold = $now->modify('-15 minutes')->format('Y-m-d H:i:s');
		$query = $this->database->getQuery(true)
			->update($this->database->quoteName('#__freecaldav_tokens'))
			->set(
				$this->database->quoteName('last_used')
				. ' = ' . $this->database->quote($now->format('Y-m-d H:i:s'))
			)
			->where($this->database->quoteName('id') . ' = ' . $tokenId)
			->where(
				'(' . $this->database->quoteName('last_used') . ' IS NULL OR '
				. $this->database->quoteName('last_used')
				. ' < ' . $this->database->quote($threshold) . ')'
			);
		$this->database->setQuery($query)->execute();
	}

	private function now(): string
	{
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
			->format('Y-m-d H:i:s');
	}

	private function base64Url(string $bytes): string
	{
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}
}
