<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_freecaldav
 *
 * @copyright   (C) 2026 Oliver Oehme
 * @license     GNU General Public License version 3 or later
 */

declare(strict_types=1);

namespace OliverOehme\Component\FreeCalDav\Administrator\Authentication;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Sabre\DAV\Auth\Backend\AbstractBasic;
use Sabre\HTTP\RequestInterface;
use Sabre\HTTP\ResponseInterface;
use OliverOehme\Component\FreeCalDav\Administrator\Service\AccessContext;
use OliverOehme\Component\FreeCalDav\Administrator\Service\AccessRepository;
use OliverOehme\Component\FreeCalDav\Administrator\Service\ComponentParameters;

final class JoomlaAuthBackend extends AbstractBasic
{
	private ?string $authenticatedPrincipal = null;

	public function __construct(
		private readonly CMSApplication $application,
		private readonly UserFactoryInterface $userFactory,
		private readonly ComponentParameters $parameters,
		private readonly AccessRepository $access,
		private readonly AccessContext $context
	) {
		$this->setRealm('Joomla CalDAV');
	}

	/**
	 * @return array{bool, string}
	 */
	public function check(RequestInterface $request, ResponseInterface $response)
	{
		$result = parent::check($request, $response);

		if ($result[0] && $this->authenticatedPrincipal !== null)
		{
			return [true, $this->authenticatedPrincipal];
		}

		return $result;
	}

	protected function validateUserPass($username, $password)
	{
		$username = (string) $username;
		$password = (string) $password;
		$user = $this->parameters->tokenEnabled()
			? $this->authenticateToken($username, $password)
			: null;

		if (!$user instanceof User && $this->parameters->joomlaPasswordsEnabled())
		{
			$user = $this->authenticateUser($username, $password);
		}

		if (!$user instanceof User || $user->guest === 1 || (int) $user->block === 1)
		{
			return false;
		}

		$this->application->loadIdentity($user);
		$this->authenticatedPrincipal = 'principals/' . (int) $user->id;

		return true;
	}

	private function authenticateUser(string $username, string $password): ?User
	{
		PluginHelper::importPlugin('authentication');
		$response = Authentication::getInstance()->authenticate(
			['username' => $username, 'password' => $password],
			['action' => 'core.login.site']
		);

		if ($response->status != Authentication::STATUS_SUCCESS)
		{
			return null;
		}

		$authenticatedName = (string) ($response->username ?: $username);

		$user = $this->userFactory->loadUserByUsername($authenticatedName);

		if (!$user instanceof User)
		{
			return null;
		}

		$profile = $this->access->profileForUser((int) $user->id);

		if (is_array($profile))
		{
			if (!(bool) $profile['enabled'])
			{
				return null;
			}

			$this->context->restrict(
				(int) $profile['id'],
				null,
				(array) $profile['calendar_permissions']
			);
		}

		return $user;
	}

	private function authenticateToken(string $username, string $token): ?User
	{
		if ($token === '' || $username === '')
		{
			return null;
		}

		$grant = $this->access->authenticateToken($token);

		if (!is_array($grant))
		{
			return null;
		}

		$user = $this->userFactory->loadUserById((int) $grant['user_id']);
		$legacyUsername = (bool) $grant['legacy'] && $username === 'token';

		if (!$user instanceof User
			|| (!$legacyUsername && strcasecmp((string) $user->username, $username) !== 0))
		{
			return null;
		}

		$this->context->restrict(
			(int) $grant['profile_id'],
			(int) $grant['token_id'],
			(array) $grant['calendar_permissions']
		);

		return $user;
	}
}
