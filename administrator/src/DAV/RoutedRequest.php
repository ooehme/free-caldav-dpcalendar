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

use Sabre\HTTP\Request;
use Sabre\HTTP\RequestInterface;

final class RoutedRequest extends Request
{
	public function __construct(RequestInterface $request, private readonly string $routedPath)
	{
		parent::__construct(
			$request->getMethod(),
			$request->getUrl(),
			$request->getHeaders(),
			$request->getBody()
		);
		$this->setHTTPVersion($request->getHTTPVersion());
		$this->setPostData($request->getPostData());
	}

	public function getPath(): string
	{
		return trim($this->routedPath, '/');
	}
}
