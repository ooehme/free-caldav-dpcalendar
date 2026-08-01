<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Categories\CategoryNode;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;

final class CalendarsField extends ListField
{
	protected $type = 'Calendars';

	protected function getOptions(): array
	{
		$options = [];
		$releasedOnly = (string) $this->element['releasedonly'] === 'true';
		$released = $releasedOnly
			? array_flip((new ComponentParameters)->calendarIds())
			: null;

		try
		{
			$component = Factory::getApplication()->bootComponent('dpcalendar');
			$root = $component->getCategory(['access' => true, 'published' => 1])
				->get('root');

			if (!$root instanceof CategoryNode)
			{
				return parent::getOptions();
			}

			foreach ($root->getChildren(true) as $calendar)
			{
				if ((int) $calendar->published !== 1 || (int) $calendar->id < 1)
				{
					continue;
				}

				if (is_array($released) && !isset($released[(int) $calendar->id]))
				{
					continue;
				}

				$options[] = HTMLHelper::_(
					'select.option',
					(int) $calendar->id,
					str_repeat('– ', max(0, (int) $calendar->level - 1))
						. (string) $calendar->title
				);
			}
		}
		catch (Throwable)
		{
			$options[] = HTMLHelper::_(
				'select.option',
				'',
				Text::_('COM_FREECALDAV_CALENDAR_EXTENSION_UNAVAILABLE'),
				'value',
				'text',
				true
			);
		}

		return array_merge(parent::getOptions(), $options);
	}
}
