<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Tests\Unit\Public;

use OCA\ProjectCheck\Public\ProjectTimeWriteFacade;
use PHPUnit\Framework\TestCase;

final class ProjectTimeWriteFacadePrecisionTest extends TestCase
{
    public function testCentiHourConversionIsExplicitAndHalfUp(): void
    {
        $oneMinute = ProjectTimeWriteFacade::centiHoursForMinutes(1);
        self::assertSame(0.02, $oneMinute['hours']);
        self::assertSame(1.2, $oneMinute['accountedMinutes']);
        self::assertSame(12, $oneMinute['deltaSeconds']);

        $twentyNineMinutes = ProjectTimeWriteFacade::centiHoursForMinutes(29);
        self::assertSame(0.48, $twentyNineMinutes['hours']);
        self::assertSame(28.8, $twentyNineMinutes['accountedMinutes']);
        self::assertSame(-12, $twentyNineMinutes['deltaSeconds']);

        $thirtyMinutes = ProjectTimeWriteFacade::centiHoursForMinutes(30);
        self::assertSame(0.5, $thirtyMinutes['hours']);
        self::assertEquals(30.0, $thirtyMinutes['accountedMinutes']);
        self::assertSame(0, $thirtyMinutes['deltaSeconds']);
    }

    public function testPayloadHashUsesPersistedAccountingValues(): void
    {
        $base = ProjectTimeWriteFacade::payloadHash(7, '2026-12-04', 0.02, 'Ticket HD-1');
        self::assertSame($base, ProjectTimeWriteFacade::payloadHash(7, '2026-12-04', 0.0200000001, 'Ticket HD-1'));
        self::assertNotSame($base, ProjectTimeWriteFacade::payloadHash(7, '2026-12-04', 0.03, 'Ticket HD-1'));
        self::assertNotSame($base, ProjectTimeWriteFacade::payloadHash(7, '2026-12-04', 0.02, 'Ticket HD-1 edited'));
        self::assertNotSame($base, ProjectTimeWriteFacade::payloadHash(8, '2026-12-04', 0.02, 'Ticket HD-1'));
    }
}
