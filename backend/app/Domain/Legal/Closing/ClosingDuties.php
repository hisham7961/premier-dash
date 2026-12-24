<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\LegalEntityContext;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\LegalAccountingImport;
use App\Models\Scopes\LegalEntityScope;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose part of a close is whose, and why somebody may not take another.
 *
 * Preparing a period, reviewing it and approving it are three people's work. That is asked of the
 * person and of the one period, for as long as the period exists: whoever reviewed its first version
 * does not approve its second. What somebody may do at all is a permission, and none of them lifts
 * this, the owner's neither.
 *
 * Answers are the keys of the sentences that say it, so the page can tell somebody beforehand and the
 * act can refuse them in the same words.
 */
final class ClosingDuties
{
    public const PREPARE = 'prepare';

    public const REVIEW = 'review';

    public const APPROVE = 'approve';

    /** @var list<string> */
    public const ALL = [self::PREPARE, self::REVIEW, self::APPROVE];

    public static function whyNot(string $part, ClosingPeriod $period, User $person): ?string
    {
        return match ($part) {
            self::PREPARE => self::whyNotPrepare($period, $person),
            self::REVIEW => self::whyNotReview($period, $person),
            default => self::whyNotApprove($period, $person),
        };
    }

    /**
     * Whoever prepares it already goes on doing it. Anybody else may begin, unless the review or the
     * approval of this period is theirs: the reviewer named on it is waited for and has not yet
     * reviewed, and is kept from the work all the same.
     */
    public static function whyNotPrepare(ClosingPeriod $period, User $person): ?string
    {
        return match (true) {
            in_array((int) $person->id, $period->preparers(), true) => null,
            (int) $period->reviewer_id === (int) $person->id => 'you_are_to_review_it',
            default => self::reviewed($period, $person) ? 'you_reviewed_it' : (self::approved($period, $person) ? 'you_approved_it' : null),
        };
    }

    /**
     * The same of a colleague somebody is about to ask for something: whoever answers has worked on the
     * period. Said of them and not to them.
     */
    public static function whyNotAsk(ClosingPeriod $period, User $person): ?string
    {
        return match (self::whyNotPrepare($period, $person)) {
            null => null,
            'you_are_to_review_it' => 'they_are_to_review_it',
            'you_reviewed_it' => 'they_reviewed_it',
            default => 'they_approved_it',
        };
    }

    public static function whyNotReview(ClosingPeriod $period, User $person): ?string
    {
        return self::whyNotDecide($period, $person) ?? (self::approved($period, $person) ? 'you_approved_it' : null);
    }

    public static function whyNotApprove(ClosingPeriod $period, User $person): ?string
    {
        return self::whyNotDecide($period, $person) ?? (self::reviewed($period, $person) ? 'you_reviewed_it' : null);
    }

    /** What keeps somebody from saying yes to anything about the period: a part in the work or in the figures. */
    public static function whyNotDecide(ClosingPeriod $period, User $person): ?string
    {
        return match (true) {
            in_array((int) $person->id, $period->preparers(), true) => 'you_prepared_it',
            in_array((int) $person->id, self::whoEnteredFigures($period), true) => 'you_entered_its_figures',
            default => null,
        };
    }

    public static function prepared(ClosingPeriod $period, User $person): bool
    {
        return self::whyNotDecide($period, $person) !== null;
    }

    /**
     * Everybody whose work the close is: who prepared the period, and who made the figures in it.
     *
     * @return list<int>
     */
    public static function whoPrepared(ClosingPeriod $period): array
    {
        return array_values(array_unique([...$period->preparers(), ...self::whoEnteredFigures($period)]));
    }

    /**
     * Who entered what the books say for days of the period: wrote or undid an entry, brought in a file, or
     * said that nothing was booked. Whoever approved that judged the work of others, so it keeps them from
     * nothing here, except where one person still did both. Only books that are kept here have anybody; the figures of a
     * company come from Odoo.
     *
     * @return list<int>
     */
    public static function whoEnteredFigures(ClosingPeriod $period): array
    {
        $book = $period->book();

        if (! $book->isOwn() || $period->period_start === null || $period->period_end === null) {
            return [];
        }

        // Without the scope and by the entity's own number: a row that is out of sight must not free anybody.
        return LegalAccountingImport::query()
            ->withoutGlobalScope(LegalEntityScope::class)
            ->where('legal_entity_id', '=', $book->entityId)
            ->counts()
            ->whereDate('covers_from', '<=', $period->period_end->toDateString())
            ->whereDate('covers_to', '>=', $period->period_start->toDateString())
            ->get(['read_by', 'prepared_by', 'worked_on_by', 'accepted_by', 'before_the_rule'])
            ->flatMap(static fn (LegalAccountingImport $row): array => [...$row->workers(), $row->before_the_rule ? $row->accepted_by : null])
            ->filter()->map(intval(...))->unique()->values()->all();
    }

    /** Whether they gave a review of it that they still stand behind, of this version or an earlier one. */
    public static function reviewed(ClosingPeriod $period, User $person): bool
    {
        return in_array((int) $person->id, self::whoReviewed($period), true);
    }

    /** Whether their name is on an approval of it, as the first or the second. */
    public static function approved(ClosingPeriod $period, User $person): bool
    {
        return in_array((int) $person->id, self::whoApproved($period), true);
    }

    /** @return list<int> */
    public static function whoReviewed(ClosingPeriod $period): array
    {
        return self::whoGave($period, 'review', static fn (Builder $given) => $given->where('operation', '=', ClosingApproval::REVIEW));
    }

    /** @return list<int> */
    public static function whoApproved(ClosingPeriod $period): array
    {
        return self::whoGave($period, 'approval', static fn (Builder $given) => $given->where(static fn (Builder $signed) => $signed
            ->where('operation', '=', ClosingApproval::APPROVE)
            ->orWhere(static fn (Builder $beside) => $beside
                ->where('operation', '=', ClosingApproval::COUNTERSIGN)
                ->where('payload->signs_operation', '=', ClosingApproval::APPROVE))));
    }

    /**
     * Whose yes of that kind still stands on the period.
     *
     * @param  Closure(Builder<Approval>): mixed  $ofThatKind
     * @return list<int>
     */
    private static function whoGave(ClosingPeriod $period, string $kind, Closure $ofThatKind): array
    {
        return app(LegalEntityContext::class)->once('whose '.$kind.' stands on closing period '.$period->id, static fn (): array => Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->standing()
            ->whereNotNull('decided_by')
            ->tap($ofThatKind)
            ->distinct()->pluck('decided_by')->map(intval(...))->all());
    }
}
