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

use Sabre\DAV\Exception;
use Sabre\DAV\Server;

final class TooManyRequests extends Exception
{
	public function __construct(
		string $message = 'Too many requests.',
		private readonly int $retryAfter = 60
	) {
		parent::__construct($message);
	}

	public function getHTTPCode()
	{
		return 429;
	}

	public function getHTTPHeaders(Server $server)
	{
		return ['Retry-After' => (string) $this->retryAfter];
	}
}
