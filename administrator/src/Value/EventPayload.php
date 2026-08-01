<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Value;

defined('_JEXEC') or die;

final readonly class EventPayload
{
	/**
	 * @param   array<string, EventMutation>  $exceptions  Mutations keyed by recurrence ID.
	 */
	public function __construct(
		public string $uid,
		public EventMutation $master,
		public array $exceptions
	) {
	}
}
