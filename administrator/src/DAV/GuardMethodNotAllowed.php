<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\DAV;

defined('_JEXEC') or die;

use Sabre\DAV\Exception\MethodNotAllowed;
use Sabre\DAV\Server;

final class GuardMethodNotAllowed extends MethodNotAllowed
{
	/**
	 * @param   string[]  $allowedMethods
	 */
	public function __construct(
		string $message,
		private readonly array $allowedMethods
	) {
		parent::__construct($message);
	}

	/**
	 * @return array<string, string>
	 */
	public function getHTTPHeaders(Server $server)
	{
		return [
			'Allow' => strtoupper(implode(', ', array_unique($this->allowedMethods))),
		];
	}
}
