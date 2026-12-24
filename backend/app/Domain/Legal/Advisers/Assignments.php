<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Models\AdviserAssignment;
use App\Models\LegalDataRoomLink;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Writing down what an adviser may see and taking it back, for whoever has already asked whether it may
 * be: {@see AssignmentDesk} for what is chosen by hand, a question put to them, a paper handed over.
 *
 * Every one of these runs inside the transaction of the act it belongs to.
 */
final readonly class Assignments
{
    public const GIVEN = 'advisor.assigned';

    public const ENDED = 'advisor.assignment_ended';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Give one record, room or page. One that is given already is given again on these terms where they
     * were chosen by hand; a question or an answer about it leaves what stands alone, unless it needs a
     * copy that was not allowed.
     *
     * @param  array{origin: string, copy?: bool, purpose?: ?string, until?: ?CarbonInterface, link?: ?LegalDataRoomLink, from?: ?AdviserAssignment}  $terms
     */
    public function give(?User $by, UserLegalEntityAccess $engagement, string $kind, int|string $subject, array $terms): AdviserAssignment
    {
        $copy = $terms['copy'] ?? false;
        $before = self::of($engagement, $kind, $subject)->whereNull('revoked_at')->lockForUpdate()->first();

        if ($before !== null && $terms['origin'] !== AdviserAssignment::GIVEN && $before->state() === AdviserAssignment::STANDING && ($before->may_take_copy || ! $copy)) {
            return $before;
        }

        // The one before keeps its days and says that it was replaced.
        $before?->update(['revoked_at' => now(), 'revoked_by' => $by?->id]);

        $begins = $engagement->starts_at?->isFuture() === true ? $engagement->starts_at : now();

        $given = AdviserAssignment::query()->create([
            'legal_entity_id' => $engagement->legal_entity_id,
            'engagement_id' => $engagement->id,
            'subject_kind' => $kind,
            'subject_id' => $kind === AdviserAssignment::REGISTER ? null : (int) $subject,
            'register_key' => $kind === AdviserAssignment::REGISTER ? (string) $subject : null,
            'origin' => $terms['origin'],
            'purpose' => mb_substr(filled($terms['purpose'] ?? null) ? trim((string) $terms['purpose']) : (string) $engagement->purpose, 0, 500),
            'may_take_copy' => $copy,
            'starts_at' => $begins,
            'expires_at' => $terms['until'] ?? $engagement->expires_at ?? now()->addYear(),
            'given_by' => $by?->id,
            'carried_from_id' => ($terms['from'] ?? null)?->id,
            'data_room_link_id' => ($terms['link'] ?? null)?->id,
        ]);

        $this->audit->log(self::GIVEN, $engagement->user, [], self::said($given), $by);

        return $given;
    }

    /** End one now. The link a room was opened with goes with it. */
    public function end(?User $by, AdviserAssignment $assignment, ?string $reason = null): void
    {
        $assignment->loadMissing('engagement.user')->update(['revoked_at' => now(), 'revoked_by' => $by?->id, 'revoked_reason' => filled($reason) ? mb_substr(trim((string) $reason), 0, 500) : null]);
        $assignment->roomLink()->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $by?->id]);
        $this->audit->log(self::ENDED, $assignment->engagement?->user, [], self::said($assignment), $by);
    }

    /** Take back the links rooms were opened with under an engagement that ended. The lines end with it by themselves. */
    public function closeRooms(?User $by, UserLegalEntityAccess $engagement): void
    {
        LegalDataRoomLink::query()->where('legal_entity_id', $engagement->legal_entity_id)->whereNull('revoked_at')
            ->whereIn('id', AdviserAssignment::query()->where('engagement_id', $engagement->id)->whereNotNull('data_room_link_id')->select('data_room_link_id'))
            ->update(['revoked_at' => now(), 'revoked_by' => $by?->id]);
    }

    /** End what a question had opened, where the question is taken back and nothing else gave it. */
    public function endWithTheQuestion(?User $by, UserLegalEntityAccess $engagement, string $kind, int $subject): void
    {
        self::of($engagement, $kind, $subject)->where('origin', AdviserAssignment::ASKED_ABOUT)->whereNull('revoked_at')->get()
            ->each(fn (AdviserAssignment $one) => $this->end($by, $one));
    }

    /**
     * Take what stood under one engagement over to the one that takes its place, as far as that one names
     * the part it is in, and no longer than it stood or than the new one lasts.
     */
    public function carryOver(?User $by, UserLegalEntityAccess $from, UserLegalEntityAccess $to): void
    {
        AdviserAssignment::query()
            ->where('legal_entity_id', $from->legal_entity_id)->where('engagement_id', $from->id)
            ->whereNull('revoked_at')->where('expires_at', '>', now())
            ->with('roomLink')->orderBy('id')->get()
            ->each(function (AdviserAssignment $one) use ($by, $from, $to): void {
                if (! in_array(AssignmentDesk::areaOf($one->subject_kind, $one->register_key), $to->areas ?? [], true)) {
                    return;
                }

                // To the last day of the engagement it was under is to the last day of this one.
                $toTheEnd = $from->expires_at !== null && $one->expires_at->greaterThanOrEqualTo($from->expires_at);
                $ends = $toTheEnd || ($to->expires_at !== null && $one->expires_at->greaterThan($to->expires_at)) ? $to->expires_at : $one->expires_at;

                // A room does not stay open longer than its link was made for.
                if ($one->roomLink !== null && $ends?->greaterThan($one->roomLink->expires_at) !== false) {
                    $ends = $one->roomLink->expires_at;
                }

                $this->give($by, $to, $one->subject_kind, $one->register_key ?? (int) $one->subject_id, [
                    'origin' => $one->origin,
                    'copy' => $one->may_take_copy && $to->may_take_copies,
                    'purpose' => $one->purpose,
                    'until' => $ends,
                    'link' => $one->roomLink,
                    'from' => $one,
                ]);
            });
    }

    /** Whether one record was given under one engagement and still is. */
    public function stands(UserLegalEntityAccess $engagement, string $kind, int|string $subject): bool
    {
        return self::of($engagement, $kind, $subject)->standing()->exists();
    }

    /** @return Builder<AdviserAssignment> */
    private static function of(UserLegalEntityAccess $engagement, string $kind, int|string $subject): Builder
    {
        return AdviserAssignment::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->where('engagement_id', $engagement->id)
            ->where('subject_kind', $kind)
            ->where($kind === AdviserAssignment::REGISTER ? 'register_key' : 'subject_id', $subject);
    }

    /** @return array<string, mixed> what the trail keeps: which record and on what terms, and never its title or the words */
    private static function said(AdviserAssignment $one): array
    {
        return [
            'legal_entity_id' => (int) $one->legal_entity_id,
            'engagement_id' => (int) $one->engagement_id,
            'assignment_id' => (int) $one->id,
        ] + array_filter([
            'subject_kind' => $one->subject_kind,
            'subject_id' => $one->subject_id === null ? null : (int) $one->subject_id,
            'page' => $one->register_key,
            'until' => $one->expires_at->toIso8601String(),
            'copy' => (bool) $one->may_take_copy,
            'because' => $one->origin,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
