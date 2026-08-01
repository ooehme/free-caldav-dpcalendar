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

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\Database\DatabaseInterface;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ConfigRepository;

final class ConfigModel extends FormModel
{
	public function getForm($data = [], $loadData = true): Form|false
	{
		return $this->loadForm(
			'com_freecaldav.config',
			'config',
			['control' => 'jform', 'load_data' => $loadData]
		);
	}

	/**
	 * @param   array<string, mixed>  $data  Validated form data.
	 */
	public function save(array $data): bool
	{
		$data['calendar_ids'] = array_values(
			array_unique(array_filter(array_map('intval', (array) ($data['calendar_ids'] ?? []))))
		);
		$data['rewrite_path'] = trim(
			preg_replace('/[^A-Za-z0-9._~\/-]/', '', (string) ($data['rewrite_path'] ?? 'caldav')),
			'/'
		) ?: 'caldav';

		$this->repository()->save($data);

		return true;
	}

	protected function loadFormData(): array
	{
		return ComponentHelper::getParams('com_freecaldav')->toArray();
	}

	private function repository(): ConfigRepository
	{
		return new ConfigRepository(
			Factory::getContainer()->get(DatabaseInterface::class),
			Factory::getContainer()->get(CacheControllerFactoryInterface::class)
		);
	}
}
