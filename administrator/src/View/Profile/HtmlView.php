<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\View\Profile;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use OliverOehme\Component\FreeCalDav\Administrator\Model\ProfileModel;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarProvider;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarStateRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarExtensionAvailability;
use OliverOehme\Component\FreeCalDav\Administrator\Service\TransportUri;

final class HtmlView extends BaseHtmlView
{
	public Form $form;

	/**
	 * @var array<string, mixed>|null
	 */
	public ?array $profile = null;

	/**
	 * @var array<int, array<string, mixed>>
	 */
	public array $tokens = [];

	/**
	 * @var array<int, string>
	 */
	public array $calendarNames = [];

	/**
	 * @var array<int, array{create: bool, edit: bool, edit_own: bool, delete: bool}>
	 */
	public array $calendarCapabilities = [];

	/**
	 * @var array<string, mixed>|null
	 */
	public ?array $newToken = null;

	public string $endpoint = '';

	public function display($tpl = null): void
	{
		$application = Factory::getApplication();

		if (!$application instanceof CMSApplication
			|| !$application->getIdentity()->authorise('core.manage', 'com_freecaldav'))
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$model = $this->getModel();

		if (!$model instanceof ProfileModel || ($form = $model->getForm()) === false)
		{
			throw new RuntimeException('Profile form could not be loaded.');
		}

		$this->form = $form;
		$this->profile = $model->getProfile();
		$this->tokens = $model->getTokens();
		$parameters = new ComponentParameters;
		$availability = new CalendarExtensionAvailability($application);
		$calendarState = new CalendarStateRepository(
			Factory::getContainer()->get(DatabaseInterface::class)
		);

		foreach ((new CalendarProvider(
			$application,
			$availability,
			$parameters,
			$calendarState
		))->all()
			as $calendar
		)
		{
			$this->calendarNames[$calendar->id] = $calendar->name;
		}

		$profileUser = Factory::getContainer()
			->get(UserFactoryInterface::class)
			->loadUserById((int) ($this->profile['user_id'] ?? 0));

		if ($profileUser instanceof User && $profileUser->guest === 0)
		{
			foreach ((array) ($this->profile['calendar_ids'] ?? []) as $calendarId)
			{
				$calendarId = (int) $calendarId;
				$asset = 'com_dpcalendar.category.' . $calendarId;
				$this->calendarCapabilities[$calendarId] = [
					'create' => $profileUser->authorise('core.create', $asset),
					'edit' => $profileUser->authorise('core.edit', $asset),
					'edit_own' => $profileUser->authorise('core.edit.own', $asset),
					'delete' => $profileUser->authorise('core.delete', $asset),
				];
			}
		}

		$this->endpoint = (new TransportUri($application, $parameters))
			->rewriteEndpoint();
		$pendingToken = $application->getUserState(
			'com_freecaldav.new_token'
		);
		$profileId = (int) ($this->profile['id'] ?? 0);

		if (is_array($pendingToken)
			&& (int) ($pendingToken['profile_id'] ?? 0) === $profileId)
		{
			$this->newToken = $pendingToken;
			$application->setUserState('com_freecaldav.new_token', null);
		}

		$application->getDocument()->getWebAssetManager()
			->registerAndUseStyle(
				'com_freecaldav.admin',
				'com_freecaldav/css/admin.css'
			);

		ToolbarHelper::title(
			$profileId > 0
				? Text::_('COM_FREECALDAV_PROFILE_EDIT')
				: Text::_('COM_FREECALDAV_PROFILE_NEW'),
			'users'
		);
		ToolbarHelper::apply('profile.save');
		ToolbarHelper::save('profile.save2close', 'JTOOLBAR_SAVE_AND_CLOSE');
		ToolbarHelper::cancel('profile.cancel', 'JTOOLBAR_CLOSE');

		parent::display($tpl);
	}
}
