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
use Joomla\CMS\User\User;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\PropPatch;
use Sabre\DAVACL\PrincipalBackend\AbstractBackend;

final class PrincipalBackend extends AbstractBackend
{
	public function __construct(private readonly CMSApplication $application)
	{
	}

	public function getPrincipalsByPrefix($prefixPath)
	{
		$principal = $this->currentPrincipal();

		if ($principal === null || $prefixPath !== 'principals')
		{
			return [];
		}

		return [$principal];
	}

	public function getPrincipalByPath($path)
	{
		$principal = $this->currentPrincipal();

		return $principal !== null && $principal['uri'] === $path ? $principal : null;
	}

	public function updatePrincipal($path, PropPatch $propPatch)
	{
		throw new Forbidden('Principals are read-only.');
	}

	public function searchPrincipals($prefixPath, array $searchProperties, $test = 'allof')
	{
		$principal = $this->currentPrincipal();

		if ($principal === null || $prefixPath !== 'principals')
		{
			return [];
		}

		$matches = [];

		foreach ($searchProperties as $property => $value)
		{
			$candidate = (string) ($principal[$property] ?? '');
			$matches[] = $candidate !== ''
				&& stripos($candidate, (string) $value) !== false;
		}

		$matched = $test === 'anyof'
			? in_array(true, $matches, true)
			: !in_array(false, $matches, true);

		return $matched ? [$principal['uri']] : [];
	}

	public function getGroupMemberSet($principal)
	{
		return [];
	}

	public function getGroupMembership($principal)
	{
		return [];
	}

	public function setGroupMemberSet($principal, array $members)
	{
		throw new Forbidden('Groups are read-only.');
	}

	/**
	 * @return array<string, string>|null
	 */
	private function currentPrincipal(): ?array
	{
		$user = $this->application->getIdentity();

		if (!$user instanceof User || $user->guest === 1)
		{
			return null;
		}

		return [
			'uri' => 'principals/' . (int) $user->id,
			'{DAV:}displayname' => (string) $user->name,
			'{http://sabredav.org/ns}email-address' => (string) $user->email,
		];
	}
}
