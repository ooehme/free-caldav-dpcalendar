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

final class UidCodec
{
	public function normalize(string $uid): string
	{
		return preg_replace('/\.ics$/i', '', trim($uid)) ?? '';
	}

	public function resourceName(string $uid, int $eventId): string
	{
		$uid = $this->normalize($uid);

		if ($uid === '')
		{
			$uid = 'freecaldav-event-' . $eventId;
		}

		if (preg_match('/^[A-Za-z0-9._@+-]{1,180}$/', $uid) !== 1)
		{
			$uid = 'freecaldav-' . hash('sha256', $uid);
		}

		return $uid . '.ics';
	}
}
