<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Tests\Unit\Public;

use OCA\ProjectCheck\Db\Project;
use OCA\ProjectCheck\Db\TimeEntryMapper;
use OCA\ProjectCheck\Public\ProjectTimeReadFacade;
use OCA\ProjectCheck\Service\ProjectService;
use PHPUnit\Framework\TestCase;

final class ProjectTimeReadFacadeIdentityTest extends TestCase
{
    private function project(int $id, string $name, string $customerName, string $status = 'Active'): Project
    {
        $project = new Project();
        $project->setId($id);
        $project->setName($name);
        $project->setCustomerId(77);
        $project->setCustomerName($customerName);
        $project->setStatus($status);
        $project->setProjectType('client');
        return $project;
    }

    public function testDescribesVisibleProjectIdentityWithoutHtmlLossAndMarksArchivedUnavailable(): void
    {
        $active = $this->project(17, 'Rettung ← übergröß® & "Anführung"', 'Müller Ünïçødé · Kunde');
        $archived = $this->project(18, 'Archived project', 'Legacy customer', 'Archived');
        $service = $this->createMock(ProjectService::class);
        $service->method('getProject')->willReturnCallback(static fn(int $id): ?Project => match ($id) {
            17 => $active,
            18 => $archived,
            default => null,
        });
        $service->method('canUserAccessProject')->willReturnCallback(static fn(string $uid, int $id): bool => $uid === 'owner' && in_array($id, [17, 18], true));
        $service->method('canUserAddTimeEntryForProject')->willReturnCallback(static fn(string $uid, int $id): bool => $uid === 'owner' && $id === 17);
        $facade = new ProjectTimeReadFacade($this->createMock(TimeEntryMapper::class), $service);

        $result = $facade->describeProjectsForTimeActor('owner', [17, 18, 19]);
        self::assertTrue($result->ok);
        $rows = $result->data['projects'];
        self::assertSame('available', $rows[17]['state']);
        self::assertTrue($rows[17]['bookable']);
        self::assertSame('Rettung ← übergröß® & "Anführung"', $rows[17]['name']);
        self::assertSame('Müller Ünïçødé · Kunde', $rows[17]['customerName']);
        self::assertSame('unavailable', $rows[18]['state']);
        self::assertFalse($rows[18]['bookable']);
        self::assertSame('Archived project', $rows[18]['name'], 'visible legacy projects may remain identifiable without becoming bookable');
        self::assertSame('unavailable', $rows[19]['state']);
        self::assertNull($rows[19]['name']);
        self::assertNull($rows[19]['customerName']);
    }

    public function testInaccessibleProjectDoesNotLeakLabels(): void
    {
        $project = $this->project(17, 'Secret project', 'Secret customer');
        $service = $this->createMock(ProjectService::class);
        $service->method('getProject')->willReturn($project);
        $service->method('canUserAccessProject')->willReturn(false);
        $service->method('canUserAddTimeEntryForProject')->willReturn(false);
        $facade = new ProjectTimeReadFacade($this->createMock(TimeEntryMapper::class), $service);

        $result = $facade->describeProjectsForTimeActor('stranger', [17]);
        self::assertTrue($result->ok);
        $row = $result->data['projects'][17];
        self::assertSame('unavailable', $row['state']);
        self::assertFalse($row['bookable']);
        self::assertNull($row['name']);
        self::assertNull($row['customerName']);
    }
}
