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

final class AccessContext
{
	private ?int $profileId = null;

	private ?int $tokenId = null;

	/**
	 * Null means unrestricted by a profile; an empty array denies every calendar.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $calendarPermissions = null;

	/**
	 * @param   array<int, string>  $calendarPermissions  Permission keyed by calendar ID.
	 */
	public function restrict(
		int $profileId,
		?int $tokenId,
		array $calendarPermissions
	): void {
		$this->profileId = $profileId;
		$this->tokenId = $tokenId;
		$this->calendarPermissions = [];

		foreach ($calendarPermissions as $calendarId => $permission)
		{
			$calendarId = (int) $calendarId;

			if ($calendarId > 0)
			{
				$this->calendarPermissions[$calendarId] = $permission === 'rw' ? 'rw' : 'ro';
			}
		}
	}

	public function profileId(): ?int
	{
		return $this->profileId;
	}

	public function tokenId(): ?int
	{
		return $this->tokenId;
	}

	/**
	 * @return int[]|null
	 */
	public function calendarIds(): ?array
	{
		return $this->calendarPermissions === null
			? null
			: array_keys($this->calendarPermissions);
	}

	public function permission(int $calendarId): ?string
	{
		return $this->calendarPermissions[$calendarId] ?? null;
	}
}
