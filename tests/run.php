<?php

declare(strict_types=1);

define('_JEXEC', 1);

$root = dirname(__DIR__);
$autoload = is_file($root . '/vendor/autoload.php')
	? $root . '/vendor/autoload.php'
	: $root . '/administrator/vendor/autoload.php';

require $autoload;
require dirname(__DIR__) . '/administrator/src/DAV/RoutedRequest.php';
require dirname(__DIR__) . '/administrator/src/Service/AccessContext.php';
require dirname(__DIR__) . '/administrator/src/Service/TransportUri.php';
require dirname(__DIR__) . '/administrator/src/Service/UidCodec.php';
require dirname(__DIR__) . '/administrator/src/Value/EventMutation.php';
require dirname(__DIR__) . '/administrator/src/Value/EventPayload.php';
require dirname(__DIR__) . '/administrator/src/Service/EventPayloadMapper.php';
require dirname(__DIR__) . '/administrator/src/Service/CalendarStateRepository.php';
require dirname(__DIR__) . '/administrator/src/DAV/GuardMethodNotAllowed.php';
require dirname(__DIR__) . '/administrator/src/DAV/RequestGuardPlugin.php';

use Sabre\CalDAV\CalendarQueryValidator;
use Sabre\DAV\Auth\Backend\AbstractBasic;
use Sabre\DAV\Auth\Plugin as AuthPlugin;
use Sabre\DAV\Exception\NotAuthenticated;
use Sabre\DAV\Server;
use Sabre\DAV\SimpleCollection;
use Sabre\DAV\SimpleFile;
use Sabre\DAVACL\Plugin as AclPlugin;
use Sabre\HTTP\Request;
use Sabre\HTTP\Response;
use Sabre\VObject\Reader;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\RoutedRequest;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\GuardMethodNotAllowed;
use OliverOehme\Component\FreeCalDav\Administrator\DAV\RequestGuardPlugin;
use OliverOehme\Component\FreeCalDav\Administrator\Service\AccessContext;
use OliverOehme\Component\FreeCalDav\Administrator\Service\CalendarStateRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\EventPayloadMapper;
use OliverOehme\Component\FreeCalDav\Administrator\Service\UidCodec;

function testAssert(bool $condition, string $message = 'Assertion failed'): void
{
	if (!$condition)
	{
		throw new RuntimeException($message);
	}
}

$tests = [];

$tests['manifest and required tree'] = static function () use ($root): void {
	$manifest = simplexml_load_file(
		$root . '/freecaldav.xml',
		null,
		LIBXML_NONET
	);
	testAssert($manifest !== false);
	testAssert((string) $manifest->name === 'com_freecaldav');
	testAssert((string) $manifest->author === 'Oliver Oehme');
	testAssert((string) $manifest->authorUrl === 'https://oliveroehme.de');
	testAssert(!isset($manifest->authorEmail));
	testAssert((string) $manifest->version === '1.3.3');
	testAssert(
		(string) $manifest->namespace === 'OliverOehme\Component\FreeCalDav'
	);
	testAssert(
		(string) $manifest->updateservers->server
		=== 'https://github.com/ooehme/free-caldav-dpcalendar/'
			. 'releases/latest/download/updates.xml'
	);
	testAssert(
		(string) $manifest->install->sql->file
		=== 'sql/install.mysql.utf8.sql'
	);
	testAssert(
		(string) $manifest->update->schemas->schemapath
		=== 'sql/updates/mysql'
	);

	foreach (
		[
			'administrator/access.xml',
			'administrator/config.xml',
			'administrator/forms/config.xml',
			'administrator/forms/profile.xml',
		] as $xmlFile
	) {
		testAssert(
			simplexml_load_file($root . '/' . $xmlFile, null, LIBXML_NONET) !== false,
			$xmlFile
		);
	}

	foreach (
		[
			'administrator/services/provider.php',
			'administrator/src/CalDAV/CalendarBackend.php',
			'administrator/src/CalDAV/MovableCalendar.php',
			'administrator/src/CalDAV/MovableCalendarHome.php',
			'administrator/src/CalDAV/MovableCalendarRoot.php',
			'administrator/src/Authentication/JoomlaAuthBackend.php',
			'administrator/src/Exception/CalendarExtensionUnavailableException.php',
			'administrator/src/Extension/FreeCalDavComponent.php',
			'administrator/src/DAV/GuardMethodNotAllowed.php',
			'administrator/src/Service/AccessContext.php',
			'administrator/src/Service/AccessRepository.php',
			'administrator/src/Service/CalendarStateRepository.php',
			'administrator/src/Service/CalendarExtensionAvailability.php',
			'administrator/src/Service/EventPayloadMapper.php',
			'administrator/src/Service/EventWriter.php',
			'administrator/src/DAV/PrincipalBackend.php',
			'administrator/src/DAV/RoutedRequest.php',
			'administrator/sql/install.mysql.utf8.sql',
			'administrator/sql/uninstall.mysql.utf8.sql',
			'site/src/Controller/ServerController.php',
		] as $file
	) {
		testAssert(is_file($root . '/' . $file), $file);
	}
};

$tests['stable resource names'] = static function (): void {
	$codec = new UidCodec;
	testAssert($codec->resourceName('abc@example.test', 4) === 'abc@example.test.ics');
	testAssert($codec->resourceName('abc@example.test.ics', 4) === 'abc@example.test.ics');
	testAssert($codec->resourceName('', 4) === 'freecaldav-event-4.ics');
	testAssert(
		$codec->resourceName('unsafe/uid', 4)
		=== 'freecaldav-' . hash('sha256', 'unsafe/uid') . '.ics'
	);
};

$tests['profile access context'] = static function (): void {
	$context = new AccessContext;
	testAssert($context->calendarIds() === null);
	$context->restrict(7, 13, [3 => 'ro', 9 => 'rw', 0 => 'rw']);
	testAssert($context->profileId() === 7);
	testAssert($context->tokenId() === 13);
	testAssert($context->calendarIds() === [3, 9]);
	testAssert($context->permission(3) === 'ro');
	testAssert($context->permission(9) === 'rw');
	testAssert($context->permission(4) === null);
};

$tests['access schema and legacy migration'] = static function () use ($root): void {
	$schema = file_get_contents(
		$root . '/administrator/sql/install.mysql.utf8.sql'
	);
	$update = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.1.0.sql'
	);
	$rwUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.0.sql'
	);
	$compatibilityUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.1.sql'
	);
	$writeUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.2.sql'
	);
	$etagUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.3.sql'
	);
	$deleteUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.4.sql'
	);
	$aclUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.5.sql'
	);
	$moveUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.6.sql'
	);
	$ctagUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.7.sql'
	);
	$methodUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.8.sql'
	);
	$stateUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.2.9.sql'
	);
	$brandUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.3.0.sql'
	);
	$labelUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.3.1.sql'
	);
	$toolbarUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.3.2.sql'
	);
	$toolbarLabelUpdate = file_get_contents(
		$root . '/administrator/sql/updates/mysql/1.3.3.sql'
	);
	$uninstall = file_get_contents(
		$root . '/administrator/sql/uninstall.mysql.utf8.sql'
	);
	$installer = file_get_contents($root . '/script.php');

	foreach (
		[
			'#__freecaldav_profiles',
			'#__freecaldav_profile_calendars',
			'#__freecaldav_tokens',
			'#__freecaldav_token_calendars',
		] as $table
	) {
		testAssert(str_contains($schema, $table), $table);
		testAssert(str_contains($update, $table), $table . ' update');
	}

	testAssert(str_contains($schema, "`permission` varchar(2)"));
	testAssert(str_contains($installer, "get('token_hash'"));
	testAssert(str_contains($installer, "'selector' => null"));
	testAssert(str_contains($installer, "'permission' => 'ro'"));
	testAssert(str_contains($rwUpdate, 'No schema change is required.'));
	testAssert(str_contains($compatibilityUpdate, 'no database schema'));
	testAssert(str_contains($writeUpdate, 'no database schema'));
	testAssert(str_contains($etagUpdate, 'no database schema'));
	testAssert(str_contains($deleteUpdate, 'no database schema'));
	testAssert(str_contains($aclUpdate, 'no database schema'));
	testAssert(str_contains($moveUpdate, 'no database schema'));
	testAssert(str_contains($ctagUpdate, 'no database schema'));
	testAssert(str_contains($methodUpdate, 'no database schema'));
	testAssert(str_contains($schema, '#__freecaldav_calendar_state'));
	testAssert(str_contains($stateUpdate, '#__freecaldav_calendar_state'));
	testAssert(str_contains($uninstall, '#__freecaldav_calendar_state'));
	testAssert(str_contains($schema, '`revision` bigint unsigned'));
	testAssert(str_contains($stateUpdate, '`revision` bigint unsigned'));
	testAssert(str_contains($brandUpdate, 'no additional schema change'));
	testAssert(str_contains($labelUpdate, 'no database schema'));
	testAssert(str_contains($toolbarUpdate, 'no database schema'));
	testAssert(str_contains($toolbarLabelUpdate, 'no database schema'));
	testAssert(str_contains($installer, 'migrateRenamedComponent'));
	testAssert(str_contains($installer, '#__dpfreecaldav_profiles'));
	testAssert(str_contains($installer, '#__freecaldav_profiles'));
	testAssert(str_contains($installer, 'renamed_component_migrated'));
};

$tests['neutral component identity and github updates'] = static function () use ($root): void {
	$manifest = file_get_contents($root . '/freecaldav.xml');
	$provider = file_get_contents($root . '/administrator/services/provider.php');
	$calendar = file_get_contents(
		$root . '/administrator/src/Value/CalendarRecord.php'
	);
	$uidCodec = file_get_contents($root . '/administrator/src/Service/UidCodec.php');
	$styles = file_get_contents($root . '/media/css/admin.css');
	$adminLanguage = file_get_contents(
		$root . '/administrator/language/en-GB/com_freecaldav.sys.ini'
	);
	testAssert(!str_contains($manifest, 'dpfreecaldav'));
	testAssert(!str_contains($provider, 'Vendor\\Component'));
	testAssert(str_contains($provider, 'OliverOehme\\Component\\FreeCalDav'));
	testAssert(str_contains($calendar, "return 'calendar-'"));
	testAssert(!str_contains($uidCodec, "'dp-event-"));
	testAssert(!str_contains($styles, 'dpfree'));
	testAssert(str_contains($adminLanguage, 'COM_FREECALDAV="Free CalDAV"'));

	if (is_file($root . '/.github/workflows/release.yml'))
	{
		$release = file_get_contents($root . '/.github/workflows/release.yml');
		$updateBuilder = file_get_contents($root . '/build/create-update-manifest.php');
		testAssert(str_contains($release, "tags:"));
		testAssert(str_contains($release, 'gh release create'));
		testAssert(str_contains($updateBuilder, '/releases/download/'));
	}
};

$tests['calendar ctag composition'] = static function (): void {
	$base = CalendarStateRepository::composeCtag(15, '5', 0);
	testAssert(strlen($base) === 64);
	testAssert($base !== CalendarStateRepository::composeCtag(15, '5', 1));
	testAssert($base !== CalendarStateRepository::composeCtag(15, '6', 0));
	testAssert($base !== CalendarStateRepository::composeCtag(16, '5', 0));
};

$tests['ical event coverage'] = static function () use ($root): void {
	$calendar = Reader::read(file_get_contents($root . '/tests/fixtures/events.ics'));
	testAssert(count($calendar->VEVENT) === 4);
	testAssert((string) $calendar->VEVENT[0]->UID === 'simple@example.test');
	testAssert($calendar->VEVENT[1]->DTSTART->getValueType() === 'DATE');
	testAssert((string) $calendar->VEVENT[2]->RRULE === 'FREQ=WEEKLY;COUNT=4');
	testAssert(isset($calendar->VEVENT[2]->EXDATE));
	testAssert(isset($calendar->VEVENT[3]->{'RECURRENCE-ID'}));
	testAssert(
		$calendar->VEVENT[2]->DTSTART->getDateTime()->getTimezone()->getName()
		=== 'Europe/Berlin'
	);
};

$tests['rw event payload mapping'] = static function () use ($root): void {
	$mapper = new EventPayloadMapper(new DateTimeZone('Europe/Berlin'));
	$payload = $mapper->parse(
		file_get_contents($root . '/tests/fixtures/write-event.ics')
	);

	testAssert($payload->uid === 'rw-series@example.test');
	testAssert($payload->master->startDate === '2026-08-03 08:00:00');
	testAssert($payload->master->endDate === '2026-08-03 09:00:00');
	testAssert($payload->master->rrule === 'FREQ=WEEKLY;COUNT=3');
	testAssert($payload->master->exdates === [['date' => '2026-08-10']]);
	testAssert($payload->master->color === '3366CC');
	testAssert(isset($payload->exceptions['20260817T080000Z']));
	testAssert(
		$payload->exceptions['20260817T080000Z']->startDate
		=== '2026-08-17 10:00:00'
	);

	$allDay = $mapper->parse(
		"BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\n"
		. "UID:all-day@example.test\r\nDTSTAMP:20260730T120000Z\r\n"
		. "DTSTART;VALUE=DATE:20260820\r\nDTEND;VALUE=DATE:20260821\r\n"
		. "SUMMARY:All day\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
	);
	testAssert($allDay->master->startDate === '2026-08-20 00:00:00');
	testAssert($allDay->master->endDate === '2026-08-20 00:00:00');
	testAssert($allDay->master->allDay);

	$withAlarm = $mapper->parse(
		file_get_contents($root . '/tests/fixtures/thunderbird-probe.ics')
	);
	testAssert($withAlarm->uid === 'codex-rw-probe-20260731T1748Z@example.test');
	testAssert($withAlarm->master->title === 'CalDAV RW Probe');

	try
	{
		$mapper->parse(
			"BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\n"
			. "UID:rdate@example.test\r\nDTSTAMP:20260730T120000Z\r\n"
			. "DTSTART:20260820T100000Z\r\nRDATE:20260821T100000Z\r\n"
			. "SUMMARY:RDATE\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
		);
		testAssert(false, 'RDATE was not rejected.');
	}
	catch (Sabre\DAV\Exception\BadRequest)
	{
		testAssert(true);
	}
};

$tests['calendar-query time range'] = static function () use ($root): void {
	$calendar = Reader::read(file_get_contents($root . '/tests/fixtures/events.ics'));
	$filters = [
		'name' => 'VCALENDAR',
		'prop-filters' => [],
		'comp-filters' => [[
			'name' => 'VEVENT',
			'is-not-defined' => false,
			'time-range' => [
				'start' => new DateTimeImmutable('2026-08-17T08:00:00Z'),
				'end' => new DateTimeImmutable('2026-08-17T13:00:00Z'),
			],
			'comp-filters' => [],
			'prop-filters' => [],
		]],
	];
	testAssert((new CalendarQueryValidator)->validate($calendar, $filters));
};

$tests['etag returns 304'] = static function (): void {
	$file = new SimpleFile('event.ics', 'calendar-data', 'text/calendar');
	$server = new Server(new SimpleCollection('root', [$file]));
	$server->setBaseUri('/');
	$request = new Request('GET', '/event.ics', ['If-None-Match' => $file->getETag()]);
	$response = new Response;
	$server->invokeMethod($request, $response, false);
	testAssert($response->getStatus() === 304);
};

$tests['direct query endpoint routing'] = static function (): void {
	$base = '/index.php?option=com_freecaldav&task=server.handle&caldav_path=/';
	$source = new Request('PROPFIND', $base . 'calendars/42/calendar-7');
	$request = new RoutedRequest($source, 'calendars/42/calendar-7');
	$request->setBaseUrl($base);

	testAssert($request->getPath() === 'calendars/42/calendar-7');
	testAssert($request->getQueryParameters()['option'] === 'com_freecaldav');
	testAssert($base . $request->getPath() === $source->getUrl());
};

$tests['rewrite root path routing'] = static function (): void {
	$method = new ReflectionMethod(
		OliverOehme\Component\FreeCalDav\Administrator\Service\TransportUri::class,
		'resolveInternalPath'
	);

	testAssert($method->invoke(null, '/', '/index.php', '/caldav/', true) === '');
	testAssert(
		$method->invoke(
			null,
			'/calendars/42',
			'/index.php',
			'/caldav/',
			true
		) === 'calendars/42'
	);
	testAssert(
		$method->invoke(null, '', '/caldav/principals/42', '/caldav/', false)
		=== 'principals/42'
	);
};

$tests['write method path boundary'] = static function (): void {
	$guard = (new ReflectionClass(RequestGuardPlugin::class))
		->newInstanceWithoutConstructor();

	testAssert(
		in_array(
			'PUT',
			$guard->getHTTPMethods('calendars/42/calendar-7/event@example.test.ics'),
			true
		)
	);
	testAssert(
		in_array(
			'MOVE',
			$guard->getHTTPMethods('calendars/42/calendar-7/event@example.test.ics'),
			true
		)
	);
	testAssert(
		!in_array('DELETE', $guard->getHTTPMethods('calendars/42/calendar-7'), true)
	);
	testAssert(
		!in_array(
			'PUT',
			$guard->getHTTPMethods('principals/42/event@example.test.ics'),
			true
		)
	);
	testAssert(
		!in_array('MOVE', $guard->getHTTPMethods('calendars/42/calendar-7'), true)
	);
};

$tests['move destination boundary'] = static function (): void {
	$guard = (new ReflectionClass(RequestGuardPlugin::class))
		->newInstanceWithoutConstructor();
	$server = new Server(new SimpleCollection('root'));
	$server->setBaseUri('/caldav/');
	$guard->initialize($server);
	$method = new ReflectionMethod(RequestGuardPlugin::class, 'assertMoveDestination');
	$valid = new Request(
		'MOVE',
		'/caldav/calendars/42/calendar-7/event@example.test.ics',
		['Destination' => 'https://example.test/caldav/calendars/42/calendar-9/event@example.test.ics']
	);
	$method->invoke($guard, $valid);

	foreach (
		[
			'https://example.test/caldav/calendars/43/calendar-9/event@example.test.ics'
				=> Sabre\DAV\Exception\Forbidden::class,
			'https://example.test/caldav/calendars/42/calendar-9/renamed@example.test.ics'
				=> Sabre\DAV\Exception\Conflict::class,
			'https://example.test/caldav/principals/42/event@example.test.ics'
				=> Sabre\DAV\Exception\MethodNotAllowed::class,
		] as $destination => $exceptionClass
	) {
		$request = new Request(
			'MOVE',
			'/caldav/calendars/42/calendar-7/event@example.test.ics',
			['Destination' => $destination]
		);

		try
		{
			$method->invoke($guard, $request);
			testAssert(false, $destination . ' was not rejected.');
		}
		catch (Throwable $exception)
		{
			$actual = $exception instanceof ReflectionException
				? $exception->getPrevious()
				: $exception;
			testAssert($actual instanceof $exceptionClass, $destination);
		}
	}
};

$tests['guard 405 avoids calendar tree lookup'] = static function (): void {
	$server = new Server(new SimpleCollection('root'));
	$server->setBaseUri('/caldav/');
	$server->httpRequest = new Request(
		'DELETE',
		'/caldav/calendars/43/calendar-15/'
	);
	$server->addPlugin(new Sabre\CalDAV\Plugin);
	$exception = new GuardMethodNotAllowed(
		'Calendar deletion is blocked.',
		['GET', 'HEAD', 'OPTIONS', 'PROPFIND', 'REPORT']
	);
	$headers = $exception->getHTTPHeaders($server);

	testAssert($exception->getHTTPCode() === 405);
	testAssert(
		$headers['Allow'] === 'GET, HEAD, OPTIONS, PROPFIND, REPORT'
	);
};

$tests['anonymous direct path challenges for credentials'] = static function (): void {
	$backend = new class extends AbstractBasic {
		protected function validateUserPass($username, $password)
		{
			return false;
		}
	};
	$server = new Server(new SimpleCollection('root'));
	$server->setBaseUri('/');
	$auth = new AuthPlugin($backend);
	$server->addPlugin($auth);
	$server->addPlugin(new AclPlugin);
	$auth->autoRequireLogin = true;

	try
	{
		$server->invokeMethod(
			new Request('PROPFIND', '/missing'),
			new Response,
			false
		);
		testAssert(false, 'Anonymous request was not rejected.');
	}
	catch (NotAuthenticated)
	{
		testAssert(true);
	}
};

$tests['security and rw wiring'] = static function () use ($root): void {
	$auth = file_get_contents(
		$root . '/administrator/src/Authentication/JoomlaAuthBackend.php'
	);
	$access = file_get_contents(
		$root . '/administrator/src/Service/AccessRepository.php'
	);
	$guard = file_get_contents(
		$root . '/administrator/src/DAV/RequestGuardPlugin.php'
	);
	$backend = file_get_contents(
		$root . '/administrator/src/CalDAV/CalendarBackend.php'
	);
	$events = file_get_contents(
		$root . '/administrator/src/Service/EventProvider.php'
	);
	$writer = file_get_contents(
		$root . '/administrator/src/Service/EventWriter.php'
	);
	$transport = file_get_contents(
		$root . '/administrator/src/Service/TransportUri.php'
	);
	$factory = file_get_contents(
		$root . '/administrator/src/Service/CalDavServerFactory.php'
	);
	$calendarProvider = file_get_contents(
		$root . '/administrator/src/Service/CalendarProvider.php'
	);
	$calendarState = file_get_contents(
		$root . '/administrator/src/Service/CalendarStateRepository.php'
	);
	$mapper = file_get_contents(
		$root . '/administrator/src/Service/EventPayloadMapper.php'
	);
	$logger = file_get_contents(
		$root . '/administrator/src/DAV/RequestLogPlugin.php'
	);
	$movableCalendar = file_get_contents(
		$root . '/administrator/src/CalDAV/MovableCalendar.php'
	);

	testAssert(str_contains($auth, 'Authentication::getInstance()'));
	testAssert(str_contains($auth, 'authenticateToken('));
	testAssert(str_contains($access, 'hash_equals('));
	testAssert(str_contains($access, '#__freecaldav_token_calendars'));
	testAssert(str_contains($access, "\$permission === 'rw' ? 'rw' : 'ro'"));
	testAssert(!str_contains($events, '#__dpcalendar'));
	testAssert(str_contains($events, "'/^X-HITS:"));
	testAssert(!str_contains($writer, '#__dpcalendar'));
	testAssert(str_contains($transport, "'caldav_rewrite'"));
	testAssert(str_contains($factory, '$auth->autoRequireLogin = true;'));
	testAssert(str_contains($mapper, "!== 'VALARM'"));
	testAssert(str_contains($logger, "on('exception'"));
	testAssert(!str_contains($calendarProvider, "'core.edit.state'"));
	testAssert(str_contains($calendarProvider, "['access' => false"));
	testAssert(str_contains($calendarProvider, 'getAuthorisedViewLevels()'));
	testAssert(!str_contains($writer, "createModel('Calendar'"));
	testAssert(str_contains($writer, "authorise('core.edit'"));
	testAssert(str_contains($writer, 'new CheckedOut('));
	testAssert(str_contains($writer, '$table->delete('));
	testAssert(!str_contains($writer, '$table->publish('));

	foreach (['PUT', 'DELETE', 'MOVE'] as $method) {
		testAssert(preg_match("/'{$method}'\\s*,?\\s*$/m", $guard) === 1);
	}

	foreach (['POST', 'MKCALENDAR', 'PROPPATCH', 'COPY'] as $method) {
		testAssert(!preg_match("/'{$method}'\\s*,?\\s*$/m", $guard));
	}

	testAssert(str_contains($guard, 'isCalendarObjectPath'));
	testAssert(str_contains($guard, "'beforeTransport'], 5"));
	testAssert(str_contains($guard, "'beforeMethod'], 15"));
	testAssert(str_contains($guard, 'new GuardMethodNotAllowed('));
	testAssert(str_contains($backend, '$this->writer->create('));
	testAssert(str_contains($backend, '$this->writer->update('));
	testAssert(str_contains($backend, '$this->writer->delete('));
	testAssert(str_contains($backend, '$this->writer->move('));
	testAssert(str_contains($backend, '=> $calendar->ctag'));
	testAssert(!str_contains($backend, 'private function ctag('));
	testAssert(str_contains($writer, 'public function move('));
	testAssert(str_contains($writer, '$this->calendarState->bump($calendarId)'));
	testAssert(str_contains(
		$writer,
		'$this->calendarState->bump($sourceCalendarId, $targetCalendarId)'
	));
	testAssert(str_contains($calendarProvider, '$this->calendarState->ctags('));
	testAssert(str_contains($calendarState, '#__freecaldav_calendar_state'));
	testAssert(str_contains($calendarState, 'ON DUPLICATE KEY UPDATE'));
	testAssert(str_contains($calendarState, 'composeCtag('));
	testAssert(str_contains($movableCalendar, 'implements IMoveTarget'));
	testAssert(substr_count($backend, "throw new Forbidden(") >= 3);
};

$tests['delete requires explicit core.delete'] = static function () use ($root): void {
	$writer = file_get_contents(
		$root . '/administrator/src/Service/EventWriter.php'
	);
	$template = file_get_contents(
		$root . '/administrator/tmpl/profile/default.php'
	);
	$deleteStart = strpos($writer, 'private function assertDeletable');
	$deleteEnd = strpos($writer, 'private function assertUnlocked', $deleteStart);
	testAssert($deleteStart !== false && $deleteEnd !== false);
	$deletePolicy = substr($writer, $deleteStart, $deleteEnd - $deleteStart);
	testAssert(str_contains($deletePolicy, "authorise('core.delete'"));
	testAssert(!str_contains($deletePolicy, "authorise('core.edit.own'"));
	testAssert(str_contains($deletePolicy, 'if (!$canDelete)'));
	$labelStart = strpos($template, '$deleteLabel =');
	$labelEnd = strpos($template, '?>', $labelStart);
	testAssert($labelStart !== false && $labelEnd !== false);
	$deleteLabel = substr($template, $labelStart, $labelEnd - $labelStart);
	testAssert(str_contains($deleteLabel, "\$capabilities['delete']"));
	testAssert(!str_contains($deleteLabel, "\$capabilities['edit_own']"));
};

$tests['configuration cache invalidation'] = static function () use ($root): void {
	$repository = file_get_contents(
		$root . '/administrator/src/Service/ConfigRepository.php'
	);
	$controller = file_get_contents(
		$root . '/administrator/src/Controller/ConfigController.php'
	);
	$profileController = file_get_contents(
		$root . '/administrator/src/Controller/ProfileController.php'
	);

	testAssert(str_contains($repository, "['defaultgroup' => '_system']"));
	testAssert(str_contains($repository, '->clean();'));
	testAssert(str_contains($controller, 'new AccessRepository('));
	testAssert(str_contains($profileController, 'Session::checkToken('));
};

$tests['profile toolbar save and close actions'] = static function () use ($root): void {
	$view = file_get_contents(
		$root . '/administrator/src/View/Profile/HtmlView.php'
	);
	$controller = file_get_contents(
		$root . '/administrator/src/Controller/ProfileController.php'
	);

	testAssert(str_contains($view, "ToolbarHelper::apply('profile.save')"));
	testAssert(str_contains(
		$view,
		"ToolbarHelper::save('profile.save2close')"
	));
	testAssert(!str_contains($view, 'JTOOLBAR_SAVE_AND_CLOSE'));
	testAssert(str_contains(
		$view,
		"ToolbarHelper::cancel('profile.cancel', 'JTOOLBAR_CLOSE')"
	));
	testAssert(str_contains($controller, 'public function save2close(): void'));
	testAssert(str_contains(
		$controller,
		'$close ? $this->configUrl() : $this->profileUrl($profileId)'
	));
};

$failures = 0;
$results = [];

foreach ($tests as $name => $test) {
	try {
		$test();
		$results[] = "[PASS] {$name}";
	} catch (Throwable $exception) {
		++$failures;
		$results[] = "[FAIL] {$name}: {$exception->getMessage()}";
	}
}

echo implode("\n", $results) . "\n";
echo sprintf("%d tests, %d failures\n", count($tests), $failures);
exit($failures === 0 ? 0 : 1);
