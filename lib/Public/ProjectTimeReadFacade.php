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

    /**
     * Describe already-linked projects for sibling capture apps without widening visibility.
     *
     * Labels are included only when ProjectCheck's ordinary project-access predicate
     * permits the actor to see the project. Missing, revoked, archived, and otherwise
     * non-bookable projects all fail closed as `unavailable`; archived-but-visible
     * projects may keep their truthful label so legacy links remain identifiable.
     *
     * @param list<int> $projectIds
     */
    public function describeProjectsForTimeActor(string $actorUid, array $projectIds): FacadeResult
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $projectIds), static fn(int $id): bool => $id > 0)));
        if (count($ids) > 200) {
            return FacadeResult::failure('validation_failed', 'At most 200 projects may be described at once.');
        }
        $rows = [];
        foreach ($ids as $projectId) {
            $project = $this->projectService->getProject($projectId);
            $accessible = $project !== null && $this->projectService->canUserAccessProject($actorUid, $projectId);
            $bookable = $project !== null && $this->projectService->canUserAddTimeEntryForProject($actorUid, $projectId);
            $row = [
                'projectId' => $projectId,
                'state' => $accessible && $bookable ? 'available' : 'unavailable',
                'bookable' => $bookable,
                'name' => null,
                'customerId' => null,
                'customerName' => null,
                'status' => null,
                'projectType' => null,
                'isOverhead' => null,
            ];
            if ($project !== null && $accessible) {
                $row['name'] = mb_substr((string)$project->getName(), 0, 200);
                $row['customerId'] = (int)$project->getCustomerId();
                $row['customerName'] = mb_substr((string)$project->getCustomerName(), 0, 200);
                $row['status'] = (string)$project->getStatus();
                $row['projectType'] = (string)$project->getProjectType();
                $row['isOverhead'] = $project->isOverhead();
            }
            $rows[$projectId] = $row;
        }
        return FacadeResult::success(['projects' => $rows]);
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
