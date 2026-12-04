<?php

declare(strict_types=1);

/**
 * ProjectTimeWriteFacade - Write facade for TimeCapture integration with ProjectCheck.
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
class ProjectTimeWriteFacade
{
	/** @var int */
	public const FACADE_VERSION = 1;

	/** @var \OCP\IDBConnection */
	private $db;

	/** @var \OCA\ProjectCheck\Service\TimeEntryService */
	private $timeEntryService;

	/** @var \OCA\ProjectCheck\Service\ProjectService */
	private $projectService;

	/** @var \OCA\ProjectCheck\Service\HourlyRateService */
	private $hourlyRateService;

	/**
	 * ProjectTimeWriteFacade constructor.
	 *
	 * @param \OCP\IDBConnection $db
	 * @param \OCA\ProjectCheck\Service\TimeEntryService $timeEntryService
	 * @param \OCA\ProjectCheck\Service\ProjectService $projectService
	 * @param \OCA\ProjectCheck\Service\HourlyRateService $hourlyRateService
	 */
	public function __construct(
		\OCP\IDBConnection $db,
		\OCA\ProjectCheck\Service\TimeEntryService $timeEntryService,
		\OCA\ProjectCheck\Service\ProjectService $projectService,
		\OCA\ProjectCheck\Service\HourlyRateService $hourlyRateService,
	)
	{
		$this->db = $db;
		$this->timeEntryService = $timeEntryService;
		$this->projectService = $projectService;
		$this->hourlyRateService = $hourlyRateService;
	}

	/**
	 * Upsert a capture time entry.
	 *
	 * @param \OCA\ProjectCheck\Public\ProjectTimeWriteRequest $request
	 * @return \OCA\ProjectCheck\Public\FacadeResult
	 */
	public function upsertCapture(\OCA\ProjectCheck\Public\ProjectTimeWriteRequest $request): \OCA\ProjectCheck\Public\FacadeResult
	{
		// 1. actorUid must equal billableUid; mismatches → permission_denied
		if ($request->actorUid !== $request->billableUid) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('permission_denied', null,
				['actorUid and billableUid must match']);
		}

		$actorUid = $request->actorUid;
		$billableUid = $request->billableUid;
		$sourceApp = $request->sourceApp;
		$sourceKey = $request->sourceKey;

		// 2. Resolve project and permissions using existing ProjectCheck services.
		// Invisible or forbidden project returns permission_denied without disclosing whether the id exists.
		if (!$this->projectService->canUserAddTimeEntryForProject($actorUid, $request->projectId)) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('permission_denied', null,
				['project' => 'User does not have permission to add time to this project']);
		}

		// 3. Resolve hourly rate server-side exactly as normal ProjectCheck creation.
		// Client input never includes a rate.
		$parsedDate = \DateTime::createFromFormat('Y-m-d', $request->workDate);
		if (!$parsedDate) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('invalid_work_date', null,
				['workDate' => 'Invalid date format']);
		}
		$resolvedRate = $this->hourlyRateService->resolveForTimeEntry(
			$request->projectId,
			$billableUid,
			$parsedDate
		);

		// 4. Duration validation already done in request validation, but double-check
		if ($request->durationMinutes < 1 || $request->durationMinutes > 1440) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('invalid_duration_minutes', null,
				['durationMinutes' => 'Duration must be between 1 and 1440 minutes']);
		}

		// 5. If existingPcEntryId is present, the row must belong to billableUid and carry the same (sourceApp, sourceKey).
		//    Otherwise return not_found/permission_denied without updating.
		//    If existingPcEntryId is absent, look up (sourceApp, sourceKey) first and update that entry instead of inserting.
		$existingEntryId = $request->existingPcEntryId;

		$description = substr(trim($request->description), 0, 1000);
		$normalizedHours = \OCA\ProjectCheck\Util\Money::round((float) $request->durationMinutes / 60.0, 2);

		$payloadData = [
			'project_id' => $request->projectId,
			'work_date' => $request->workDate,
			'hours' => $normalizedHours,
			'description' => $description,
		];

		// Compute the source payload hash
		$canonical = json_encode([
			'project_id' => $payloadData['project_id'],
			'work_date' => $payloadData['work_date'],
			'hours' => $normalizedHours,
			'description' => $description,
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$payloadHash = hash('sha256', $canonical);

		if ($existingEntryId !== null && $existingEntryId > 0) {
			// --- UPDATE EXISTING ENTRY ---
			$entry = $this->timeEntryService->getTimeEntry($existingEntryId);
			if ($entry === null) {
				return \OCA\ProjectCheck\Public\FacadeResult::failure('not_found', null,
					['entry' => 'Time entry not found']);
			}

			// Check ownership: entry must belong to billableUid
			if (!$entry->isOwnedBy($billableUid)) {
				return \OCA\ProjectCheck\Public\FacadeResult::failure('permission_denied', null,
					['entry' => 'Time entry does not belong to the billable user']);
			}

			// Check source key match
			$entrySourceApp = $entry->getSourceApp() ?? '';
			$entrySourceKey = $entry->getSourceKey() ?? '';
			if ($entrySourceApp !== $sourceApp || $entrySourceKey !== $sourceKey) {
				return \OCA\ProjectCheck\Public\FacadeResult::failure('projectcheck_link_broken', null,
					['sourceKey' => 'Source key mismatch for this entry']);
			}

			// Check billing lock: entries in invoiced or paid state reject content update
			if ($entry->isBillingLocked()) {
				return \OCA\ProjectCheck\Public\FacadeResult::failure('billing_locked', null,
					['entry' => 'Time entry is invoiced or paid and cannot be edited']);
			}

			// Update the entry content through TimeEntryService
			try {
				$this->timeEntryService->updateTimeEntry(
					$existingEntryId,
					[
						'project_id' => $request->projectId,
						'date' => $request->workDate,
						'hours' => (float) $request->durationMinutes / 60.0,
						'description' => $request->description,
					],
					$billableUid
				);
			} catch (\OCP\Service\Exception $e) {
				return \OCA\ProjectCheck\Public\FacadeResult::failure('projectcheck_validation_failed', null,
					['error' => $e->getMessage()]);
			}

			// 11. After every facade write, ProjectCheck stores source_payload_hash = sha256
			// in the same ProjectCheck transaction as the entry write, over a canonical tuple
			// of the persisted accounting values: project id, work date, normalized stored hours, and trimmed description.
			// Normal ProjectCheck web/mobile edits do not update this hash.
			// Use direct DB update to store source metadata
			$this->storeSourceMetadata($existingEntryId, $sourceApp, $sourceKey, $payloadData, $payloadHash);

			return \OCA\ProjectCheck\Public\FacadeResult::success([
				'entry_id' => $existingEntryId,
				'source_app' => $sourceApp,
				'source_key' => $sourceKey,
				'source_payload_hash' => $payloadHash,
				'project_id' => $request->projectId,
				'work_date' => $request->workDate,
				'duration_minutes' => $request->durationMinutes,
				'description' => $request->description,
				'hourly_rate' => $resolvedRate,
				'billing_status' => $entry->getBillingStatus(),
			]);
		} else {
			// --- INSERT OR UPDATE BY SOURCE KEY ---
			// Look up (sourceApp, sourceKey) first using direct DB query
			$existingBySource = $this->findEntryBySourceKeys($sourceApp, $sourceKey);

			if ($existingBySource !== null) {
				// Entry exists with same source key - update it
				$entryId = $existingBySource->getId();

				// Check ownership
				if (!$existingBySource->isOwnedBy($billableUid)) {
					return \OCA\ProjectCheck\Public\FacadeResult::failure('permission_denied', null,
						['entry' => 'Time entry does not belong to the billable user']);
				}

				// Check billing lock
				if ($existingBySource->isBillingLocked()) {
					return \OCA\ProjectCheck\Public\FacadeResult::failure('billing_locked', null,
						['entry' => 'Time entry is invoiced or paid and cannot be edited']);
				}

				// Update the entry content
				try {
					$this->timeEntryService->updateTimeEntry(
						$entryId,
						[
							'project_id' => $request->projectId,
							'date' => $request->workDate,
							'hours' => (float) $request->durationMinutes / 60.0,
							'description' => $request->description,
						],
						$billableUid
					);
				} catch (\OCP\Service\Exception $e) {
					return \OCA\ProjectCheck\Public\FacadeResult::failure('projectcheck_validation_failed', null,
						['error' => $e->getMessage()]);
				}

				// Store source payload hash
				$this->storeSourceMetadata($entryId, $sourceApp, $sourceKey, $payloadData, $payloadHash);

				return \OCA\ProjectCheck\Public\FacadeResult::success([
					'entry_id' => $entryId,
					'source_app' => $sourceApp,
					'source_key' => $sourceKey,
					'source_payload_hash' => $payloadHash,
					'project_id' => $request->projectId,
					'work_date' => $request->workDate,
					'duration_minutes' => $request->durationMinutes,
					'description' => $request->description,
					'hourly_rate' => $resolvedRate,
					'billing_status' => $existingBySource->getBillingStatus(),
				]);
			} else {
				// No existing entry with this source key - insert new entry
				// Create a new TimeEntry via the service
				$timeEntry = new \OCA\ProjectCheck\Db\TimeEntry();
				$timeEntry->setProjectId($request->projectId);
				$timeEntry->setUserId($billableUid);
				$timeEntry->setSourceApp($sourceApp);
				$timeEntry->setSourceKey($sourceKey);
				$parsedDate->setTime(0, 0, 0);
				$timeEntry->setDate($parsedDate);
				$timeEntry->setHours((float) $request->durationMinutes / 60.0);
				$timeEntry->setDescription($request->description);
				$timeEntry->setHourlyRate($resolvedRate);
				$timeEntry->setCreatedAt(new \DateTime());
				$timeEntry->setUpdatedAt(new \DateTime());
				// Settlement (spec D7): overhead projects never bill — entries start excluded; everything else starts open.
				$project = $this->projectService->getProject($request->projectId);
				$projectType = $project !== null ? (string) $project->getProjectType() : '';
				$timeEntry->setBillingStatus(\OCA\ProjectCheck\Util\BillingStatus::initialForProjectType($projectType));

				// Insert in a transaction using the mapper directly
				$this->db->beginTransaction();
				try {
					$mapper = new \OCA\ProjectCheck\Db\TimeEntryMapper($this->db);
					$inserted = $mapper->insert($timeEntry);
					$this->db->commit();

					return \OCA\ProjectCheck\Public\FacadeResult::success([
						'entry_id' => (int) $inserted->getId(),
						'source_app' => $sourceApp,
						'source_key' => $sourceKey,
						'source_payload_hash' => $payloadHash,
						'project_id' => $request->projectId,
						'work_date' => $request->workDate,
						'duration_minutes' => $request->durationMinutes,
						'description' => $request->description,
						'hourly_rate' => $resolvedRate,
						'billing_status' => $timeEntry->getBillingStatus(),
					]);
				} catch (\Throwable $e) {
					$this->db->rollBack();
					return \OCA\ProjectCheck\Public\FacadeResult::failure('projectcheck_validation_failed', null,
						['error' => $e->getMessage()]);
				}
			}
		}
	}

	/**
	 * Delete a capture time entry.
	 *
	 * @param string $actorUid Actor user ID (must be the billable user)
	 * @param string $billableUid Owner of the ProjectCheck time entry
	 * @param int $pcTimeEntryId ProjectCheck time entry ID to delete
	 * @return \OCA\ProjectCheck\Public\FacadeResult
	 */
	public function deleteCapture(string $actorUid, string $billableUid, int $pcTimeEntryId): \OCA\ProjectCheck\Public\FacadeResult
	{
		// 2. actorUid must equal billableUid; mismatches → permission_denied
		if ($actorUid !== $billableUid) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('permission_denied', null,
				['actorUid' => 'Actor must match billable user']);
		}

		// Look up the entry using the time entry service
		$entry = $this->timeEntryService->getTimeEntry($pcTimeEntryId);
		if ($entry === null) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('not_found', null,
				['entry' => 'Time entry not found']);
		}

		// Check ownership
		if (!$entry->isOwnedBy($billableUid)) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('permission_denied', null,
				['entry' => 'Time entry does not belong to the billable user']);
		}

		// 9. Entries in invoiced or paid state reject content update/delete with billing_locked
		if ($entry->isBillingLocked()) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('billing_locked', null,
				['entry' => 'Time entry is invoiced or paid and cannot be deleted']);
		}

		// Use the TimeEntryService to delete the entry with guarded write
		try {
			$expectedUpdatedAt = $entry->getUpdatedAt() instanceof \DateTimeInterface
				? $entry->getUpdatedAt()->format('Y-m-d H:i:s')
				: '';
			$this->timeEntryService->deleteTimeEntry($pcTimeEntryId, $billableUid);
			return \OCA\ProjectCheck\Public\FacadeResult::success(['deleted_id' => $pcTimeEntryId]);
		} catch (\OCP\Service\Exception $e) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('projectcheck_validation_failed', null,
				['error' => $e->getMessage()]);
		} catch (\Exception $e) {
			return \OCA\ProjectCheck\Public\FacadeResult::failure('projectcheck_validation_failed', null,
				['error' => $e->getMessage()]);
		}
	}

	/**
	 * Find an entry by source app and key using direct DB query.
	 *
	 * @param string $sourceApp
	 * @param string $sourceKey
	 * @return \OCA\ProjectCheck\Db\TimeEntry|null
	 */
	private function findEntryBySourceKeys(string $sourceApp, string $sourceKey): ?\OCA\ProjectCheck\Db\TimeEntry
	{
		$qb = $this->db->getQueryBuilder();
		$select = $qb->select('*')
			->from($qb->getTableNameFor('pc_time_entries'))
			->where($qb->expr()->eq('source_app', $qb->createNamedParameter($sourceApp, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('source_key', $qb->createNamedParameter($sourceKey, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR)))
			->limit(1);

		$result = $this->db->executeQuery($select);
		$row = $result->fetchAssociative();

		if (!$row) {
			return null;
		}

		$entry = new \OCA\ProjectCheck\Db\TimeEntry();
		$entry->setId((int) $row['id']);
		$entry->setProjectId((int) $row['project_id']);
		$entry->setUserId($row['user_id'] !== '' ? $row['user_id'] : '');
		$entry->setSourceApp($row['source_app'] !== '' ? $row['source_app'] : '');
		$entry->setSourceKey($row['source_key'] !== '' ? $row['source_key'] : '');
		$entry->setSourcePayloadHash($row['source_payload_hash'] !== '' ? $row['source_payload_hash'] : '');
		if (isset($row['date']) && $row['date']) {
			$date = \DateTime::createFromFormat('Y-m-d', $row['date']);
			if ($date) {
				$entry->setDate($date);
			}
		}
		$entry->setHours((float) $row['hours']);
		$entry->setDescription($row['description'] !== '' ? $row['description'] : '');
		$entry->setHourlyRate((float) $row['hourly_rate']);
		if (isset($row['created_at']) && $row['created_at']) {
			$created = \DateTime::createFromFormat('Y-m-d H:i:s', $row['created_at']);
			if ($created) {
				$entry->setCreatedAt($created);
			}
		}
		if (isset($row['updated_at']) && $row['updated_at']) {
			$updated = \DateTime::createFromFormat('Y-m-d H:i:s', $row['updated_at']);
			if ($updated) {
				$entry->setUpdatedAt($updated);
			}
		}
		$entry->setBillingStatus($row['billing_status'] !== '' ? $row['billing_status'] : '');

		return $entry;
	}

	/**
	 * Store source metadata payload hash on a time entry via direct DB update.
	 *
	 * @param int $entryId
	 * @param string $sourceApp
	 * @param string $sourceKey
	 * @param array $payloadData
	 * @param string $payloadHash
	 * @return void
	 */
	private function storeSourceMetadata(int $entryId, string $sourceApp, string $sourceKey, array $payloadData, string $payloadHash): void
	{
		$qb = $this->db->getQueryBuilder();
		$normalizedHours = \OCA\ProjectCheck\Util\Money::round($payloadData['hours'], 2);
		$descriptionTrimmed = substr(trim($payloadData['description']), 0, 1000);
		$canonical = json_encode([
			'project_id' => $payloadData['project_id'],
			'work_date' => $payloadData['work_date'],
			'hours' => $normalizedHours,
			'description' => $descriptionTrimmed,
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$computedHash = hash('sha256', $canonical);

		$qb->update('pc_time_entries')
			->set('source_app', $qb->createNamedParameter($sourceApp, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR))
			->set('source_key', $qb->createNamedParameter($sourceKey, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR))
			->set('source_payload_hash', $qb->createNamedParameter($computedHash, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($entryId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}