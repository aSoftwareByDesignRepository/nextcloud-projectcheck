<?php

declare(strict_types=1);

/**
 * Contract: project-detail invoicing actions stay honest and uncluttered.
 *
 * Settle buttons must only render when the materialized counters say the
 * step can actually do work (no "0 affected" dead ends), the pipeline gets
 * a single primary owner, and the combined close-out wizard plus the
 * cross-app InvoiceCheck links live behind the More-options disclosure.
 *
 * @copyright Copyright (c) 2026, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

class InvoicingActionsContractTest extends TestCase
{
	private static function template(): string
	{
		$path = dirname(__DIR__, 3) . '/templates/project-detail.php';
		self::assertFileExists($path);
		return (string) file_get_contents($path);
	}

	public function testSettleButtonsAreGatedOnCounters(): void
	{
		$tpl = self::template();
		self::assertStringContainsString('$stlCanInvoice = $stlCanSettle && $stlOpenHours > 0', $tpl);
		self::assertStringContainsString('$stlCanMarkPaid = $stlCanSettle && $stlInvoicedHours > 0', $tpl);
		self::assertStringContainsString('if ($stlCanInvoice)', $tpl);
		self::assertStringContainsString('if ($stlCanMarkPaid)', $tpl);
	}

	public function testReviewLinkOnlyWhenOpenHoursExist(): void
	{
		$tpl = self::template();
		self::assertStringContainsString('$stlShowReviewLink = $stlOpenHours > 0', $tpl);
		self::assertStringContainsString('if ($stlShowReviewLink)', $tpl);
	}

	public function testCloseOutAndCrossAppLinksLiveBehindMoreOptions(): void
	{
		$tpl = self::template();
		$detailsPos = strpos($tpl, 'pc-invoicing-actions__more');
		self::assertNotFalse($detailsPos, 'More-options disclosure missing');
		self::assertStringContainsString('pc-advanced-details', $tpl);
		self::assertStringContainsString('pc-advanced-details__summary', $tpl);

		$closeOut = strpos($tpl, 'data-settle-action="close_out"', $detailsPos);
		$createLink = strpos($tpl, "invoicingCheckCreateUrl'])", $detailsPos);
		$receivablesLink = strpos($tpl, "invoicingCheckReceivablesUrl'])", $detailsPos);
		self::assertNotFalse($closeOut);
		self::assertNotFalse($createLink);
		self::assertNotFalse($receivablesLink);
	}

	public function testEachSettleActionRendersExactlyOnce(): void
	{
		$tpl = self::template();
		foreach (['invoice_open', 'mark_paid', 'close_out'] as $action) {
			self::assertSame(
				1,
				substr_count($tpl, 'data-settle-action="' . $action . '"'),
				'settle action ' . $action . ' must have exactly one owner'
			);
		}
	}

	public function testSinglePrimaryPipelineStep(): void
	{
		$tpl = self::template();
		// mark_paid is primary only when the invoice step is absent.
		self::assertStringContainsString("$stlCanInvoice ? 'secondary' : 'primary'", $tpl);
	}
}
