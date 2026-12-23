<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Engagement;
use App\Models\AdvisorStanding;
use App\Models\Jurisdiction;
use App\Models\User;

/**
 * The record of what an adviser is licensed or admitted to do, and which of it holds on a day.
 *
 * Somebody here says what they were shown. No professional register is connected, so this proves
 * that a person looked at something and not that the body named would say the same.
 */
final class Standings
{
    public const RECORDED = 'advisor.standing_recorded';

    public const WITHDRAWN = 'advisor.standing_withdrawn';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: AdvisorStanding|null, 1: list<string>}
     */
    public function record(User $by, User $adviser, array $given): array
    {
        $until = $given['valid_until'] ?? null;

        $problems = array_keys(array_filter([
            'not_your_own' => $by->is($adviser),
            'not_an_adviser' => ! $adviser->isFromOutside(),
            'discipline_unknown' => ! in_array($given['discipline'] ?? '', Engagement::DISCIPLINES, true),
            'place_unknown' => ! Jurisdiction::query()->whereKey((int) ($given['jurisdiction_id'] ?? 0))->exists(),
            'ends_before_it_begins' => $until !== null && $until < $given['valid_from'],
            'standing_has_ended' => $until !== null && $until < EngagementTerms::today(),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $standing = AdvisorStanding::query()->create([
            'user_id' => $adviser->id,
            'discipline' => $given['discipline'],
            'body' => trim((string) $given['body']),
            'body_ar' => filled($given['body_ar'] ?? null) ? trim((string) $given['body_ar']) : null,
            'number' => trim((string) $given['number']),
            'jurisdiction_id' => (int) $given['jurisdiction_id'],
            'valid_from' => $given['valid_from'],
            'valid_until' => $until,
            'attested_by' => $by->id,
            'attested_at' => now(),
            'attested_on' => trim((string) $given['attested_on']),
        ]);

        // The number is on the record and stays off the trail, whose readers are other people.
        $this->audit->log(self::RECORDED, $adviser, [], [
            'standing_id' => (int) $standing->id,
            'discipline' => $standing->discipline,
            'jurisdiction_id' => (int) $standing->jurisdiction_id,
            'valid_until' => $standing->valid_until?->toDateString(),
        ], $by);

        return [$standing, []];
    }

    /** @return list<string> */
    public function withdraw(User $by, AdvisorStanding $standing, string $reason): array
    {
        if ($standing->withdrawn_at !== null) {
            return ['standing_already_withdrawn'];
        }

        $standing->update(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawn_reason' => trim($reason)]);
        $this->audit->log(self::WITHDRAWN, $standing->user, [], ['standing_id' => (int) $standing->id], $by);

        return [];
    }

    /**
     * The one a signature given today would rest on: of this discipline, and the last to end. Under
     * something named, one from the country that thing is about.
     */
    public function reliedOn(User $adviser, string $discipline, ?AdviceSubject $signed = null): ?AdvisorStanding
    {
        return AdvisorStanding::query()
            ->with('jurisdiction')
            ->where('user_id', $adviser->id)
            ->where('discipline', $discipline)
            ->when($signed !== null, static fn ($rows) => $rows->whereIn('jurisdiction_id', (array) $signed?->licensedFrom()))
            ->currentOn(EngagementTerms::today())
            ->orderByRaw('valid_until is not null, valid_until desc')
            ->orderByDesc('id')
            ->first();
    }

    /** How it reads beside a signature, whatever becomes of the record afterwards. */
    public static function inWords(AdvisorStanding $standing): string
    {
        return mb_substr(implode(', ', array_filter([
            $standing->body,
            $standing->number,
            $standing->jurisdiction?->name,
        ])), 0, 200);
    }
}
