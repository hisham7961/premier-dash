<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\Engagement;
use App\Domain\Legal\DataRooms\RoomLinks;
use App\Models\AdviserAssignment;
use App\Models\LegalAdviceReview;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDocument;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Choosing what an adviser sees under an engagement that somebody has already agreed to.
 *
 * Inside its terms one person gives what they may open themselves. The terms are the bound: a kind the
 * engagement does not name, a copy it does not allow or a day after its last takes another engagement,
 * with the decision that one needs.
 */
final readonly class AssignmentDesk
{
    /** How many records are given at once. */
    public const MOST = 50;

    public function __construct(private Assignments $assignments, private Reviews $reviews, private RoomLinks $rooms) {}

    /** The part of the centre an engagement has to name for this to be given under it. */
    public static function areaOf(string $kind, ?string $register): ?string
    {
        return $kind === AdviserAssignment::REGISTER
            ? AdviserAssignments::areaOfRegister((string) $register)
            : (AdviserAssignment::AREA_OF[$kind] ?? null);
    }

    /**
     * Give several of one kind on the same terms, or none of them. That each is there and is one the giver
     * may open has been asked by the caller, which knows how each kind is read.
     *
     * @param  list<int|string>  $subjects
     * @param  array{purpose?: ?string, until?: ?string, copies?: bool}  $given
     * @return array{0: list<AdviserAssignment>, 1: list<string>}
     */
    public function assign(User $by, UserLegalEntityAccess $engagement, string $kind, array $subjects, array $given): array
    {
        // A report is a file and nothing else, so to give one is to give a copy.
        $copies = ($given['copies'] ?? false) || $kind === 'report';
        $until = filled($given['until'] ?? null) ? CarbonImmutable::parse((string) $given['until'], EngagementTerms::zone())->endOfDay()->utc()->startOfSecond() : null;
        $problems = $this->problems($by, $engagement, $kind, $subjects, $copies, $until);

        if ($problems !== []) {
            return [[], $problems];
        }

        return DB::transaction(function () use ($by, $engagement, $kind, $subjects, $given, $copies, $until): array {
            $made = [];

            foreach ($subjects as $subject) {
                $terms = ['origin' => AdviserAssignment::GIVEN, 'copy' => $copies, 'purpose' => $given['purpose'] ?? null, 'until' => $until];

                if ($kind === 'data_room') {
                    [$link, $refused] = $this->linkInto($by, $engagement, (int) $subject, $given['until'] ?? null);

                    if ($link === null) {
                        return [[], $refused];
                    }

                    $terms = ['link' => $link, 'until' => $link->expires_at] + $terms;
                }

                $made[] = $this->assignments->give($by, $engagement, $kind, $subject, $terms);
            }

            return [$made, []];
        });
    }

    /**
     * Take one back now. What the adviser was still asked about it is asked no longer.
     *
     * @return list<string>
     */
    public function end(User $by, AdviserAssignment $assignment, string $reason): array
    {
        return DB::transaction(function () use ($by, $assignment, $reason): array {
            $held = AdviserAssignment::query()->where('legal_entity_id', $assignment->legal_entity_id)->lockForUpdate()->findOrFail($assignment->id);

            if ($held->revoked_at !== null) {
                return ['assignment_already_ended'];
            }

            $this->assignments->end($by, $held, $reason);

            if ($held->subject_id !== null) {
                LegalAdviceReview::query()
                    ->where('legal_entity_id', $held->legal_entity_id)->where('engagement_id', $held->engagement_id)
                    ->where('subject_kind', $held->subject_kind)->where('subject_id', $held->subject_id)
                    ->where('state', LegalAdviceReview::OPEN)->get()
                    ->each(fn (LegalAdviceReview $review) => $this->reviews->withdraw($by, $review, LegalAdviceReview::NOT_OPENED));
            }

            return [];
        });
    }

    /**
     * @param  list<int|string>  $subjects
     * @return list<string>
     */
    private function problems(User $by, UserLegalEntityAccess $engagement, string $kind, array $subjects, bool $copies, ?CarbonImmutable $until): array
    {
        $area = null;

        foreach ($subjects as $subject) {
            $area = self::areaOf($kind, $kind === AdviserAssignment::REGISTER ? (string) $subject : null);

            if ($area === null || ! in_array($area, $engagement->areas ?? [], true)) {
                return $area === null ? ['subject_unknown'] : ['area_not_opened:'.$area];
            }
        }

        $privileged = $kind === 'document' && ! $engagement->opens_privileged
            && LegalDocument::query()->whereKey($subjects)->whereNotNull('privileged_at')->exists();

        return array_keys(array_filter([
            'nothing_chosen' => $subjects === [],
            'engagement_not_standing' => ! in_array(Engagement::stateOf($engagement), [Engagement::STANDING, Engagement::NOT_BEGUN], true) || $engagement->user === null,
            'more_than_you_hold:areas' => $area !== null && in_array($area, EngagementDesk::beyond($by), true),
            'needs_copies' => $copies && ! $engagement->may_take_copies,
            // Each is opened with a link of its own, and a second that is refused would leave the first behind.
            'one_room_at_a_time' => $kind === 'data_room' && count($subjects) > 1,
            'paper_is_privileged' => $privileged,
            'end_has_passed' => $until?->isPast() === true,
            'assigned_after_the_end' => $until !== null && $engagement->expires_at !== null && $until->greaterThan($engagement->expires_at),
        ]));
    }

    /** @return array{0: LegalDataRoomLink|null, 1: list<string>} */
    private function linkInto(User $by, UserLegalEntityAccess $engagement, int $id, ?string $until): array
    {
        $room = LegalDataRoom::query()->where('legal_entity_id', $engagement->legal_entity_id)->with('legalEntity')->findOrFail($id);
        // No later than the engagement, and no later than the room itself.
        $last = $until ?? ($engagement->expires_at !== null && $engagement->expires_at->lessThan($room->closes_at)
            ? $engagement->expires_at->setTimezone(EngagementTerms::zone())->subDay()->toDateString() : null);

        // The word that would open it to a guest is said to nobody: the adviser comes in signed in.
        [$link, , $problems] = $this->rooms->issue($by, $room, (string) $engagement->user?->name, $last);

        return [$link, $problems];
    }
}
