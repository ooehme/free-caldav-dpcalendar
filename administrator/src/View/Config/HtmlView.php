<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\View\Config;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use OliverOehme\Component\FreeCalDav\Administrator\Model\ConfigModel;
use OliverOehme\Component\FreeCalDav\Administrator\Service\AccessRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarProvider;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarStateRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarExtensionAvailability;
use OliverOehme\Component\FreeCalDav\Administrator\Service\StatusService;

final class HtmlView extends BaseHtmlView
{
	public Form $form;

	/**
	 * @var array<string, bool|int|string>
	 */
	public array $status;

	/**
	 * @var array<int, array<string, mixed>>
	 */
	public array $profiles = [];

	/**
	 * @var array<int, string>
	 */
	public array $calendarNames = [];

	public function display($tpl = null): void
	{
		$application = Factory::getApplication();

		if (!$application instanceof CMSApplication
			|| !$application->getIdentity()->authorise('core.manage', 'com_freecaldav'))
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$model = $this->getModel();

		if (!$model instanceof ConfigModel || ($form = $model->getForm()) === false)
		{
			throw new RuntimeException('Configuration form could not be loaded.');
		}

		$this->form = $form;
		$parameters = new ComponentParameters;
		$availability = new CalendarExtensionAvailability($application);
		$database = Factory::getContainer()->get(DatabaseInterface::class);
		$access = new AccessRepository($database);
		$calendarState = new CalendarStateRepository($database);
		$this->status = (new StatusService(
			$application,
			$availability,
			$parameters,
			$access,
			$calendarState
		))->get();
		$this->profiles = $access->profiles();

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

		$application->getDocument()->getWebAssetManager()
			->registerAndUseStyle(
				'com_freecaldav.admin',
				'com_freecaldav/css/admin.css'
			);

		ToolbarHelper::title(Text::_('COM_FREECALDAV'), 'calendar');
		ToolbarHelper::apply('config.save');

		parent::display($tpl);
	}
}
