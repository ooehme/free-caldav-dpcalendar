<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Service;

defined('_JEXEC') or die;

use DateTimeZone;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Sabre\CalDAV\Plugin as CalDavPlugin;
use Sabre\DAV\Auth\Plugin as AuthPlugin;
use Sabre\DAV\Server;
use Sabre\DAVACL\Plugin as AclPlugin;
use Sabre\DAVACL\PrincipalCollection;
use Sabre\HTTP\Sapi;
use OliverOehme\Component\FreeCalDav\Administrator\Authentication\JoomlaAuthBackend;
use OliverOehme\Component\FreeCalDav\Administrator\CalDAV\CalendarBackend;
use OliverOehme\Component\FreeCalDav\Administrator\CalDAV\MovableCalendarRoot;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\PrincipalBackend;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\RequestGuardPlugin;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\RequestLogPlugin;
use Throwable;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\RoutedRequest;

final class CalDavServerFactory
{
	public function __construct(
		private readonly CMSApplication $application,
		private readonly ComponentParameters $parameters,
		private readonly CalendarExtensionAvailability $availability
	) {
	}

	public function create(): Server
	{
		$this->availability->boot();
		$this->loadRuntime();

		$accessContext = new AccessContext;
		$database = Factory::getContainer()->get(DatabaseInterface::class);
		$accessRepository = new AccessRepository($database);
		$calendarState = new CalendarStateRepository($database);
		$principalBackend = new PrincipalBackend($this->application);
		$calendarProvider = new CalendarProvider(
			$this->application,
			$this->availability,
			$this->parameters,
			$calendarState,
			$accessContext
		);
		$uidCodec = new UidCodec;
		$eventProvider = new EventProvider(
			$this->application,
			$this->availability,
			$calendarProvider,
			$this->parameters,
			$uidCodec
		);
		$eventWriter = new EventWriter(
			$this->application,
			$this->availability,
			$calendarProvider,
			$eventProvider,
			$accessContext,
			$this->parameters,
			$uidCodec,
			new EventPayloadMapper($this->floatingTimezone()),
			$calendarState
		);
		$calendarBackend = new CalendarBackend(
			$calendarProvider,
			$eventProvider,
			$eventWriter
		);
		$tree = [
			new PrincipalCollection($principalBackend, 'principals'),
			new MovableCalendarRoot($principalBackend, $calendarBackend, 'principals'),
		];

		$server = new Server($tree, new Sapi);
		$transport = new TransportUri($this->application, $this->parameters);
		$uris = $transport->sabreUris();
		$server->setBaseUri($uris['base']);
		$server->httpRequest->setUrl($uris['request']);

		if ($uris['direct'])
		{
			$server->httpRequest = new RoutedRequest(
				$server->httpRequest,
				$uris['path']
			);
		}

		$server->xml->options |= LIBXML_NONET | LIBXML_COMPACT;
		$server->debugExceptions = false;

		$server->addPlugin(
			new RequestGuardPlugin($this->application, $this->parameters)
		);
		$auth = new AuthPlugin(
			new JoomlaAuthBackend(
				$this->application,
				Factory::getContainer()->get(UserFactoryInterface::class),
				$this->parameters,
				$accessRepository,
				$accessContext
			)
		);
		$server->addPlugin($auth);

		$acl = new AclPlugin;
		$acl->hideNodesFromListings = true;
		$server->addPlugin($acl);
		$auth->autoRequireLogin = true;
		$server->addPlugin(new CalDavPlugin);

		if ($this->parameters->debug())
		{
			$server->addPlugin(new RequestLogPlugin);
		}

		return $server;
	}

	private function loadRuntime(): void
	{
		$autoload = JPATH_ADMINISTRATOR
			. '/components/com_freecaldav/vendor/autoload.php';

		if (!is_file($autoload))
		{
			throw new RuntimeException('The bundled CalDAV runtime is missing.');
		}

		require_once $autoload;

		if (!class_exists(Server::class))
		{
			throw new RuntimeException('The bundled CalDAV runtime could not be loaded.');
		}
	}

	private function floatingTimezone(): DateTimeZone
	{
		$user = $this->application->getIdentity();
		$name = (string) $user->getParam(
			'timezone',
			$this->application->get('offset', 'UTC')
		);

		try
		{
			return new DateTimeZone($name);
		}
		catch (Throwable)
		{
			return new DateTimeZone('UTC');
		}
	}
}
