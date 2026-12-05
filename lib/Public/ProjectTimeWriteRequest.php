<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Public;

/** Immutable input DTO for the server-only ProjectCheck time write facade. */
final class ProjectTimeWriteRequest
{
    /**
     * @return array{request:?self,error:?FacadeResult}
     */
    public static function tryFromArray(array $data): array
    {
        $errors = [];
        $string = static function (string $field) use ($data, &$errors): string {
            $value = $data[$field] ?? null;
            if (!is_string($value) || trim($value) === '') {
                $errors[$field] = 'required';
                return '';
            }
            return trim($value);
        };

        $actorUid = $string('actorUid');
        $billableUid = $string('billableUid');
        $sourceApp = $string('sourceApp');
        $sourceKey = $string('sourceKey');
        $workDate = $string('workDate');
        $description = trim((string)($data['description'] ?? ''));
        if (mb_strlen($description) > 1000) {
            $errors['description'] = 'too_long';
        }

        $projectId = $data['projectId'] ?? null;
        if (!is_int($projectId) || $projectId <= 0) {
            $errors['projectId'] = 'invalid';
            $projectId = 0;
        }
        $durationMinutes = $data['durationMinutes'] ?? null;
        if (!is_int($durationMinutes) || $durationMinutes < 1 || $durationMinutes > 1440) {
            $errors['durationMinutes'] = 'invalid';
            $durationMinutes = 0;
        }
        $existingPcEntryId = $data['existingPcEntryId'] ?? null;
        if ($existingPcEntryId !== null && (!is_int($existingPcEntryId) || $existingPcEntryId <= 0)) {
            $errors['existingPcEntryId'] = 'invalid';
            $existingPcEntryId = null;
        }
        if ($sourceApp !== '' && !preg_match('/^[a-z0-9-]{3,32}$/', $sourceApp)) {
            $errors['sourceApp'] = 'invalid';
        }
        if ($sourceKey !== '' && !preg_match('/^[a-z0-9-]{8,64}$/', $sourceKey)) {
            $errors['sourceKey'] = 'invalid';
        }
        if ($workDate !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $workDate);
            $today = new \DateTimeImmutable('today');
            if (!$date || $date->format('Y-m-d') !== $workDate) {
                $errors['workDate'] = 'invalid';
            } elseif ($date > $today) {
                $errors['workDate'] = 'future';
            }
        }

        if ($errors !== []) {
            return [null, FacadeResult::failure('validation_failed', 'Invalid time write request.', ['fields' => $errors])];
        }

        return [new self(
            $actorUid,
            $billableUid,
            $existingPcEntryId,
            $projectId,
            $workDate,
            $durationMinutes,
            $description,
            $sourceApp,
            $sourceKey,
        ), null];
    }

    private function __construct(
        public readonly string $actorUid,
        public readonly string $billableUid,
        public readonly ?int $existingPcEntryId,
        public readonly int $projectId,
        public readonly string $workDate,
        public readonly int $durationMinutes,
        public readonly string $description,
        public readonly string $sourceApp,
        public readonly string $sourceKey,
    ) {
    }
}
