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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Uri\Uri;

final class TransportUri
{
	public function __construct(
		private readonly CMSApplication $application,
		private readonly ComponentParameters $parameters
	) {
	}

	public function directEndpoint(): string
	{
		return Uri::root()
			. 'index.php?option=com_freecaldav&task=server.handle';
	}

	public function rewriteEndpoint(): string
	{
		return rtrim(Uri::root(), '/') . $this->parameters->rewritePath();
	}

	/**
	 * @return array{base: string, request: string, path: string, direct: bool}
	 */
	public function sabreUris(): array
	{
		$sitePath = rtrim(Uri::root(true), '/');
		$requestPath = (string) parse_url(
			(string) ($_SERVER['REQUEST_URI'] ?? '/'),
			PHP_URL_PATH
		);
		$rewriteBase = $sitePath . $this->parameters->rewritePath();
		$markedRewrite = $this->application->getInput()->getInt(
			'caldav_rewrite',
			0
		) === 1;
		$isRewrite = $markedRewrite
			|| $requestPath === rtrim($rewriteBase, '/')
			|| str_starts_with($requestPath, $rewriteBase);

		$internalPath = self::resolveInternalPath(
			$this->application->getInput()->getString('caldav_path', ''),
			$requestPath,
			$rewriteBase,
			$markedRewrite
		);

		$base = $isRewrite
			? $rewriteBase
			: $sitePath
				. '/index.php?option=com_freecaldav'
				. '&task=server.handle&caldav_path=/';

		return [
			'base' => $base,
			'request' => $base . $internalPath,
			'path' => $internalPath,
			'direct' => !$isRewrite,
		];
	}

	private static function resolveInternalPath(
		string $parameterPath,
		string $requestPath,
		string $rewriteBase,
		bool $markedRewrite
	): string {
		$internalPath = trim($parameterPath, '/');

		if (!$markedRewrite && $internalPath === '')
		{
			$internalPath = trim(
				substr($requestPath, strlen($rewriteBase)),
				'/'
			);
		}

		return $internalPath;
	}
}
