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

use Joomla\CMS\Log\Log;
use Sabre\DAV\Server;
use Sabre\DAV\ServerPlugin;
use Sabre\HTTP\RequestInterface;
use Sabre\HTTP\ResponseInterface;
use Throwable;

final class RequestLogPlugin extends ServerPlugin
{
	private Server $server;

	public function initialize(Server $server)
	{
		$this->server = $server;
		Log::addLogger(
			['text_file' => 'com_freecaldav.php'],
			Log::ALL,
			['com_freecaldav']
		);
		$server->on('afterMethod:*', [$this, 'afterMethod']);
		$server->on('exception', [$this, 'exception']);
	}

	public function afterMethod(
		RequestInterface $request,
		ResponseInterface $response
	): void {
		Log::add(
			sprintf(
				'%s %s -> %d',
				strtoupper($request->getMethod()),
				$request->getPath(),
				$response->getStatus()
			),
			Log::DEBUG,
			'com_freecaldav'
		);
	}

	public function exception(Throwable $exception): void
	{
		$message = preg_replace(
			'/[\r\n\t]+/',
			' ',
			$exception->getMessage()
		) ?? '';

		Log::add(
			sprintf(
				'%s %s -> %s: %s',
				strtoupper($this->server->httpRequest->getMethod()),
				$this->server->httpRequest->getPath(),
				$exception::class,
				$message
			),
			Log::ERROR,
			'com_freecaldav'
		);
	}
}
