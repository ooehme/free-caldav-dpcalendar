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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Registry\Registry;

final class ComponentParameters
{
	private Registry $params;

	public function __construct(?Registry $params = null)
	{
		$this->params = $params ?? ComponentHelper::getParams('com_freecaldav');
	}

	/**
	 * @return int[]
	 */
	public function calendarIds(): array
	{
		$ids = $this->params->get('calendar_ids', []);

		if (is_string($ids))
		{
			$ids = preg_split('/[\s,]+/', $ids, -1, PREG_SPLIT_NO_EMPTY);
		}

		if (!is_array($ids))
		{
			return [];
		}

		$ids = array_map('intval', $ids);

		return array_values(array_unique(array_filter($ids)));
	}

	public function tokenEnabled(): bool
	{
		return in_array(
			$this->accessMode(),
			['tokens', 'users_token'],
			true
		);
	}

	public function joomlaPasswordsEnabled(): bool
	{
		return in_array(
			$this->accessMode(),
			['users', 'users_token'],
			true
		);
	}

	public function accessMode(): string
	{
		$mode = (string) $this->params->get('access_mode', 'users_token');

		return in_array($mode, ['tokens', 'users', 'users_token'], true)
			? $mode
			: 'users_token';
	}

	public function debug(): bool
	{
		return (bool) $this->params->get('debug_logging', false);
	}

	public function requireHttps(): bool
	{
		return (bool) $this->params->get('require_https', true);
	}

	public function trustProxyHeaders(): bool
	{
		return (bool) $this->params->get('trust_proxy_headers', false);
	}

	public function requestLimit(): int
	{
		return max(1024, min(10485760, (int) $this->params->get('request_limit', 1048576)));
	}

	public function objectLimit(): int
	{
		return max(1, min(50000, (int) $this->params->get('object_limit', 10000)));
	}

	public function rewritePath(): string
	{
		$path = '/' . trim((string) $this->params->get('rewrite_path', 'caldav'), '/');

		return $path === '/' ? '/caldav/' : $path . '/';
	}
}
