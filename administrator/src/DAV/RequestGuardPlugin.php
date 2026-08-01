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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Plugin\PluginHelper;
use Sabre\DAV\Exception\Conflict;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Server;
use Sabre\DAV\ServerPlugin;
use Sabre\HTTP\RequestInterface;
use Sabre\HTTP\ResponseInterface;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;

final class RequestGuardPlugin extends ServerPlugin
{
	private const ALLOWED_METHODS = [
		'GET',
		'HEAD',
		'OPTIONS',
		'PROPFIND',
		'REPORT',
		'PUT',
		'DELETE',
		'MOVE',
	];

	private Server $server;

	public function __construct(
		private readonly CMSApplication $application,
		private readonly ComponentParameters $parameters
	) {
	}

	public function initialize(Server $server)
	{
		$this->server = $server;
		$server->on('beforeMethod:*', [$this, 'beforeTransport'], 5);
		$server->on('beforeMethod:*', [$this, 'beforeMethod'], 15);
		$server->on('afterMethod:OPTIONS', [$this, 'afterOptions']);
	}

	public function beforeTransport(
		RequestInterface $request,
		ResponseInterface $response
	): void {
		$this->assertHttps();
		$this->limitBody($request);
		$this->runRateLimitHook($request);
	}

	public function beforeMethod(RequestInterface $request, ResponseInterface $response): void
	{
		$method = strtoupper($request->getMethod());
		$objectWrite = in_array($method, ['PUT', 'DELETE', 'MOVE'], true);

		if (!in_array($method, self::ALLOWED_METHODS, true)
			|| ($objectWrite && !$this->isCalendarObjectPath($request->getPath())))
		{
			throw new GuardMethodNotAllowed(
				'Only event resources in released calendars can be changed.',
				$this->getHTTPMethods($request->getPath())
			);
		}

		if ($method === 'MOVE')
		{
			$this->assertMoveDestination($request);
		}

	}

	/**
	 * @return string[]
	 */
	public function getHTTPMethods($path)
	{
		return $this->isCalendarObjectPath((string) $path)
			? self::ALLOWED_METHODS
			: array_values(array_diff(self::ALLOWED_METHODS, ['PUT', 'DELETE', 'MOVE']));
	}

	public function afterOptions(RequestInterface $request, ResponseInterface $response): void
	{
		$response->setHeader(
			'Allow',
			implode(', ', $this->getHTTPMethods($request->getPath()))
		);
	}

	private function isCalendarObjectPath(string $path): bool
	{
		return $this->calendarObjectParts($path) !== null;
	}

	/**
	 * @return string[]|null
	 */
	private function calendarObjectParts(string $path): ?array
	{
		if (preg_match(
			'~(?:^|/)calendars/([1-9][0-9]*)/(calendar-[1-9][0-9]*)/([^/]+\.ics)$~i',
			trim($path, '/'),
			$matches
		) !== 1)
		{
			return null;
		}

		return [$matches[1], strtolower($matches[2]), $matches[3]];
	}

	private function assertMoveDestination(RequestInterface $request): void
	{
		$destination = (string) $request->getHeader('Destination');
		$source = $this->calendarObjectParts($request->getPath());
		$target = $destination === ''
			? null
			: $this->calendarObjectParts($this->server->calculateUri($destination));

		if ($source === null || $target === null)
		{
			throw new GuardMethodNotAllowed(
				'Calendar objects can only be moved between released calendars.',
				array_values(
					array_diff(
						$this->getHTTPMethods($request->getPath()),
						['MOVE']
					)
				)
			);
		}

		if (!hash_equals($source[0], $target[0]))
		{
			throw new Forbidden('Calendar objects cannot be moved between principals.');
		}

		if (!hash_equals($source[2], $target[2]))
		{
			throw new Conflict('The calendar object URI cannot be changed during a move.');
		}
	}

	private function assertHttps(): void
	{
		if (!$this->parameters->requireHttps())
		{
			return;
		}

		$secure = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
		$secure = $secure || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

		if ($this->parameters->trustProxyHeaders())
		{
			$forwarded = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
			$secure = $secure || $forwarded === 'https';
		}

		if (!$secure)
		{
			throw new Forbidden('HTTPS is required.');
		}
	}

	private function limitBody(RequestInterface $request): void
	{
		$limit = $this->parameters->requestLimit();
		$length = (int) ($request->getHeader('Content-Length') ?? 0);

		if ($length > $limit)
		{
			throw new PayloadTooLarge('The request body is too large.');
		}

		$body = $request->getBody();

		if (!is_resource($body))
		{
			if (is_string($body) && strlen($body) > $limit)
			{
				throw new PayloadTooLarge('The request body is too large.');
			}

			return;
		}

		$data = stream_get_contents($body, $limit + 1);

		if ($data === false || strlen($data) > $limit)
		{
			throw new PayloadTooLarge('The request body is too large.');
		}

		$request->setBody($data);
	}

	private function runRateLimitHook(RequestInterface $request): void
	{
		PluginHelper::importPlugin('freecaldav');
		$results = $this->application->triggerEvent(
			'onFreeCalDavRateLimit',
			[[
				'method' => strtoupper($request->getMethod()),
				'path' => $request->getPath(),
				'remoteAddress' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
			]]
		);

		foreach ($results as $result)
		{
			if ($result === false)
			{
				throw new TooManyRequests;
			}

			if (is_int($result) && $result > 0)
			{
				throw new TooManyRequests('Too many requests.', $result);
			}
		}
	}
}
