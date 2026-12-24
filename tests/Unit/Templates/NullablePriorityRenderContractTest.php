<?php

declare(strict_types=1);

/**
 * Contract: nullable project priority never reaches $l->t() as null/''.
 *
 * Legacy rows carry priority = NULL. Nextcloud's L10N throws on an empty
 * msgid, so an unguarded `$l->t($project->getPriority())` turns the whole
 * page into a 500 (regression: projects list with a settlement filter,
 * 2026-12-23; earlier project detail, 2026-12-08).
 *
 * @copyright Copyright (c) 2026, Software by Design
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

class NullablePriorityRenderContractTest extends TestCase
{
	private static function read(string $relative): string
	{
		$path = dirname(__DIR__, 3) . '/' . $relative;
		self::assertFileExists($path);
		$content = file_get_contents($path);
		self::assertIsString($content);
		return $content;
	}

	/**
	 * @return list<array{0:string}>
	 */
	public function templateProvider(): array
	{
		return [
			['templates/projects.php'],
			['templates/customer-detail.php'],
			['templates/project-detail.php'],
		];
	}

	/**
	 * @dataProvider templateProvider
	 */
	public function testPriorityIsNormalisedBeforeTranslation(string $relative): void
	{
		$tpl = self::read($relative);

		self::assertStringNotContainsString(
			'$l->t($project->getPriority())',
			$tpl,
			$relative . ': raw nullable priority passed to $l->t()',
		);
		self::assertStringNotContainsString(
			'strtolower($project->getPriority())',
			$tpl,
			$relative . ': strtolower() on a nullable priority',
		);
		self::assertMatchesRegularExpression(
			'/\$priorityValue\s*=\s*trim\(\(string\)\(\$project->getPriority\(\)\s*\?\?\s*\'\'\)\);/',
			$tpl,
			$relative . ': priority must be normalised once as $priorityValue',
		);
		self::assertStringContainsString("\$priorityValue !== ''", $tpl);
	}
}
