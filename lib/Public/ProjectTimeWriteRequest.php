<?php

declare(strict_types=1);

/**
 * ProjectTimeWriteRequest value object for FM-03 write facade.
 *
 * All fields are validated for scalar shape before typed calls.
 * Invalid input returns validation_failed with field errors.
 *
 * @copyright Copyright (c) 2026, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Public;

/**
 * @psalm-immutable
 */
final class ProjectTimeWriteRequest
{
	/** @var string */
	public $actorUid;

	/** @var string */
	public $billableUid;

	/** @var int|null */
	public $existingPcEntryId;

	/** @var int */
	public $projectId;

	/** @var string */
	public $workDate;

	/** @var int */
	public $durationMinutes;

	/** @var string */
	public $description;

	/** @var string */
	public $sourceApp;

	/** @var string */
	public $sourceKey;

	/**
	 * ProjectTimeWriteRequest constructor.
	 *
	 * @param array{actorUid:string, billableUid:string, existingPcEntryId?:int, projectId:int,
	 *   workDate:string, durationMinutes:int, description:string, sourceApp:string, sourceKey:string} $data
	 * @throws \OCP\ValidationException If any field fails validation
	 */
	public static function fromArray(array $data): self
	{
		$request = new self();

		// actorUid - must be scalar string
		if (!isset($data['actorUid']) || !is_string($data['actorUid'])) {
			throw new \OCP\ValidationException(['actorUid' => 'actorUid is required and must be a string']);
		}
		$request->actorUid = $data['actorUid'];

		// billableUid - must be scalar string
		if (!isset($data['billableUid']) || !is_string($data['billableUid'])) {
			throw new \OCP\ValidationException(['billableUid' => 'billableUid is required and must be a string']);
		}
		$request->billableUid = $data['billableUid'];

		// existingPcEntryId - optional int
		if (isset($data['existingPcEntryId']) && $data['existingPcEntryId'] !== null) {
			if (!is_int($data['existingPcEntryId']) && !is_numeric($data['existingPcEntryId'])) {
				throw new \OCP\ValidationException(['existingPcEntryId' => 'existingPcEntryId must be an integer or null']);
			}
			$request->existingPcEntryId = (int) $data['existingPcEntryId'];
		} else {
			$request->existingPcEntryId = null;
		}

		// projectId - must be positive int
		if (!isset($data['projectId']) || !is_numeric($data['projectId']) || (int) $data['projectId'] <= 0) {
			throw new \OCP\ValidationException(['projectId' => 'projectId is required and must be a positive integer']);
		}
		$request->projectId = (int) $data['projectId'];

		// workDate - must be valid YYYY-MM-DD and not future
		if (!isset($data['workDate']) || !is_string($data['workDate'])) {
			throw new \OCP\ValidationException(['workDate' => 'workDate is required and must be a string']);
		}
		$workDate = \DateTime::createFromFormat('Y-m-d', $data['workDate']);
		if (!$workDate) {
			throw new \OCP\ValidationException(['workDate' => 'workDate must be a valid YYYY-MM-DD date']);
		}
		$today = new \DateTime();
		$today->setTime(0, 0, 0);
		if ($workDate > $today) {
			throw new \OCP\ValidationException(['workDate' => 'workDate must not be a future date']);
		}
		$request->workDate = $data['workDate'];

		// durationMinutes - int 1-1440
		if (!isset($data['durationMinutes']) || !is_numeric($data['durationMinutes'])
			|| (int) $data['durationMinutes'] < 1 || (int) $data['durationMinutes'] > 1440) {
			throw new \OCP\ValidationException(['durationMinutes' => 'durationMinutes must be an integer between 1 and 1440']);
		}
		$request->durationMinutes = (int) $data['durationMinutes'];

		// description - trimmed byte length 0-1000
		if (isset($data['description']) && is_string($data['description'])) {
			$request->description = substr(trim($data['description']), 0, 1000);
		} else {
			$request->description = '';
		}

		// sourceApp - lowercase [a-z0-9-]{3,32}
		if (!isset($data['sourceApp']) || !is_string($data['sourceApp'])) {
			throw new \OCP\ValidationException(['sourceApp' => 'sourceApp is required and must be a string']);
		}
		$sourceApp = $data['sourceApp'];
		if (!preg_match('/^[a-z0-9-]{3,32}$/', $sourceApp)) {
			throw new \OCP\ValidationException(['sourceApp' => 'sourceApp must be lowercase [a-z0-9-]{3,32}']);
		}
		$request->sourceApp = $sourceApp;

		// sourceKey - string 8-64 chars lowercase [a-z0-9-]; uppercase rejected (not normalized)
		if (!isset($data['sourceKey']) || !is_string($data['sourceKey'])) {
			throw new \OCP\ValidationException(['sourceKey' => 'sourceKey is required and must be a string']);
		}
		$sourceKey = $data['sourceKey'];
		if (!preg_match('/^[a-z0-9-]{8,64}$/', $sourceKey)) {
			throw new \OCP\ValidationException(['sourceKey' => 'sourceKey must be lowercase [a-z0-9-]{8,64}']);;
		}
		$request->sourceKey = $sourceKey;

		return $request;
	}
}