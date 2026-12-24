<?php

declare(strict_types=1);

namespace App\Domain\Legal\Exchange;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalExchangeRate;
use App\Models\LegalExchangeRateList;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How the exchange rates an authority publishes come to be relied on: copied from its text, said yes
 * to as one list, and taken back when they were wrong.
 *
 * The platform brings none. A currency or a day nobody recorded has no rate, and the rate of the
 * books is never put in its place.
 */
final readonly class RateLists
{
    /** What an approval of one is asked about. */
    public const SUBJECT = LegalExchangeRateList::class;

    /** A year of days for one currency, and more. A longer one is copied down as several. */
    public const MOST_RATES = 400;

    public function __construct(private ApprovalGate $approvals, private AuditLogger $audit) {}

    /**
     * Copy a list down, or correct one nobody decided on yet.
     *
     * @param  array{legal_source_version_id: int, source_locator?: ?string, rates: list<array{of_amount: string, of_currency: string, in_amount: string, in_currency: string, holds_from: string, holds_to: string}>}  $values
     * @return array{0: ?LegalExchangeRateList, 1: list<string>}
     */
    public function record(Jurisdiction $place, array $values, User $by, ?LegalExchangeRateList $open = null): array
    {
        if ($open !== null && $open->state !== LegalExchangeRateList::PROPOSED) {
            return [null, ['it_was_decided_on']];
        }

        $rates = array_map(static fn (array $rate): array => [
            ...$rate,
            'of_currency' => strtoupper($rate['of_currency']),
            'in_currency' => strtoupper($rate['in_currency']),
        ], array_values($values['rates']));
        $problems = [...self::problemsWithText($place, (int) $values['legal_source_version_id']), ...self::problemsWithin($rates)];

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($place, $values, $rates, $by, $open): LegalExchangeRateList {
            $list = $open ?? new LegalExchangeRateList([
                'jurisdiction_id' => (int) $place->id, 'state' => LegalExchangeRateList::PROPOSED, 'recorded_by' => (int) $by->id,
            ]);
            $list->forceFill([
                'legal_source_version_id' => (int) $values['legal_source_version_id'],
                'source_locator' => trim((string) ($values['source_locator'] ?? '')) ?: null,
            ])->save();
            $list->rates()->delete();

            foreach ($rates as $rate) {
                $list->rates()->create([...$rate, 'jurisdiction_id' => (int) $place->id]);
            }

            $this->say($open === null ? 'recorded' : 'corrected', $list, $by, ['rates' => count($rates)]);

            return $list->refresh();
        }), []];
    }

    /** @return array<string, mixed> what a yes is given to, down to each rate */
    public static function payload(LegalExchangeRateList $list): array
    {
        return [
            'exchange_rate_list_id' => (int) $list->id,
            'jurisdiction_id' => (int) $list->jurisdiction_id,
            'legal_source_version_id' => (int) $list->legal_source_version_id,
            'source_locator' => $list->source_locator,
            'rates' => $list->rates()->get()->map(static fn (LegalExchangeRate $rate): array => $rate->printed())->all(),
        ];
    }

    /**
     * The request still open on each list: asked for and undecided, or granted and not used yet.
     *
     * @param  Collection<int, LegalExchangeRateList>  $lists
     * @return Collection<int, Approval> by list
     */
    public function requestsOpenOn(Collection $lists): Collection
    {
        return Approval::query()
            ->forOperation(ApprovalOperation::EXCHANGE_RATES_APPROVE)
            ->where('subject_type', self::SUBJECT)
            ->whereIn('subject_id', $lists->where('state', LegalExchangeRateList::PROPOSED)->pluck('id'))
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with('requester:id,name')
            ->orderBy('id')->get()
            ->filter(fn (Approval $open): bool => $open->isPending() || $this->approvals->stillGivenBy($open))
            ->keyBy('subject_id');
    }

    /**
     * Ask, decide and put in use in one act, for somebody who may do all three. Where a second person
     * is needed the request stays with them, and no figure rests on the list yet.
     *
     * @return array{0: ?LegalExchangeRateList, 1: list<string>}
     */
    public function approve(LegalExchangeRateList $list, User $by, ?string $note = null): array
    {
        $problems = self::problemsWithApproving($list);

        // Before anything is granted: a yes to a list that cannot be used would stand unspent.
        return $problems !== [] ? [null, $problems] : DB::transaction(function () use ($list, $by, $note): array {
            $digest = ApprovalDigest::of(self::payload($list));
            $request = $this->requestsOpenOn(new Collection([$list]))->first();
            $problems = [];

            if (! $request instanceof Approval || ! hash_equals((string) $request->payload_digest, $digest)) {
                [$request, $problems] = $this->approvals->request(
                    ApprovalOperation::EXCHANGE_RATES_APPROVE, $by, self::payload($list),
                    jurisdictionId: (int) $list->jurisdiction_id, subjectType: self::SUBJECT, subjectId: (int) $list->id, note: $note,
                );
            }

            if ($request instanceof Approval && $request->isPending()) {
                [$request, $problems] = $this->approvals->approve((int) $request->id, $by, $digest, $note);
            }

            return $request instanceof Approval ? $this->putInUse($list, $by, $request, $note) : [null, $problems];
        });
    }

    /** @return array{0: ?LegalExchangeRateList, 1: list<string>} */
    public function refuse(LegalExchangeRateList $list, User $by, string $because): array
    {
        if ($list->state !== LegalExchangeRateList::PROPOSED) {
            return [null, ['it_was_decided_on']];
        }

        return [DB::transaction(function () use ($list, $by, $because): LegalExchangeRateList {
            foreach ($this->requestsOpenOn(new Collection([$list])) as $request) {
                $this->approvals->supersede((int) $request->id, $by, 'the_list_was_refused');
            }

            $list->forceFill([
                'state' => LegalExchangeRateList::REFUSED,
                'decided_by' => (int) $by->id, 'decided_at' => CarbonImmutable::now(), 'decision_note' => trim($because),
            ])->save();
            $this->say('refused', $list, $by);

            return $list;
        }), []];
    }

    /**
     * Take a list out of use because it was wrong. What was worked out from it keeps naming it.
     *
     * @return array{0: ?LegalExchangeRateList, 1: list<string>}
     */
    public function withdraw(LegalExchangeRateList $list, User $by, string $because): array
    {
        if ($list->state !== LegalExchangeRateList::APPROVED) {
            return [null, ['it_is_not_in_use']];
        }

        return [DB::transaction(function () use ($list, $by, $because): LegalExchangeRateList {
            $list->forceFill([
                'state' => LegalExchangeRateList::WITHDRAWN,
                'withdrawn_by' => (int) $by->id, 'withdrawn_at' => CarbonImmutable::now(), 'withdrawn_because' => trim($because),
            ])->save();
            $list->rates()->update(['stands' => false]);
            $this->say('withdrawn', $list, $by);

            return $list;
        }), []];
    }

    /** @return array{0: ?LegalExchangeRateList, 1: list<string>} */
    private function putInUse(LegalExchangeRateList $list, User $by, Approval $request, ?string $note): array
    {
        // Two lists of one place are put in use one after the other, so that the second meets the first.
        Jurisdiction::query()->whereKey($list->jurisdiction_id)->lockForUpdate()->first();
        $taken = self::alreadyStanding($list);

        if ($taken !== []) {
            return [null, $taken];
        }

        [$spent, $problems] = $this->approvals->consume(ApprovalOperation::EXCHANGE_RATES_APPROVE, (int) $request->id, $by, self::payload($list));

        if (! $spent instanceof Approval) {
            return [null, $problems];
        }

        $list->forceFill([
            'state' => LegalExchangeRateList::APPROVED, 'approval_id' => (int) $spent->id,
            'decided_by' => (int) $by->id, 'decided_at' => CarbonImmutable::now(), 'decision_note' => trim((string) $note) ?: null,
        ])->save();
        $list->rates()->update(['stands' => true]);
        $this->say('approved', $list, $by, ['approval_id' => (int) $spent->id]);

        return [$list, []];
    }

    /** @return list<string> */
    private static function problemsWithApproving(LegalExchangeRateList $list): array
    {
        if ($list->state !== LegalExchangeRateList::PROPOSED) {
            return ['it_was_decided_on'];
        }

        $text = LegalSourceVersion::query()->whereKey($list->legal_source_version_id);

        return [...array_keys(array_filter([
            'its_text_is_not_accepted' => (clone $text)->whereIn('status', LegalSourceVersion::CITABLE)->doesntExist(),
            'nobody_compared_its_text' => (clone $text)->verified()->doesntExist(),
        ])), ...self::alreadyStanding($list)];
    }

    /** @return list<string> */
    private static function problemsWithText(Jurisdiction $place, int $text): array
    {
        $version = LegalSourceVersion::query()->with('source:id,jurisdiction_id')->find($text);
        $of = $version?->source?->jurisdiction_id;

        return array_keys(array_filter([
            'there_is_no_such_text' => $version === null,
            'the_text_is_of_another_place' => $of !== null
                && ! in_array((int) $of, array_map(static fn (Jurisdiction $one): int => (int) $one->id, $place->lineage()), true),
        ]));
    }

    /**
     * What is wrong with a list as it stands, each with the pair and the day it is about.
     *
     * @param  list<array<string, string>>  $rates
     * @return list<string>
     */
    private static function problemsWithin(array $rates): array
    {
        $problems = [];
        $days = [];

        foreach ($rates as $rate) {
            $pair = LegalExchangeRate::pairOf($rate['of_currency'], $rate['in_currency']);

            if ($rate['of_currency'] === $rate['in_currency']) {
                $problems[] = 'a_rate_is_between_two_currencies:'.$pair;
            }

            if ($rate['holds_to'] < $rate['holds_from']) {
                $problems[] = 'it_ends_before_it_begins:'.$pair.' '.$rate['holds_from'];
            }

            $days[$pair][] = [$rate['holds_from'], $rate['holds_to']];
        }

        foreach ($days as $pair => $spans) {
            sort($spans);

            for ($at = 1; $at < count($spans); $at++) {
                if ($spans[$at][0] <= $spans[$at - 1][1]) {
                    $problems[] = 'two_rates_for_one_day:'.$pair.' '.$spans[$at][0];
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /** @return list<string> the pairs and days another list in use has a rate for */
    private static function alreadyStanding(LegalExchangeRateList $list): array
    {
        $met = DB::table('legal_exchange_rates as asked')
            ->join('legal_exchange_rates as standing', static function ($join): void {
                $join->on('standing.jurisdiction_id', '=', 'asked.jurisdiction_id')
                    ->on('standing.legal_exchange_rate_list_id', '<>', 'asked.legal_exchange_rate_list_id')
                    ->on('standing.holds_from', '<=', 'asked.holds_to')
                    ->on('standing.holds_to', '>=', 'asked.holds_from')
                    ->whereRaw('least(standing.of_currency, standing.in_currency) = least(asked.of_currency, asked.in_currency)')
                    ->whereRaw('greatest(standing.of_currency, standing.in_currency) = greatest(asked.of_currency, asked.in_currency)');
            })
            ->where('asked.legal_exchange_rate_list_id', $list->id)->where('standing.stands', true)
            ->orderByRaw('greatest(standing.holds_from, asked.holds_from)')->orderBy('asked.id')
            ->limit(5)
            ->get(['asked.of_currency', 'asked.in_currency', DB::raw('greatest(standing.holds_from, asked.holds_from) as day')]);

        return $met->map(static fn (object $one): string => 'another_list_has_that_day:'
            .LegalExchangeRate::pairOf($one->of_currency, $one->in_currency).' '.$one->day)->unique()->values()->all();
    }

    /** @param  array<string, mixed>  $context */
    private function say(string $what, LegalExchangeRateList $list, User $by, array $context = []): void
    {
        $this->audit->log('legal.exchange_rates.'.$what, $list, [], [
            'jurisdiction_id' => (int) $list->jurisdiction_id, 'legal_source_version_id' => (int) $list->legal_source_version_id, ...$context,
        ], $by);
    }
}
