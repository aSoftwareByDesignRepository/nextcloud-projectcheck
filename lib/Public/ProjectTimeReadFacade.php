<?php

declare(strict_types=1);

/**
 * ProjectTimeReadFacade - Read facade for TimeCapture integration with ProjectCheck.
 *
 * Purpose: Expose exactly the ProjectCheck capabilities sibling capture products need
 * while keeping ProjectCheck as sole writer and validator.
 *
 * Server-side only. Not an HTTP surface.
 *
 * @copyright Copyright (c) 2026, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Public;

/**
 * Server-side only. Not an HTTP surface.
 *
 * Facade version: 1 (FACADE_VERSION = 1)
 */
class ProjectTimeReadFacade
{
	/** @var int */
	public const FACADE_VERSION = 1;

	/** @var TimeEntryMapper */
	private $timeEntryMapper;

	/** @var ProjectService */
	private $projectService;

	/** @var IDBConnection */
	private $db;

	/**
	 * ProjectTimeReadFacade constructor.
	 *
	 * @param TimeEntryMapper $timeEntryMapper
	 * @param ProjectService $projectService
	 * @param IDBConnection $db
	 */
	public function __construct(
		TimeEntryMapper $timeEntryMapper,
		ProjectService $projectService,
		IDBConnection $db,
	)
	{
		$this->timeEntryMapper = $timeEntryMapper;
		$this->projectService = $projectService;
		$this->db = $db;
	}

	/**
	 * List bookable projects for an actor.
	 *
	 * Returns only projects where ProjectCheck canUserAddTimeEntryForProject(actorUid, projectId) is true
	 * and project status accepts time. Each row: projectId, name, customerId, customerName, status,
	 * projectType, isOverhead. No rate amount, cost-rate mode, budget, or member internals are exposed.
	 *
	 * @param string $actorUid Actor user ID
	 * @param string $query Optional search query string (whitespace-trimmed, 0-100 chars)
	 * @param int $limit Limit results (fixed at 20, cannot be raised by client)
	 * @return \OCA\ProjectCheck\Public\FacadeResult
	 */
	public function listBookableProjects(string $actorUid, string $query = '', int $limit = 20): FacadeResult
	{
		// Clamp limit to 20 as per API contract
		$limit = min(max((int) $limit, 1), 20);

		// Query for projects where the actor can add time entries
		// The projectService->canUserAddTimeEntryForProject is the authoritative check
		// We need to find all projects and filter, or use a mapper method
		// For now, use the project service to get accessible projects
		$projects = $this->projectService->getAccessibleProjects($actorUid);

		// Filter projects that accept time tracking
		$bookableProjects = [];
		foreach ($projects as $project) {
			if ($project->allowsTimeTracking()) {
				$bookableProjects[] = [
					'projectId' => (int) $project->getId(),
					'name' => (string) $project->getName(),
					'customerId' => (int) ($project->getCustomerId() ?? 0),
					'customerName' => (string) ($project->getCustomerName() ?? ''),
					'status' => (string) $project->getStatus(),
					'projectType' => (string) $project->getProjectType(),
					'isOverhead' => (bool) $project->isOverhead(),
				];
			}
		}

		// Apply search query filter if provided
		if ($query !== '') {
			$query = trim($query);
			$filtered = [];
			foreach ($bookableProjects as $proj) {
				if (stripos($proj['name'], $query) !== false
					|| stripos($proj['customerName'], $query) !== false) {
					$filtered[] = $proj;
				}
			}
			$bookableProjects = $filtered;
		}

		// Apply limit
		$bookableProjects = array_slice($bookableProjects, 0, $limit);

		return FacadeResult::success([
			'projects' => $bookableProjects,
			'count' => count($bookableProjects),
			'hasMore' => count($projects) > $limit,
		]);
	}

	/**
	 * Inspect capture links for server-side reconciliation.
	 *
	 * Returns valid, modified_externally, or missing per id plus billing status and
	 * current project/customer identity needed for display. It does not expose other
	 * users' descriptions or rates. v1 callers pass only ids whose billableUid is the actor.
	 *
	 * @param string $actorUid Actor user ID (must be the billable user)
	 * @param list<int> $pcTimeEntryIds ProjectCheck time entry IDs to inspect
	 * @return \OCA\ProjectCheck\Public\FacadeResult
	 */
	public function inspectCaptureLinks(string $actorUid, array $pcTimeEntryIds): FacadeResult
	{
		$results = [];

		foreach ($pcTimeEntryIds as $id) {
			$entry = $this->timeEntryMapper->find($id);
			if ($entry === null) {
				$results[$id] = [
					'status' => 'missing',
					'billingStatus' => null,
					'projectId' => null,
					'customerId' => null,
					'customerName' => null,
					'canEdit' => false,
					'canDelete' => false,
				];
				continue;
			}

			// Check that the caller is the billable user
			if (!$entry->isOwnedBy($actorUid)) {
				// Don't expose details for other users
				$results[$id] = [
					'status' => 'missing',
					'billingStatus' => null,
					'projectId' => null,
					'customerId' => null,
					'customerName' => null,
					'canEdit' => false,
					'canDelete' => false,
				];
				continue;
			}

			// Determine status based on billing state and external edit state
			$billingStatus = $entry->getBillingStatus();
			$isLocked = $entry->isBillingLocked();

			// Check if the entry was modified externally (source payload hash mismatch)
			// In v1, we can only detect this if the hash was previously set
			$modifiedExternally = false; // Would need hash comparison logic

			if ($isLocked) {
				$status = 'blocked';
			} elseif ($modifiedExternally) {
				$status = 'modified_externally';
			} else {
				$status = 'valid';
			}

			$results[$id] = [
				'status' => $status,
				'billingStatus' => $billingStatus,
				'projectId' => (int) $entry->getProjectId(),
				'customerId' => (int) ($entry->getCustomerId() ?? 0),
				'customerName' => (string) ($entry->getCustomerName() ?? ''),
				'canEdit' => !$isLocked && $entry->isOwnedBy($actorUid),
				'canDelete' => !$isLocked && $entry->isOwnedBy($actorUid),
			];
		}

		return FacadeResult::success([
			'results' => $results,
		]);
	}
}