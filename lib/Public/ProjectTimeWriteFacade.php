<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Public;

use OCA\ProjectCheck\Db\TimeEntry;
use OCA\ProjectCheck\Db\TimeEntryMapper;
use OCA\ProjectCheck\Exception\BillingLockedException;
use OCA\ProjectCheck\Exception\PermissionDeniedException;
use OCA\ProjectCheck\Exception\SettlementConflictException;
use OCA\ProjectCheck\Exception\TimeEntryNotFoundException;
use OCA\ProjectCheck\Exception\ValidationException;
use OCA\ProjectCheck\Service\TimeEntryService;
use OCP\DB\Exception as DbException;

/**
 * Server-only write facade for sibling capture apps.
 * ProjectCheck remains the sole writer to pc_time_entries; this facade delegates
 * content writes to TimeEntryService so entry rows and settlement counters stay
 * in the service's transaction.
 */
class ProjectTimeWriteFacade
{
    public const FACADE_VERSION = 1;

    public function __construct(
        private readonly TimeEntryMapper $timeEntryMapper,
        private readonly TimeEntryService $timeEntryService,
    ) {
    }

    /** Canonical persisted-accounting payload hash; any normal ProjectCheck edit invalidates it. */
    public static function payloadHash(int $projectId, string $workDate, float $hours, string $description): string
    {
        return hash('sha256', implode("\n", [
            'v1',
            (string)$projectId,
            $workDate,
            number_format($hours, 2, '.', ''),
            trim($description),
        ]));
    }

    /**
     * Convert integer capture minutes to the currently accepted centi-hour
     * accounting granularity. The exact capture evidence remains in TicketCheck;
     * the returned delta makes rounding explicit instead of pretending equality.
     *
     * @return array{hours:float,accountedMinutes:float,deltaSeconds:int}
     */
    public static function centiHoursForMinutes(int $minutes): array
    {
        // round-half-up(5m/3) in centi-hour units, computed without float division.
        $centi = intdiv(10 * $minutes + 3, 6);
        $hours = $centi / 100;
        $accountedSeconds = $centi * 36;
        return [
            'hours' => $hours,
            'accountedMinutes' => $accountedSeconds / 60,
            'deltaSeconds' => $accountedSeconds - ($minutes * 60),
        ];
    }

    public function upsertCapture(ProjectTimeWriteRequest $request): FacadeResult
    {
        if (!hash_equals($request->billableUid, $request->actorUid)) {
            return FacadeResult::failure('permission_denied', 'Only the time owner may write this capture.');
        }

        $precision = self::centiHoursForMinutes($request->durationMinutes);
        $payloadHash = self::payloadHash($request->projectId, $request->workDate, $precision['hours'], $request->description);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $existing = $this->timeEntryMapper->findBySource($request->sourceApp, $request->sourceKey);
            if ($existing !== null) {
                if ($request->existingPcEntryId !== null && (int)$existing->getId() !== $request->existingPcEntryId) {
                    return FacadeResult::failure('conflict', 'The capture is already linked to a different ProjectCheck entry.', [
                        'pcTimeEntryId' => (int)$existing->getId(),
                    ]);
                }
                return $this->updateExistingCapture($existing, $request, $precision['hours'], $payloadHash);
            }

            if ($request->existingPcEntryId !== null) {
                $linked = $this->timeEntryMapper->find($request->existingPcEntryId);
                if ($linked === null || !$linked->isOwnedBy($request->billableUid)) {
                    return FacadeResult::failure('missing', 'The ProjectCheck entry no longer exists.');
                }
                if ((string)$linked->getSourceApp() !== $request->sourceApp || (string)$linked->getSourceKey() !== $request->sourceKey) {
                    return FacadeResult::failure('permission_denied', 'The linked entry does not belong to this capture source.');
                }
                return $this->updateExistingCapture($linked, $request, $precision['hours'], $payloadHash);
            }

            try {
                $created = $this->timeEntryService->createTimeEntry([
                    'project_id' => $request->projectId,
                    'date' => $request->workDate,
                    'hours' => $precision['hours'],
                    'description' => $request->description,
                    'source_app' => $request->sourceApp,
                    'source_key' => $request->sourceKey,
                    'source_payload_hash' => $payloadHash,
                ], $request->billableUid);

                return FacadeResult::success($this->writeData($created, $request->durationMinutes, $precision, 'created'));
            } catch (DbException $e) {
                if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                    // Lost the first-insert race: the winner committed the same natural key.
                    // Re-read it on the next pass rather than minting a duplicate or failing retry.
                    continue;
                }
                return FacadeResult::failure('unavailable', 'ProjectCheck could not write the time entry.');
            } catch (PermissionDeniedException) {
                return FacadeResult::failure('permission_denied', 'ProjectCheck does not allow time on this project.');
            } catch (ValidationException $e) {
                return FacadeResult::failure('validation_failed', $e->getMessage(), ['fields' => $e->getErrors()]);
            } catch (\Throwable) {
                return FacadeResult::failure('unavailable', 'ProjectCheck could not write the time entry.');
            }
        }

        return FacadeResult::failure('conflict', 'A concurrent write is still settling; retry the operation.');
    }

    /** @param array{hours:float,accountedMinutes:float,deltaSeconds:int} $precision */
    private function updateExistingCapture(TimeEntry $entry, ProjectTimeWriteRequest $request, float $hours, string $payloadHash, array $precision = []): FacadeResult
    {
        if (!$entry->isOwnedBy($request->billableUid)) {
            return FacadeResult::failure('permission_denied', 'Only the time owner may write this capture.');
        }
        if ($entry->isBillingLocked()) {
            return FacadeResult::failure('billing_locked', 'The ProjectCheck entry is invoiced or paid.');
        }

        $currentHash = self::payloadHash(
            (int)$entry->getProjectId(),
            $entry->getDate()->format('Y-m-d'),
            (float)$entry->getHours(),
            (string)$entry->getDescription()
        );
        $storedHash = (string)$entry->getSourcePayloadHash();
        if ($storedHash !== '' && !hash_equals($storedHash, $currentHash)) {
            return FacadeResult::failure('modified_externally', 'The ProjectCheck entry was changed outside TicketCheck.', [
                'pcTimeEntryId' => (int)$entry->getId(),
            ]);
        }

        if ($precision === []) {
            $precision = self::centiHoursForMinutes($request->durationMinutes);
        }
        $unchanged = (int)$entry->getProjectId() === $request->projectId
            && $entry->getDate()->format('Y-m-d') === $request->workDate
            && abs((float)$entry->getHours() - $hours) < 0.000001
            && trim((string)$entry->getDescription()) === $request->description;
        if ($unchanged) {
            return FacadeResult::success($this->writeData($entry, $request->durationMinutes, $precision, 'unchanged'));
        }

        try {
            $updated = $this->timeEntryService->updateTimeEntry((int)$entry->getId(), [
                'project_id' => $request->projectId,
                'date' => $request->workDate,
                'hours' => $hours,
                'description' => $request->description,
                'source_payload_hash' => $payloadHash,
            ], $request->billableUid);
            return FacadeResult::success($this->writeData($updated, $request->durationMinutes, $precision, 'updated'));
        } catch (BillingLockedException) {
            return FacadeResult::failure('billing_locked', 'The ProjectCheck entry is invoiced or paid.');
        } catch (TimeEntryNotFoundException) {
            return FacadeResult::failure('missing', 'The ProjectCheck entry no longer exists.');
        } catch (PermissionDeniedException) {
            return FacadeResult::failure('permission_denied', 'ProjectCheck does not allow time on this project.');
        } catch (SettlementConflictException) {
            return FacadeResult::failure('conflict', 'The ProjectCheck entry changed concurrently; retry the operation.');
        } catch (ValidationException $e) {
            return FacadeResult::failure('validation_failed', $e->getMessage(), ['fields' => $e->getErrors()]);
        } catch (\Throwable) {
            return FacadeResult::failure('unavailable', 'ProjectCheck could not write the time entry.');
        }
    }

    public function deleteCapture(string $actorUid, string $billableUid, int $pcTimeEntryId): FacadeResult
    {
        if (!hash_equals($billableUid, $actorUid)) {
            return FacadeResult::failure('permission_denied', 'Only the time owner may delete this capture.');
        }
        $entry = $this->timeEntryMapper->find($pcTimeEntryId);
        if ($entry === null || !$entry->isOwnedBy($billableUid)) {
            return FacadeResult::failure('missing', 'The ProjectCheck entry no longer exists.');
        }
        if ($entry->isBillingLocked()) {
            return FacadeResult::failure('billing_locked', 'The ProjectCheck entry is invoiced or paid.');
        }
        $currentHash = self::payloadHash(
            (int)$entry->getProjectId(),
            $entry->getDate()->format('Y-m-d'),
            (float)$entry->getHours(),
            (string)$entry->getDescription()
        );
        $storedHash = (string)$entry->getSourcePayloadHash();
        if ($storedHash !== '' && !hash_equals($storedHash, $currentHash)) {
            return FacadeResult::failure('modified_externally', 'The ProjectCheck entry was changed outside TicketCheck.');
        }

        try {
            $this->timeEntryService->deleteTimeEntry($pcTimeEntryId, $billableUid);
            return FacadeResult::success(['deleted' => true, 'pcTimeEntryId' => $pcTimeEntryId]);
        } catch (BillingLockedException) {
            return FacadeResult::failure('billing_locked', 'The ProjectCheck entry is invoiced or paid.');
        } catch (TimeEntryNotFoundException) {
            return FacadeResult::failure('missing', 'The ProjectCheck entry no longer exists.');
        } catch (SettlementConflictException) {
            return FacadeResult::failure('conflict', 'The ProjectCheck entry changed concurrently; retry the operation.');
        } catch (\Throwable) {
            return FacadeResult::failure('unavailable', 'ProjectCheck could not delete the time entry.');
        }
    }

    /** @param array{hours:float,accountedMinutes:float,deltaSeconds:int} $precision */
    private function writeData(TimeEntry $entry, int $inputMinutes, array $precision, string $operation): array
    {
        return [
            'operation' => $operation,
            'pcTimeEntryId' => (int)$entry->getId(),
            'projectId' => (int)$entry->getProjectId(),
            'workDate' => $entry->getDate()->format('Y-m-d'),
            'inputMinutes' => $inputMinutes,
            'storedHours' => (float)$entry->getHours(),
            'accountedMinutes' => $precision['accountedMinutes'],
            'roundingDeltaSeconds' => $precision['deltaSeconds'],
            'billingStatus' => $entry->getBillingStatus(),
        ];
    }
}
