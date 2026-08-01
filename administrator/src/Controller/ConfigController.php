<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\Model\ConfigModel;
use OliverOehme\Component\FreeCalDav\Administrator\Service\AccessRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarStateRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarExtensionAvailability;
use OliverOehme\Component\FreeCalDav\Administrator\Service\StatusService;

final class ConfigController extends BaseController
{
	public function save(): void
	{
		$this->assertAllowed();
		$model = $this->getConfigModel();

		if ($this->savePostedConfiguration($model))
		{
			$this->app->enqueueMessage(Text::_('COM_FREECALDAV_CONFIG_SAVED'));
		}

		$this->setRedirect($this->configUrl());
	}

	public function test(): void
	{
		$this->assertAllowed();

		if (!$this->app instanceof CMSApplication)
		{
			throw new RuntimeException('Unsupported Joomla application.');
		}

		$parameters = new ComponentParameters;
		$database = Factory::getContainer()->get(DatabaseInterface::class);
		$status = (new StatusService(
			$this->app,
			new CalendarExtensionAvailability($this->app),
			$parameters,
			new AccessRepository($database),
			new CalendarStateRepository($database)
		))->get();

		if ($status['calendarExtension']
			&& $status['runtime']
			&& $status['calendarCount'] > 0
		)
		{
			$this->app->enqueueMessage(
				Text::sprintf('COM_FREECALDAV_TEST_OK', $status['calendarCount'])
			);
		}
		else
		{
			$reason = $status['message'] ?: Text::_('COM_FREECALDAV_NO_CALENDARS');
			$this->app->enqueueMessage(
				Text::sprintf('COM_FREECALDAV_TEST_FAILED', $reason),
				'warning'
			);
		}

		$this->setRedirect($this->configUrl());
	}

	private function assertAllowed(): void
	{
		if (!Session::checkToken('post')
			|| !$this->app->getIdentity()->authorise('core.options', 'com_freecaldav'))
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
	}

	private function getConfigModel(): ConfigModel
	{
		$model = $this->getModel('Config');

		if (!$model instanceof ConfigModel)
		{
			throw new RuntimeException('Configuration model could not be loaded.');
		}

		return $model;
	}

	private function savePostedConfiguration(ConfigModel $model): bool
	{
		$form = $model->getForm();
		$data = $this->input->post->get('jform', [], 'array');

		if ($form === false)
		{
			throw new RuntimeException('Configuration form could not be loaded.');
		}

		$validData = $model->validate($form, $data);

		if ($validData !== false)
		{
			return $model->save($validData);
		}

		foreach ($model->getErrors() as $error)
		{
			$message = $error instanceof Throwable ? $error->getMessage() : (string) $error;
			$this->app->enqueueMessage($message, 'error');
		}

		return false;
	}

	private function configUrl(): string
	{
		return Route::_('index.php?option=com_freecaldav&view=config', false);
	}
}
