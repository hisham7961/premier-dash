<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Access\EntityClock;
use App\Models\ComplianceRecord;
use Carbon\CarbonImmutable;

/**
 * Where a record stands today, worked out from its dates and never stored.
 *
 * Storing "expired" would make a certificate current until something remembered to run. An entry
 * that is missing a part it needs says so before anything else is said about it, one that runs
 * out with no date recorded is "no end date", and one nobody has approved is not called current.
 */
final readonly class RecordPosition
{
    /** @param  list<string>  $missing  Field keys. */
    private function __construct(
        public string $standing,
        public array $missing,
        public ?int $daysLeft,
    ) {}

    public static function of(ComplianceRecord $record, ?CarbonImmutable $today = null): self
    {
        $today = ($today ?? self::dayOf($record))->startOfDay();
        $kind = $record->definition();
        $missing = $kind === null ? [] : self::missingFrom($record, $kind);
        $ends = $record->ends_on?->toDateString();
        $daysLeft = $ends === null ? null : self::daysUntil($ends, $today);

        if (! $record->isLive()) {
            return new self(RecordVocabulary::STANDING_ENDED, [], null);
        }

        if ($daysLeft !== null && $daysLeft < 0) {
            return new self(RecordVocabulary::STANDING_EXPIRED, $missing, $daysLeft);
        }

        if (self::lacksItsLastDay($record)) {
            return new self(RecordVocabulary::STANDING_UNDATED, $missing, null);
        }

        if ($missing !== []) {
            return new self(RecordVocabulary::STANDING_INCOMPLETE, $missing, $daysLeft);
        }

        if (! self::isSettled($record, $kind)) {
            return new self(RecordVocabulary::STANDING_NOT_COUNTED, [], $daysLeft);
        }

        $starts = $record->starts_on;

        return new self(match (true) {
            $starts !== null && $starts->toDateString() > $today->toDateString() => RecordVocabulary::STANDING_NOT_STARTED,
            $daysLeft !== null && $daysLeft <= RecordVocabulary::WARNING_DAYS => RecordVocabulary::STANDING_EXPIRING,
            default => RecordVocabulary::STANDING_CURRENT,
        }, [], $daysLeft);
    }

    /** Of one day at a time each is counted once: thousands of entries end on a few hundred dates. */
    private static function daysUntil(string $ends, CarbonImmutable $today): int
    {
        static $days = [];
        $counted = $today->toIso8601String().' '.$today->getTimezone()->getName();
        $days = isset($days[$counted]) ? $days : [$counted => []];

        return $days[$counted][$ends] ??= (int) $today->diffInDays(CarbonImmutable::parse($ends, $today->getTimezone()), false);
    }

    /** The day it is for whoever keeps the entry. */
    public static function dayOf(ComplianceRecord $record): CarbonImmutable
    {
        return (new EntityClock)->today($record->loadMissing('legalEntity')->legalEntity);
    }

    /** It is a kind that runs out, and nobody said when. */
    public static function lacksItsLastDay(ComplianceRecord $record): bool
    {
        return $record->definition()?->expires === true
            && $record->ends_on === null
            && ($record->data['open_ended'] ?? null) !== true;
    }

    /** Whether the record can be relied on today: nothing missing, settled, begun, and not run out. */
    public static function counts(ComplianceRecord $record, ?CarbonImmutable $today = null): bool
    {
        return in_array(self::of($record, $today)->standing, [RecordVocabulary::STANDING_CURRENT, RecordVocabulary::STANDING_EXPIRING], true);
    }

    /** What somebody has to approve is not relied on until they have, nor what a machine read until a person confirms it. */
    private static function isSettled(ComplianceRecord $record, ?RecordKind $kind): bool
    {
        return ! $record->awaitsConfirmation()
            && ($kind?->decided !== true || RecordDecision::of($record)->isApproved());
    }

    /** @return list<string> */
    private static function missingFrom(ComplianceRecord $record, RecordKind $kind): array
    {
        $openEnded = ($record->data['open_ended'] ?? null) === true;
        $missing = [];

        foreach ($kind->fields as $field) {
            if (! $field->completes || ($openEnded && in_array($field->column, ['ends_on', 'due_on'], true))) {
                continue;
            }

            if ($field->personal && $record->personal_data_erased_at !== null) {
                continue;
            }

            // The end date has a word of its own, so it is not also listed as a missing part.
            if ($field->column === 'ends_on' && $kind->expires) {
                continue;
            }

            $held = match ($field->type) {
                RecordField::AMOUNT => $record->amounts->contains('field_key', $field->key),
                RecordField::RECORDS => $record->links->contains('relation', $field->key),
                default => $record->fieldValue($field->key) !== null,
            };

            if (! $held) {
                $missing[] = $field->key;
            }
        }

        return $missing;
    }
}
