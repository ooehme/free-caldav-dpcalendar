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

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use RuntimeException;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\Model\ProfileModel;

final class ProfileController extends BaseController
{
	public function save(): void
	{
		$this->saveProfile(false);
	}

	public function save2close(): void
	{
		$this->saveProfile(true);
	}

	private function saveProfile(bool $close): void
	{
		$this->assertAllowed();
		$model = $this->getProfileModel();
		$form = $model->getForm();
		$data = $this->input->post->get('jform', [], 'array');

		if ($form === false)
		{
			throw new RuntimeException('Profile form could not be loaded.');
		}

		$validData = $model->validate($form, $data);

		if ($validData === false)
		{
			foreach ($model->getErrors() as $error)
			{
				$message = $error instanceof Throwable
					? $error->getMessage()
					: (string) $error;
				$this->app->enqueueMessage($message, 'error');
			}

			$this->app->setUserState('com_freecaldav.profile.data', $data);
			$this->setRedirect($this->profileUrl((int) ($data['id'] ?? 0)));

			return;
		}

		try
		{
			$profileId = $model->save($validData);
			$this->app->enqueueMessage(Text::_('COM_FREECALDAV_PROFILE_SAVED'));
			$this->setRedirect(
				$close ? $this->configUrl() : $this->profileUrl($profileId)
			);
		}
		catch (Throwable $exception)
		{
			$this->app->enqueueMessage($exception->getMessage(), 'error');
			$this->setRedirect($this->profileUrl((int) ($data['id'] ?? 0)));
		}
	}

	public function cancel(): void
	{
		$this->setRedirect($this->configUrl());
	}

	public function delete(): void
	{
		$this->assertAllowed();
		$profileId = $this->input->post->getInt('id');

		if ($profileId > 0)
		{
			$this->getProfileModel()->delete($profileId);
			$this->app->enqueueMessage(Text::_('COM_FREECALDAV_PROFILE_DELETED'));
		}

		$this->setRedirect($this->configUrl());
	}

	public function generateToken(): void
	{
		$this->assertAllowed();
		$profileId = $this->input->post->getInt('id');
		$name = $this->input->post->getString('token_name');
		$calendarIds = $this->input->post->get(
			'token_calendar_ids',
			[],
			'array'
		);
		$calendarPermissions = $this->input->post->get(
			'token_calendar_permissions',
			[],
			'array'
		);
		$permissions = [];

		foreach ($calendarIds as $calendarId)
		{
			$calendarId = (int) $calendarId;

			if ($calendarId > 0)
			{
				$permissions[$calendarId] = ($calendarPermissions[$calendarId] ?? 'ro') === 'rw'
					? 'rw'
					: 'ro';
			}
		}

		try
		{
			$token = $this->getProfileModel()->generateToken(
				$profileId,
				$name,
				$permissions
			);
			$this->app->setUserState(
				'com_freecaldav.new_token',
				[
					'profile_id' => $profileId,
					'name' => $name,
					'token' => $token,
				]
			);
			$this->app->enqueueMessage(
				Text::_('COM_FREECALDAV_DEVICE_TOKEN_CREATED')
			);
		}
		catch (Throwable $exception)
		{
			$this->app->enqueueMessage($exception->getMessage(), 'error');
		}

		$this->setRedirect($this->profileUrl($profileId));
	}

	public function revokeToken(): void
	{
		$this->assertAllowed();
		$profileId = $this->input->post->getInt('id');
		$tokenId = $this->input->post->getInt('token_id');

		if ($profileId > 0 && $tokenId > 0)
		{
			$this->getProfileModel()->revokeToken($profileId, $tokenId);
			$this->app->enqueueMessage(
				Text::_('COM_FREECALDAV_DEVICE_TOKEN_REVOKED')
			);
		}

		$this->setRedirect($this->profileUrl($profileId));
	}

	private function assertAllowed(): void
	{
		if (!Session::checkToken('post')
			|| !$this->app->getIdentity()->authorise('core.options', 'com_freecaldav'))
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
	}

	private function getProfileModel(): ProfileModel
	{
		$model = $this->getModel('Profile');

		if (!$model instanceof ProfileModel)
		{
			throw new RuntimeException('Profile model could not be loaded.');
		}

		return $model;
	}

	private function configUrl(): string
	{
		return Route::_('index.php?option=com_freecaldav&view=config', false);
	}

	private function profileUrl(int $profileId): string
	{
		$url = 'index.php?option=com_freecaldav&view=profile';

		if ($profileId > 0)
		{
			$url .= '&id=' . $profileId;
		}

		return Route::_($url, false);
	}
}
