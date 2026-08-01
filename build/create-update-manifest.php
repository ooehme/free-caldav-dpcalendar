<?php

/**
 * Builds the Joomla update manifest for a tagged GitHub release.
 *
 * @package  FreeCalDav.Build
 *
 * @copyright  (C) 2026 Oliver Oehme
 * @license    GNU General Public License version 3 or later
 */

declare(strict_types=1);

if ($argc !== 4)
{
	fwrite(STDERR, "Usage: php create-update-manifest.php owner/repo tag output.xml\n");
	exit(2);
}

[$script, $repository, $tag, $output] = $argv;
$project = dirname(__DIR__);
$manifest = simplexml_load_file($project . '/freecaldav.xml', null, LIBXML_NONET);

if ($manifest === false)
{
	throw new RuntimeException('The component manifest could not be loaded.');
}

$version = (string) $manifest->version;

if (ltrim($tag, 'v') !== $version)
{
	throw new RuntimeException('The release tag must match manifest version ' . $version . '.');
}

$archive = 'free-caldav-dpcalendar-' . $version . '.zip';
$downloadUrl = 'https://github.com/' . trim($repository, '/')
	. '/releases/download/' . rawurlencode($tag) . '/' . rawurlencode($archive);
$document = new DOMDocument('1.0', 'utf-8');
$document->formatOutput = true;
$updates = $document->appendChild($document->createElement('updates'));
$update = $updates->appendChild($document->createElement('update'));
$update->appendChild($document->createElement('name', 'free-caldav-dpcalendar'));
$update->appendChild(
	$document->createElement(
		'description',
		'CalDAV access for explicitly released DPCalendar calendars.'
	)
);
$update->appendChild($document->createElement('element', 'com_freecaldav'));
$update->appendChild($document->createElement('type', 'component'));
$update->appendChild($document->createElement('version', $version));
$update->appendChild($document->createElement('client', 'administrator'));
$infoUrl = $update->appendChild(
	$document->createElement(
		'infourl',
		'https://oliveroehme.de/werkzeug/free-caldav-dpcalendar'
	)
);
$infoUrl->setAttribute('title', 'free-caldav-dpcalendar');
$downloads = $update->appendChild($document->createElement('downloads'));
$download = $downloads->appendChild($document->createElement('downloadurl', $downloadUrl));
$download->setAttribute('type', 'full');
$download->setAttribute('format', 'zip');
$platform = $update->appendChild($document->createElement('targetplatform'));
$platform->setAttribute('name', 'joomla');
$platform->setAttribute('version', '((5\.[1-9])|(6\.[0-9]))');
$update->appendChild($document->createElement('php_minimum', '8.2.0'));

if ($document->save($output) === false)
{
	throw new RuntimeException('The update manifest could not be written.');
}
