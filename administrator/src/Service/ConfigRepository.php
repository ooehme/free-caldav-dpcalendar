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

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Exception\CacheExceptionInterface;
use Joomla\CMS\Table\Extension;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use RuntimeException;

final class ConfigRepository
{
	public function __construct(
		private readonly DatabaseInterface $database,
		private readonly CacheControllerFactoryInterface $cacheFactory
	) {
	}

	/**
	 * @param   array<string, mixed>  $values  Values to merge.
	 */
	public function save(array $values): void
	{
		$table = new Extension($this->database);

		if (!$table->load(['type' => 'component', 'element' => 'com_freecaldav']))
		{
			throw new RuntimeException('Component configuration record not found.');
		}

		$params = new Registry((string) $table->params);
		$params->loadArray($values);
		$table->params = $params->toString();

		if (!$table->check() || !$table->store())
		{
			throw new RuntimeException($table->getError() ?: 'Configuration could not be saved.');
		}

		$this->cleanComponentCache();
	}

	private function cleanComponentCache(): void
	{
		try
		{
			$this->cacheFactory
				->createCacheController('callback', ['defaultgroup' => '_system'])
				->clean();
		}
		catch (CacheExceptionInterface)
		{
			// The configuration is stored even when a disabled cache cannot be cleaned.
		}
	}
}
