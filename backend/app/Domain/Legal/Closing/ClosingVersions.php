<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Each time a period was approved, kept as it was.
 *
 * A period that is opened again is approved again as another version, and the earlier one stays: who
 * prepared, reviewed and signed it, the digest of the figures they signed, and how it ended.
 */
final class ClosingVersions
{
    /** How a version ended, in both languages. */
    private const ENDED = [
        ClosingVersion::REOPENED => ['The period was opened again.', 'أُعيد فتح الفترة.'],
        ClosingVersion::APPROVAL_TAKEN_BACK => ['An approval was taken back.', 'سُحب أحد الاعتمادات.'],
        ClosingVersion::EXCEPTION_ENDED => ['Something it was closed without is no longer accepted as missing.', 'أُقفلت مع نقص لم يعد مقبولاً.'],
        ClosingVersion::FIGURES_MOVED => ['The figures of the period changed.', 'تغيّرت أرقام الفترة.'],
        ClosingVersion::NOT_RECORDED => ['It is not on record how it ended.', 'لم يُسجَّل كيف انتهت.'],
    ];

    /** Everybody it takes has signed. The same approval begins one version and never a second. */
    public static function begin(ClosingPeriod $period, Approval $first, ?Approval $second): ClosingVersion
    {
        return ClosingVersion::query()->firstOrCreate(['approval_id' => $first->id], [
            ...$period->book()->columns(),
            'closing_period_id' => $period->id,
            'number' => self::latest($period) + 1,
            'second_approval_id' => $second?->id,
            'source_fingerprint' => (string) $first->subject_version,
            'figures_digest' => $first->payload['figures_digest'] ?? null,
            'prepared_by' => ClosingDuties::whoPrepared($period),
            'reviewed_by' => Approval::query()
                ->forOperation(ClosingApproval::REVIEW)
                ->forSubject($period->approvalSubjectType(), (int) $period->id)
                ->standing()
                ->where('subject_version', '=', $first->subject_version)
                ->orderByDesc('id')
                ->value('decided_by'),
            'approved_at' => $second?->decided_at ?? $first->decided_at ?? now(),
        ]);
    }

    /** The version in force ends, and says how. Null where none was in force. */
    public static function end(ClosingPeriod $period, string $because, ?User $by = null, ?string $note = null): ?ClosingVersion
    {
        $version = self::inForce($period);

        $version?->forceFill([
            'ended_at' => now(), 'ended_because' => $because, 'ended_by' => $by?->id, 'ended_note' => $note,
        ])->save();

        return $version;
    }

    public static function inForce(ClosingPeriod $period): ?ClosingVersion
    {
        return self::of($period)->first(static fn (ClosingVersion $version): bool => $version->isInForce());
    }

    /** Which version of the period this is: the one in force, or the one being worked on. */
    public static function current(ClosingPeriod $period): int
    {
        return self::inForce($period)?->number ?? self::latest($period) + 1;
    }

    /**
     * Every version of a period as its page shows them, the newest first: whose names are on each, and
     * how it ended.
     *
     * @return list<array<string, mixed>>
     */
    public static function described(ClosingPeriod $period): array
    {
        $rows = self::of($period)->load(['approval.decider', 'approval.takenBack.actor', 'secondApproval.decider', 'secondApproval.takenBack.actor', 'reviewer', 'ender']);
        $names = User::query()->withTrashed()->whereKey($rows->flatMap(static fn (ClosingVersion $row): array => $row->prepared_by)->unique()->all())->pluck('name', 'id');

        return $rows->map(static fn (ClosingVersion $row): array => [
            'number' => $row->number,
            'in_force' => $row->isInForce(),
            'approval_id' => (int) $row->approval_id,
            'approved_at' => $row->approved_at->toIso8601String(),
            'prepared_by' => array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $row->prepared_by))),
            'reviewed_by' => $row->reviewer?->name,
            'approved_by' => array_values(array_map(self::signer(...), array_filter([$row->approval, $row->secondApproval]))),
            'figures_digest' => $row->figures_digest,
            'ended' => $row->ended_at === null ? null : [
                'at' => $row->ended_at->toIso8601String(),
                'by' => $row->ender?->name,
                'because' => (string) $row->ended_because,
                'en' => self::ENDED[$row->ended_because][0],
                'ar' => self::ENDED[$row->ended_because][1],
                'note' => $row->ended_note,
            ],
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private static function signer(Approval $given): array
    {
        return [
            'name' => $given->decider?->name,
            'at' => $given->decided_at?->toIso8601String(),
            'qualification' => $given->decider_qualification,
            'taken_back' => $given->takenBack === null ? null : [
                'by' => $given->takenBack->actor?->name,
                'at' => $given->takenBack->occurred_at?->toIso8601String(),
                'why' => $given->takenBack->note,
            ],
        ];
    }

    /** @return Collection<int, ClosingVersion> the newest first */
    public static function of(ClosingPeriod $period): Collection
    {
        return ClosingVersion::query()->where('closing_period_id', '=', $period->id)->orderByDesc('number')->get();
    }

    private static function latest(ClosingPeriod $period): int
    {
        return (int) ClosingVersion::query()->where('closing_period_id', '=', $period->id)->max('number');
    }
}
