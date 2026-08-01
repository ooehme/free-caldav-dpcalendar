<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Table\Extension;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

final class Com_FreecaldavInstallerScript
{
	private const MINIMUM_JOOMLA = '5.1.0';

	private const MINIMUM_PHP = '8.2.0';

	/**
	 * @param   string            $type    Installation type.
	 * @param   InstallerAdapter  $parent  Installer adapter.
	 */
	public function preflight(string $type, InstallerAdapter $parent): bool
	{
		if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<'))
		{
			Factory::getApplication()->enqueueMessage(
				sprintf('free-caldav-dpcalendar requires PHP %s or newer.', self::MINIMUM_PHP),
				'error'
			);

			return false;
		}

		if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<'))
		{
			Factory::getApplication()->enqueueMessage(
				sprintf('free-caldav-dpcalendar requires Joomla %s or newer.', self::MINIMUM_JOOMLA),
				'error'
			);

			return false;
		}

		foreach (['dom', 'mbstring', 'simplexml', 'xmlreader', 'xmlwriter'] as $extension)
		{
			if (!extension_loaded($extension))
			{
				Factory::getApplication()->enqueueMessage(
					sprintf('free-caldav-dpcalendar requires the PHP extension "%s".', $extension),
					'error'
				);

				return false;
			}
		}

		return true;
	}

	/**
	 * @param   string            $type    Installation type.
	 * @param   InstallerAdapter  $parent  Installer adapter.
	 */
	public function postflight(string $type, InstallerAdapter $parent): void
	{
		$this->migrateRenamedComponent();
		$this->migrateLegacyToken();

		if (ComponentHelper::isEnabled('com_dpcalendar'))
		{
			return;
		}

		Factory::getApplication()->enqueueMessage(
			'free-caldav-dpcalendar was installed, but DPCalendar is missing or disabled.',
			'warning'
		);
	}

	private function migrateRenamedComponent(): void
	{
		$database = Factory::getContainer()->get(DatabaseInterface::class);
		$tableNames = array_flip($database->getTableList());
		$legacyPrefix = $database->getPrefix() . 'dpfreecaldav_';

		if (!isset($tableNames[$legacyPrefix . 'profiles']))
		{
			return;
		}

		$statements = [
			'profiles' => 'INSERT IGNORE INTO #__freecaldav_profiles '
				. '(id, user_id, name, enabled, created, modified) '
				. 'SELECT id, user_id, name, enabled, created, modified '
				. 'FROM #__dpfreecaldav_profiles',
			'profile_calendars' => 'INSERT IGNORE INTO #__freecaldav_profile_calendars '
				. '(profile_id, calendar_id) SELECT profile_id, calendar_id '
				. 'FROM #__dpfreecaldav_profile_calendars',
			'tokens' => 'INSERT IGNORE INTO #__freecaldav_tokens '
				. '(id, profile_id, name, selector, token_hash, created, last_used) '
				. 'SELECT id, profile_id, name, selector, token_hash, created, last_used '
				. 'FROM #__dpfreecaldav_tokens',
			'token_calendars' => 'INSERT IGNORE INTO #__freecaldav_token_calendars '
				. '(token_id, calendar_id, permission) '
				. 'SELECT token_id, calendar_id, permission '
				. 'FROM #__dpfreecaldav_token_calendars',
			'calendar_state' => 'INSERT IGNORE INTO #__freecaldav_calendar_state '
				. '(calendar_id, revision, modified) '
				. 'SELECT calendar_id, revision, modified '
				. 'FROM #__dpfreecaldav_calendar_state',
		];
		$database->transactionStart();

		try
		{
			foreach ($statements as $suffix => $statement)
			{
				if (isset($tableNames[$legacyPrefix . $suffix]))
				{
					$database->setQuery($statement)->execute();
				}
			}

			$this->migrateRenamedParameters($database);
			$database->transactionCommit();
		}
		catch (\Throwable $exception)
		{
			$database->transactionRollback();

			throw $exception;
		}
	}

	private function migrateRenamedParameters(DatabaseInterface $database): void
	{
		$current = new Extension($database);

		if (!$current->load(['type' => 'component', 'element' => 'com_freecaldav']))
		{
			return;
		}

		$currentParams = new Registry((string) $current->params);

		if ((bool) $currentParams->get('renamed_component_migrated', false))
		{
			return;
		}

		$legacy = new Extension($database);

		if (!$legacy->load(['type' => 'component', 'element' => 'com_dpfreecaldav']))
		{
			return;
		}

		$params = new Registry((string) $legacy->params);
		$params->set('renamed_component_migrated', 1);
		$current->params = $params->toString();
		$current->store();
	}

	private function migrateLegacyToken(): void
	{
		$params = ComponentHelper::getParams('com_freecaldav');
		$tokenHash = (string) $params->get('token_hash', '');
		$userId = (int) $params->get('token_user_id', 0);

		if ($tokenHash === '' || $userId < 1)
		{
			return;
		}

		$database = Factory::getContainer()->get(DatabaseInterface::class);
		$query = $database->getQuery(true)
			->select($database->quoteName('id'))
			->from($database->quoteName('#__freecaldav_profiles'))
			->where($database->quoteName('user_id') . ' = ' . $userId);
		$profileId = (int) $database->setQuery($query)->loadResult();
		$database->transactionStart();

		try
		{
			if ($profileId < 1)
			{
				$profile = (object) [
					'user_id' => $userId,
					'name' => 'Migrierter Zugang',
					'enabled' => 1,
					'created' => Factory::getDate()->toSql(),
				];
				$database->insertObject(
					'#__freecaldav_profiles',
					$profile,
					'id'
				);
				$profileId = (int) $profile->id;

				foreach ($this->legacyCalendarIds($params->get('calendar_ids', [])) as $calendarId)
				{
					$calendar = (object) [
						'profile_id' => $profileId,
						'calendar_id' => $calendarId,
					];
					$database->insertObject(
						'#__freecaldav_profile_calendars',
						$calendar
					);
				}
			}

			$query = $database->getQuery(true)
				->select($database->quoteName('id'))
				->from($database->quoteName('#__freecaldav_tokens'))
				->where(
					$database->quoteName('token_hash')
					. ' = ' . $database->quote($tokenHash)
				);
			$tokenId = (int) $database->setQuery($query)->loadResult();

			if ($tokenId < 1)
			{
				$token = (object) [
					'profile_id' => $profileId,
					'name' => 'Migriertes Gerät',
					'selector' => null,
					'token_hash' => $tokenHash,
					'created' => (string) (
						$params->get('token_generated') ?: Factory::getDate()->toSql()
					),
				];
				$database->insertObject('#__freecaldav_tokens', $token, 'id');
				$tokenId = (int) $token->id;

				foreach ($this->legacyCalendarIds($params->get('calendar_ids', [])) as $calendarId)
				{
					$permission = (object) [
						'token_id' => $tokenId,
						'calendar_id' => $calendarId,
						'permission' => 'ro',
					];
					$database->insertObject(
						'#__freecaldav_token_calendars',
						$permission
					);
				}
			}

			$params->remove('token_hash');
			$params->remove('token_generated');
			$params->remove('token_user_id');
			$params->set('access_mode', 'users_token');
			$table = new Extension($database);

			if ($table->load(['type' => 'component', 'element' => 'com_freecaldav']))
			{
				$table->params = $params->toString();
				$table->store();
			}

			$database->transactionCommit();
		}
		catch (\Throwable $exception)
		{
			$database->transactionRollback();

			throw $exception;
		}
	}

	/**
	 * @return int[]
	 */
	private function legacyCalendarIds(mixed $calendarIds): array
	{
		if (is_string($calendarIds))
		{
			$calendarIds = preg_split(
				'/[\s,]+/',
				$calendarIds,
				-1,
				PREG_SPLIT_NO_EMPTY
			);
		}

		return array_values(
			array_unique(
				array_filter(array_map('intval', (array) $calendarIds))
			)
		);
	}
}
