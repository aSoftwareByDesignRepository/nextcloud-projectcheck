<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Public;

use OCA\ProjectCheck\Db\TimeEntryMapper;
use OCA\ProjectCheck\Service\ProjectService;

/** Server-only read facade for sibling capture apps. */
class ProjectTimeReadFacade
{
    public const FACADE_VERSION = 1;

    public function __construct(
        private readonly TimeEntryMapper $timeEntryMapper,
        private readonly ProjectService $projectService,
    ) {
    }

    public function listBookableProjects(string $actorUid, string $query = '', int $limit = 20): FacadeResult
    {
        $limit = min(max($limit, 1), 20);
        $query = trim(mb_substr($query, 0, 100));
        $projects = $this->projectService->getProjectsForUserTimeEntry($actorUid);
        $rows = [];
        foreach ($projects as $project) {
            if (!$project->allowsTimeTracking()) {
                continue;
            }
            $name = (string)$project->getName();
            $customerName = (string)$project->getCustomerName();
            if ($query !== '' && mb_stripos($name, $query) === false && mb_stripos($customerName, $query) === false) {
                continue;
            }
            $rows[] = [
                'projectId' => (int)$project->getId(),
                'name' => $name,
                'customerId' => (int)$project->getCustomerId(),
                'customerName' => $customerName,
                'status' => (string)$project->getStatus(),
                'projectType' => (string)$project->getProjectType(),
                'isOverhead' => $project->isOverhead(),
            ];
            if (count($rows) >= $limit) {
                break;
            }
        }

        return FacadeResult::success([
            'projects' => $rows,
            'count' => count($rows),
            'precision' => 'centi_hour',
        ]);
    }

    /** Returns true only when ProjectCheck itself permits this actor to add time to the project. */
    public function canBookProject(string $actorUid, int $projectId): FacadeResult
    {
        if ($projectId <= 0) {
            return FacadeResult::failure('validation_failed', 'Invalid project id.');
        }
        return FacadeResult::success(['allowed' => $this->projectService->canUserAddTimeEntryForProject($actorUid, $projectId)]);
    }

    /** @param list<int> $pcTimeEntryIds */
    public function inspectCaptureLinks(string $actorUid, array $pcTimeEntryIds): FacadeResult
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $pcTimeEntryIds), static fn(int $id): bool => $id > 0)));
        if (count($ids) > 200) {
            return FacadeResult::failure('validation_failed', 'At most 200 links may be inspected at once.');
        }
        $entries = $this->timeEntryMapper->findMapByIds($ids);
        $results = [];
        foreach ($ids as $id) {
            $entry = $entries[$id] ?? null;
            if ($entry === null || !$entry->isOwnedBy($actorUid)) {
                $results[$id] = ['state' => 'missing', 'pcTimeEntryId' => $id];
                continue;
            }
            $currentHash = ProjectTimeWriteFacade::payloadHash(
                (int)$entry->getProjectId(),
                $entry->getDate()->format('Y-m-d'),
                (float)$entry->getHours(),
                (string)$entry->getDescription()
            );
            $storedHash = (string)$entry->getSourcePayloadHash();
            $state = ($storedHash !== '' && hash_equals($storedHash, $currentHash)) ? 'valid' : 'modified_externally';
            $results[$id] = [
                'state' => $state,
                'pcTimeEntryId' => $id,
                'projectId' => (int)$entry->getProjectId(),
                'billingStatus' => $entry->getBillingStatus(),
                'billingLocked' => $entry->isBillingLocked(),
                'storedHours' => (float)$entry->getHours(),
            ];
        }
        return FacadeResult::success(['links' => $results]);
    }
}
