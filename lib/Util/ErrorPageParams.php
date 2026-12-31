<?php

declare(strict_types=1);

/**
 * Consistent parameters for templates/error.php.
 *
 * @copyright Copyright (c) 2026, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Util;

use OCA\ProjectCheck\Service\InstanceBrandService;
use OCP\IL10N;
use OCP\IURLGenerator;

final class ErrorPageParams
{
	/**
	 * @return array{l: IL10N, message: string, homeUrl: string, homeLabel: string, instanceName: string, secondaryUrl: ?string, secondaryLabel: ?string}
	 */
	public static function build(
		IL10N $l,
		IURLGenerator $urlGenerator,
		string $message,
		?string $secondaryRoute = 'projectcheck.dashboard.index',
		?string $secondaryLabel = null,
		?InstanceBrandService $instanceBrand = null,
	): array {
		$secondaryUrl = null;
		$resolvedSecondaryLabel = null;
		if ($secondaryRoute !== null) {
			$secondaryUrl = $urlGenerator->linkToRoute($secondaryRoute);
			$resolvedSecondaryLabel = $secondaryLabel ?? $l->t('Back to Dashboard');
		}

		$instanceName = self::resolveBrandName($instanceBrand);

		return [
			'l' => $l,
			'message' => $message,
			'homeUrl' => $urlGenerator->linkToDefaultPageUrl(),
			'homeLabel' => $l->t('Go to your %s', [$instanceName]),
			'instanceName' => $instanceName,
			'secondaryUrl' => $secondaryUrl,
			'secondaryLabel' => $resolvedSecondaryLabel,
		];
	}

	/**
	 * Unauthenticated / guest layout: no in-app navigation (user must log in).
	 *
	 * @return array{l: IL10N, message: string, homeUrl: string, homeLabel: string, instanceName: string, secondaryUrl: ?string, secondaryLabel: ?string}
	 */
	public static function forGuest(IL10N $l, IURLGenerator $urlGenerator, string $message, ?InstanceBrandService $instanceBrand = null): array
	{
		return self::build($l, $urlGenerator, $message, null, null, $instanceBrand);
	}

	/**
	 * @return array{l: IL10N, message: string, homeUrl: string, homeLabel: string, instanceName: string, secondaryUrl: ?string, secondaryLabel: ?string}
	 */
	public static function forProjectsIndex(IL10N $l, IURLGenerator $urlGenerator, string $message, ?InstanceBrandService $instanceBrand = null): array
	{
		return self::build(
			$l,
			$urlGenerator,
			$message,
			'projectcheck.project.index',
			$l->t('Back to Projects'),
			$instanceBrand,
		);
	}

	/**
	 * @return array{l: IL10N, message: string, homeUrl: string, homeLabel: string, instanceName: string, secondaryUrl: ?string, secondaryLabel: ?string}
	 */
	public static function forCustomersIndex(IL10N $l, IURLGenerator $urlGenerator, string $message, ?InstanceBrandService $instanceBrand = null): array
	{
		return self::build(
			$l,
			$urlGenerator,
			$message,
			'projectcheck.customer.index',
			$l->t('Back to Customers'),
			$instanceBrand,
		);
	}

	private static function resolveBrandName(?InstanceBrandService $instanceBrand): string
	{
		if ($instanceBrand !== null) {
			return $instanceBrand->name();
		}
		try {
			return \OCP\Server::get(InstanceBrandService::class)->name();
		} catch (\Throwable) {
			return InstanceBrandService::FALLBACK_NAME;
		}
	}
}
