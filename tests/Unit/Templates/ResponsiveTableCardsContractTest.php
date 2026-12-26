<?php

declare(strict_types=1);

/**
 * Contract: prepared entity tables use explicit responsive cards at the
 * canonical 768px boundary and preserve labels/content geometry.
 *
 * @copyright Copyright (c) 2026, Software by Design
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

class ResponsiveTableCardsContractTest extends TestCase
{
	private static function read(string $relative): string
	{
		$path = dirname(__DIR__, 3) . '/' . $relative;
		self::assertFileExists($path);
		$content = file_get_contents($path);
		self::assertIsString($content);
		return $content;
	}

	public function testEveryPreparedEntityTableOptsIntoResponsiveCards(): void
	{
		foreach ([
			'templates/customer-detail.php',
			'templates/customers.php',
			'templates/dashboard.php',
			'templates/employee-detail.php',
			'templates/employees.php',
			'templates/parts/pc-project-type-years.php',
			'templates/project-detail.php',
			'templates/projects.php',
			'templates/time-entries.php',
		] as $template) {
			$source = self::read($template);
			self::assertMatchesRegularExpression(
				'/<table\b[^>]*class="[^"]*\bpc-table--responsive\b/s',
				$source,
				$template . ' must opt into the responsive-card variant explicitly',
			);
		}
	}

	public function testSharedCardTransformIsVariantScopedAndCoversRowHeadersAndAllRows(): void
	{
		$css = self::read('css/common/list-table.css');

		self::assertStringContainsString('@media (max-width: 768.98px)', $css);
		self::assertStringContainsString('.pc-list-panel .pc-data-table.pc-table--responsive tbody tr', $css);
		self::assertStringContainsString('.pc-list-panel .pc-data-table.pc-table--responsive tbody th', $css);
		self::assertStringContainsString('content: attr(data-label);', $css);
		self::assertStringContainsString('width: auto;', $css);
		self::assertStringContainsString('white-space: normal;', $css);
		self::assertStringContainsString('overflow-wrap: break-word;', $css);
		self::assertStringNotContainsString(
			'.pc-list-panel .pc-data-table tbody tr[data-entry-id],',
			$css,
			'card rows must not depend on entity-specific data hooks (employee rates have none)',
		);
	}

	public function testProjectTitlesAndBadgesCannotClipInsideCards(): void
	{
		$css = self::read('css/common/list-table.css');

		self::assertStringContainsString('#app-content.pc-app .pc-list-panel .pc-data-table.pc-table--responsive a.project-title', $css);
		self::assertStringContainsString('display: inline-block;', $css);
		self::assertStringContainsString('overflow: visible;', $css);
		self::assertStringContainsString('text-overflow: clip;', $css);
		self::assertStringContainsString('.pc-list-panel .pc-data-table.pc-table--responsive .project-badges', $css);
	}

	public function testCardBoundaryHasNo721To768DesktopTableTrap(): void
	{
		$listCss = self::read('css/common/list-table.css');
		$projectsCss = self::read('css/projects.css');
		$productivityCss = self::read('css/common/productivity.css');
		$timeEntriesCss = self::read('css/time-entries.css');

		self::assertStringNotContainsString('@media (max-width: 720.98px)', $listCss);
		self::assertStringNotContainsString('@media (min-width: 721px) and (max-width: 1199.98px)', $listCss);
		self::assertStringNotContainsString('@media (min-width: 721px) and (max-width: 1199.98px)', $projectsCss);
		self::assertStringContainsString('@media (min-width: 769px) and (max-width: 1199.98px)', $listCss);
		self::assertStringContainsString('@media (max-width: 768.98px)', $productivityCss);
		self::assertStringContainsString('@media (max-width: 768.98px)', $timeEntriesCss);
	}

	public function testProjectTypeAnalysisCardsWrapTypeNamesAndShares(): void
	{
		$css = self::read('css/common/productivity.css');

		self::assertStringContainsString('.pc-type-analysis__table.pc-table--responsive tbody td', $css);
		self::assertStringContainsString('.pc-type-analysis__table.pc-table--responsive tbody th', $css);
		self::assertStringContainsString('.pc-type-analysis__table.pc-table--responsive .pc-type-analysis__type > span:last-child', $css);
		self::assertStringContainsString('flex-wrap: wrap;', $css);
		self::assertStringContainsString('border-radius: var(--pc-radius-md, 12px);', $css);
		self::assertStringContainsString('@media (max-width: 639.98px)', $css);
	}
}
