<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Tests\Unit\Service;

use OCA\ProjectCheck\Service\InstanceBrandService;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

final class InstanceBrandServiceTest extends TestCase
{
	public function testReturnsConfiguredThemingName(): void
	{
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')
			->with('theming', 'name', InstanceBrandService::FALLBACK_NAME)
			->willReturn('Acme Workspace');

		self::assertSame('Acme Workspace', (new InstanceBrandService($config))->name());
	}

	public function testFallsBackWhenNameEmpty(): void
	{
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturn('   ');

		self::assertSame('Nextcloud', (new InstanceBrandService($config))->name());
	}
}
