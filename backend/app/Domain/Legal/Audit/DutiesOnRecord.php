<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\Book;
use App\Domain\Legal\Filings\FilingSubmissions;
use App\Domain\Legal\Obligations\AskedDuty;
use App\Domain\Legal\Obligations\LicencesOnRecord;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\ObligationJudge;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Tax\TaxesOnRecord;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalFiling;
use App\Models\LegalFilingSubmission;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What is on record about the duties of some days, read once for all of them.
 *
 * A duty is shown to be done by evidence somebody accepted, by a return that was handed in and not turned
 * down, or, for a licence or a registration that ended, by the one that followed it. Whatever else is on
 * record is named and not taken for that: a mark somebody set, a duty somebody closed, a return that was
 * only prepared, or a payment with no return beside it.
 *
 * Which evidence stands is what the register of duties itself goes by ({@see ObligationJudge}). Evidence
 * that has only run out since showed the duty done at its time.
 */
final readonly class DutiesOnRecord
{
    public const TURNED_DOWN = 'a_return_was_turned_down';

    public const ONLY_MARKED = 'it_is_marked_as_done_and_nothing_shows_it';

    public const CLOSED = 'somebody_closed_it_with_a_reason';

    public const PREPARED = 'a_return_was_prepared_and_not_handed_in';

    public const OF_OTHER_DAYS = 'what_is_on_record_is_of_other_days';

    public const TAX_WITHOUT_A_RETURN = 'its_tax_is_on_record_without_a_return';

    public const NOTHING_FOLLOWED = 'it_was_ended_and_none_followed';

    /** What a duty was shown by. */
    public const EVIDENCE = 'evidence';

    public const A_RETURN = 'return';

    public const WHAT_FOLLOWED = 'what_followed';

    /** The best that is known of one duty is what is said of it. */
    private const FIRST = [ComparedLine::ON_RECORD => 0, ComparedLine::NOT_MET => 1, ComparedLine::NOT_SETTLED => 2];

    /** Said where nothing at all is on record. */
    private const NOTHING = ['stands' => ComparedLine::NOTHING_ON_RECORD, 'shown_on' => null, 'shown_by' => null, 'duty_id' => null, 'reason' => null];

    /**
     * @param  Collection<string, Collection<int, LegalObligation>>  $duties  by place and key
     * @param  Collection<int, Collection<int, LegalFiling>>  $filings  by the duty each answers
     * @param  Collection<int, LegalEntityFact>  $licences  every one there has been
     * @param  Collection<int, LegalEntityRegistration>  $registrations
     * @param  list<TaxOnRecord>  $taxes
     */
    private function __construct(
        private ObligationJudge $judge,
        private string $today,
        private LegalEntity $entity,
        private Collection $duties,
        private Collection $filings,
        private Collection $licences,
        private Collection $registrations,
        private array $taxes,
    ) {}

    /** @param  list<int>  $companies  whose books are read for the payments of a tax, after those of the business itself */
    public static function read(ObligationJudge $judge, TaxesOnRecord $known, LegalEntity $entity, array $companies, AuditPeriod $year, string $today): self
    {
        [$from, $to] = [$year->start->toDateString(), $year->end->toDateString()];
        $duties = LegalObligation::query()
            ->with(['determinedByVersion.packVersion', 'evidence.acceptedRuleVersion', 'evidence.file.attachment'])
            ->where('legal_entity_id', $entity->id)
            // A limit passed in these days is answered by a duty kept under a later period.
            ->where(static fn (Builder $when): Builder => $when->whereNull('period_end')->orWhereDate('period_end', '>=', $from))
            ->where(static fn (Builder $open): Builder => $open->whereNull('closure_reason')->orWhereNotIn('closure_reason', ObligationRegistry::GAVE_WAY))
            ->orderBy('id')->get();
        $taxes = [];

        // What was recorded of a business that is not on Odoo, or was not then, hangs on no company.
        foreach ([Book::ofEntity($entity), ...array_map(Book::ofCompany(...), $companies)] as $book) {
            // What a place calls its tax on value added is asked for a return that could be of either.
            $taxes = [...$taxes, ...array_values($known->of($entity, $book, $from, $to, static fn (): string => TaxType::VAT))];
        }

        return new self(
            $judge, $today, $entity,
            $duties->toBase()->groupBy(static fn (LegalObligation $duty): string => $duty->jurisdiction_id.'|'.$duty->obligation_key),
            LegalFiling::query()->with(['submissions', 'obligation', 'legalEntity'])
                ->where('legal_entity_id', $entity->id)->whereIn('legal_obligation_id', $duties->modelKeys())
                ->orderBy('id')->get()->toBase()->groupBy(static fn (LegalFiling $filing): int => (int) $filing->legal_obligation_id),
            LicencesOnRecord::everHeldBy((int) $entity->id),
            LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->where('status', '!=', 'pending')->orderBy('id')->get()->toBase(),
            $taxes,
        );
    }

    /**
     * How a duty the law asked for stands on the record.
     *
     * @return array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}
     */
    public function about(AskedDuty $asked): array
    {
        $days = [$asked->when['period_start'] ?? null, $asked->when['period_end'] ?? null];
        $its = [];
        $others = [];

        foreach ($this->duties->get($asked->place->id.'|'.$asked->key, collect()) as $duty) {
            $of = [$duty->period_start?->toDateString(), $duty->period_end?->toDateString()];

            if ([$duty->period_key, $duty->trigger_key] === $asked->which || ($days[0] !== null && $days === $of)) {
                $its[] = $this->shownBy($duty);
            } elseif ($days[0] !== null && $days[1] !== null && $of[0] !== null && $of[1] !== null && $of[0] <= $days[1] && $of[1] >= $days[0]) {
                $others[] = $this->shownBy($duty);
            }
        }

        $best = self::best($its);

        if ($best !== null && $best['stands'] === ComparedLine::ON_RECORD) {
            return $best;
        }

        return $this->followed($asked) ?? $best ?? $this->nearly($asked, self::best($others), $days);
    }

    /**
     * How a limit that was passed on a day stands, where no registration says so: by what somebody put to the
     * duty it made, whatever period that duty is kept under.
     *
     * @return array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}
     */
    public function aboutALimit(int $place, string $key, string $passedOn): array
    {
        return self::best($this->duties->get($place.'|'.$key, collect())
            ->filter(static fn (LegalObligation $duty): bool => $duty->period_end === null || $duty->period_end->toDateString() >= $passedOn)
            ->map(fn (LegalObligation $duty): ?array => $this->shownBy($duty))->values()->all()) ?? self::NOTHING;
    }

    /** @return array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}|null null where nobody put anything to it */
    private function shownBy(LegalObligation $duty): ?array
    {
        $basis = $this->judge->basisOf($duty, $this->today);
        $last = StatusJudgement::latest($basis->standing(EvidenceStanding::STANDS, EvidenceStanding::EXPIRED));
        $says = $last === null ? null : $duty->evidence->firstWhere('id', $last['id']);
        $filings = $this->filings->get((int) $duty->id, collect());
        $handedIn = $filings->whereIn('status', [LegalFiling::SUBMITTED, LegalFiling::ACCEPTED])
            ->flatMap(static fn (LegalFiling $filing): array => $filing->submissions
                ->map(static fn (LegalFilingSubmission $one): string => FilingSubmissions::handedInOn($one, $filing))->all())
            ->min();
        $told = static fn (string $stands, ?string $on = null, ?string $by = null, ?string $why = null): array => [
            'stands' => $stands, 'shown_on' => $on, 'shown_by' => $by, 'duty_id' => (int) $duty->id, 'reason' => $why,
        ];

        // What was accepted as showing that it was not done speaks last, unless a return came after it.
        if ($last !== null && $last['shows'] === LegalObligationEvidence::FAILURE && ($handedIn === null || $handedIn <= $last['on'])) {
            return $told(ComparedLine::NOT_MET, $says?->occurred_on?->toDateString(), self::EVIDENCE, StatusJudgement::FAILURE_SHOWN);
        }

        if ($last !== null || $handedIn !== null) {
            $shown = $last === null || $last['shows'] === LegalObligationEvidence::FAILURE ? null : $says?->occurred_on?->toDateString();

            // The first day it is known of. A second paper about the same thing does not make it later.
            return $handedIn !== null && ($shown === null || $handedIn <= $shown)
                ? $told(ComparedLine::ON_RECORD, $handedIn, self::A_RETURN)
                : $told(ComparedLine::ON_RECORD, $shown, self::EVIDENCE);
        }

        $lapsed = StatusJudgement::latest($basis->standing(EvidenceStanding::RULE_CHANGED, EvidenceStanding::FILE_CHANGED, EvidenceStanding::FILE_GONE));

        return match (true) {
            $basis->standing(EvidenceStanding::AWAITING) !== [] => $told(ComparedLine::NOT_SETTLED, why: StatusJudgement::AWAITING_REVIEW),
            $filings->contains('status', LegalFiling::REJECTED) => $told(ComparedLine::NOT_MET, by: self::A_RETURN, why: self::TURNED_DOWN),
            $lapsed !== null => $told(ComparedLine::NOT_SETTLED, why: $lapsed['standing'] === EvidenceStanding::RULE_CHANGED
                ? StatusJudgement::EVIDENCE_RULE_CHANGED : StatusJudgement::EVIDENCE_FILE_CHANGED),
            $duty->lifecycle_state === LegalObligation::CLOSED => $told(ComparedLine::NOT_SETTLED, why: self::CLOSED),
            $duty->wasFiled() => $told(ComparedLine::NOT_SETTLED, why: self::ONLY_MARKED),
            $filings->isNotEmpty() => $told(ComparedLine::NOT_SETTLED, why: self::PREPARED),
            default => null,
        };
    }

    /**
     * What followed a licence or a registration that ended, or null where the duty is about neither or
     * nothing is known to have followed it.
     *
     * @return array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}|null
     */
    private function followed(AskedDuty $asked): ?array
    {
        $event = $asked->behind['event']['code'] ?? null;
        $id = (int) ($asked->behind['event']['record']['id'] ?? 0);
        $ended = $asked->about->toDateString();

        [$followed, $on, $wasEnded] = match ($event) {
            DutyEvent::LICENCE_ENDING => $this->nextLicence($this->licences->firstWhere('id', $id), $ended),
            DutyEvent::REGISTRATION_ENDING => $this->nextRegistration($this->registrations->firstWhere('id', $id), $ended),
            default => [false, null, false],
        };

        return match (true) {
            $followed => [...self::NOTHING, 'stands' => ComparedLine::ON_RECORD, 'shown_on' => $on, 'shown_by' => self::WHAT_FOLLOWED],
            $wasEnded => [...self::NOTHING, 'stands' => ComparedLine::NOT_SETTLED, 'reason' => self::NOTHING_FOLLOWED],
            default => null,
        };
    }

    /**
     * Whether a licence was followed by another: the row that took its place, or one of the same name from the
     * same authority for the same place, that runs on after it.
     *
     * @return array{0: bool, 1: string|null, 2: bool} with the day the later one was given, where that is on record, and whether somebody ended the first
     */
    private function nextLicence(?LegalEntityFact $licence, string $ended): array
    {
        if ($licence === null) {
            return [false, null, false];
        }

        $begun = LicencesOnRecord::beginOf($licence);
        $named = fn (LegalEntityFact $one): array => [
            $one->fact_key, LicencesOnRecord::plain($one->value['label'] ?? ''), LicencesOnRecord::plain($one->value['authority'] ?? ''),
            LicencesOnRecord::placeOf($one, $this->entity),
        ];
        $chain = [];

        for ($one = $licence; $one?->superseded_by_id !== null && ! isset($chain[(int) $one->superseded_by_id]); $one = $this->licences->firstWhere('id', $one->superseded_by_id)) {
            $chain[(int) $one->superseded_by_id] = true;
        }

        $later = $this->licences->filter(static function (LegalEntityFact $one) use ($licence, $ended, $begun, $named, $chain): bool {
            $end = LicencesOnRecord::endOf($one);
            $begins = LicencesOnRecord::beginOf($one);

            return $one->id !== $licence->id && (isset($chain[(int) $one->id]) || $named($one) === $named($licence))
                && ($end === null ? $begins !== null && $begins > ($begun ?? '') : $end > $ended);
        });

        return [
            $later->isNotEmpty(),
            $later->map(static fn (LegalEntityFact $one): ?string => LicencesOnRecord::beginOf($one))
                ->filter(static fn (?string $day): bool => $day !== null && $day > ($begun ?? ''))->min(),
            $licence->superseded_by_id === null && $licence->effective_to !== null,
        ];
    }

    /** @return array{0: bool, 1: string|null, 2: bool} as for a licence */
    private function nextRegistration(?LegalEntityRegistration $registration, string $ended): array
    {
        if ($registration === null) {
            return [false, null, false];
        }

        $next = CarbonImmutable::parse($ended)->addDay()->toDateString();
        $later = $this->registrations->filter(static fn (LegalEntityRegistration $one): bool => $one->id !== $registration->id
            && [$one->kind, $one->tax_domain, $one->jurisdiction_id] === [$registration->kind, $registration->tax_domain, $registration->jurisdiction_id]
            && $one->coveredOn($next));

        return [$later->isNotEmpty(), $later->map(static fn (LegalEntityRegistration $one): ?string => $one->registered_on?->toDateString())->filter()->min(), false];
    }

    /**
     * What is on record that is not the thing itself: something of other days that reach into these, or a
     * payment or an assessment of the tax the return is about.
     *
     * @param  array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}|null  $other
     * @param  array{0: string|null, 1: string|null}  $days
     * @return array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}
     */
    private function nearly(AskedDuty $asked, ?array $other, array $days): array
    {
        if ($other !== null) {
            return [...self::NOTHING, 'stands' => ComparedLine::NOT_SETTLED, 'duty_id' => $other['duty_id'], 'reason' => self::OF_OTHER_DAYS];
        }

        $tax = TaxType::of((array) $asked->version->outcome, (string) $asked->rule->key);
        $isPaid = $days[0] !== null && $tax !== TaxType::UNKNOWN && array_any($this->taxes, static fn (TaxOnRecord $row): bool => $row->tax === $tax
            && $row->place === (int) $asked->place->id && $row->from <= $days[1] && $row->to >= $days[0]
            && ($row->payments !== [] || $row->assessed !== null || $row->filed !== null));

        return $isPaid ? [...self::NOTHING, 'stands' => ComparedLine::NOT_SETTLED, 'reason' => self::TAX_WITHOUT_A_RETURN] : self::NOTHING;
    }

    /**
     * @param  list<array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}|null>  $each
     * @return array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}|null
     */
    private static function best(array $each): ?array
    {
        $each = array_values(array_filter($each));
        usort($each, static fn (array $one, array $other): int => [self::FIRST[$one['stands']], $one['shown_on'] ?? '9999'] <=> [self::FIRST[$other['stands']], $other['shown_on'] ?? '9999']);

        return $each[0] ?? null;
    }
}
