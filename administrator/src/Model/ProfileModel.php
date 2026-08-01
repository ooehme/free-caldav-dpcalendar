<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use OliverOehme\Component\FreeCalDav\Administrator\Service\AccessRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;

final class ProfileModel extends FormModel
{
	public function getForm($data = [], $loadData = true): Form|false
	{
		return $this->loadForm(
			'com_freecaldav.profile',
			'profile',
			['control' => 'jform', 'load_data' => $loadData]
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getProfile(): ?array
	{
		$profileId = $this->getProfileId();

		return $profileId > 0 ? $this->repository()->profile($profileId) : null;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function getTokens(): array
	{
		$profileId = $this->getProfileId();

		return $profileId > 0 ? $this->repository()->tokens($profileId) : [];
	}

	/**
	 * @param   array<string, mixed>  $data  Validated form data.
	 */
	public function save(array $data): int
	{
		$profileId = (int) ($data['id'] ?? 0);
		$userId = (int) ($data['user_id'] ?? 0);
		$calendarIds = array_values(
			array_unique(array_filter(array_map('intval', (array) ($data['calendar_ids'] ?? []))))
		);
		$released = array_flip((new ComponentParameters)->calendarIds());
		$calendarIds = array_values(
			array_filter(
				$calendarIds,
				static fn (int $id): bool => isset($released[$id])
			)
		);

		if ($userId < 1)
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_USER_REQUIRED')
			);
		}

		if ($calendarIds === [])
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_PROFILE_CALENDAR_REQUIRED')
			);
		}

		return $this->repository()->saveProfile(
			$profileId,
			$userId,
			trim((string) ($data['name'] ?? '')),
			$calendarIds,
			(bool) ($data['enabled'] ?? true)
		);
	}

	public function delete(int $profileId): void
	{
		$this->repository()->deleteProfile($profileId);
	}

	/**
	 * @param   array<int, string>  $calendarPermissions  Permission by calendar ID.
	 */
	public function generateToken(
		int $profileId,
		string $name,
		array $calendarPermissions
	): string {
		$name = trim($name);

		if ($name === '')
		{
			throw new RuntimeException(
				Text::_('COM_FREECALDAV_ERROR_DEVICE_NAME_REQUIRED')
			);
		}

		$parameters = new ComponentParameters;

		if (!$parameters->tokenEnabled())
		{
			(new ConfigRepository(
				Factory::getContainer()->get(DatabaseInterface::class),
				Factory::getContainer()->get(CacheControllerFactoryInterface::class)
			))->save(['access_mode' => 'users_token']);
		}

		return $this->repository()->createToken(
			$profileId,
			mb_substr($name, 0, 190),
			$calendarPermissions
		);
	}

	public function revokeToken(int $profileId, int $tokenId): void
	{
		$this->repository()->revokeToken($profileId, $tokenId);
	}

	protected function populateState(): void
	{
		$this->setState(
			'profile.id',
			Factory::getApplication()->getInput()->getInt('id')
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function loadFormData(): array
	{
		$application = Factory::getApplication();
		$submitted = $application->getUserState(
			'com_freecaldav.profile.data'
		);

		if (is_array($submitted))
		{
			$application->setUserState('com_freecaldav.profile.data', null);

			return $submitted;
		}

		$profile = $this->getProfile();

		return $profile ?? [
			'id' => 0,
			'user_id' => 0,
			'name' => '',
			'calendar_ids' => [],
			'enabled' => 1,
		];
	}

	private function getProfileId(): int
	{
		return (int) $this->getState('profile.id', 0);
	}

	private function repository(): AccessRepository
	{
		return new AccessRepository(
			Factory::getContainer()->get(DatabaseInterface::class)
		);
	}
}
