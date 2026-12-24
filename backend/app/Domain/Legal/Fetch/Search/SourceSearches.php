<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Discovery\CompanyLawResearch;
use App\Domain\Legal\Discovery\LawAllowances;
use App\Domain\Legal\Discovery\ObservedReading;
use App\Domain\Legal\Monitoring\Watch\ExplainsChanges;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Legal\Rules\RuleCitation;
use App\Jobs\LookForLegalSources;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalSourceFind;
use App\Models\LegalSourceSearch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Has the web searched for where the law of a place on one subject is published, and for the bodies that
 * answer for it there.
 *
 * It is the one thing here that goes out to places nobody named beforehand, so it is off until paid
 * research is switched on, it needs a model recorded as one that searches, and somebody's spending limit
 * has to hold it. The question is a place, a subject and a language. No address it brings back is opened:
 * each is put before a person, and reading one still takes a source somebody accepted and a host somebody
 * allowed.
 */
final readonly class SourceSearches
{
    public const ASKED = 'legal.source_search.asked';

    public const ENDED = 'legal.source_search.ended';

    public const PAID_RESEARCH_IS_OFF = 'paid_research_is_off';

    /** A search is only paid for where a limit would stop it. */
    public const NO_SPENDING_LIMIT = 'no_spending_limit';

    /** Whoever asked may no longer ask. */
    public const NOT_ALLOWED = 'not_allowed_any_more';

    /** The worker went away in the middle. */
    public const CUT_OFF = 'cut_off';

    /** The legal officer begins one that stopped again after this long, and one that ended never. */
    private const AGAIN_AFTER_DAYS = 7;

    /** One nobody has heard from for this long is not coming back. */
    /** Pages of public bodies read right after a search. The next walk reads the rest. */
    private const READ_AT_ONCE = 5;

    private const GIVEN_UP_AFTER_MINUTES = 30;

    public function __construct(
        private FindsOfficialPages $web,
        private ExplainsChanges $money,
        private AuditLogger $audit,
        private LawAllowances $allowances,
        private CompanyLawResearch $companies,
        private ObservedReading $reading,
    ) {}

    /**
     * What has to be there before a search can be asked for and paid for by this person.
     *
     * @return list<string>
     */
    public function missing(User $by, ?LegalEntity $for = null): array
    {
        $why = $this->web->whyNot($for === null ? $this->allowances->of($by) : $this->allowances->ofCompany($for, 'law-search', $by, true));

        return array_values(array_unique(array_filter([
            PaidResearch::isOn() ? null : self::PAID_RESEARCH_IS_OFF,
            $why,
            $why === PagesFound::NO_MODEL || $this->money->canBePaidForBy($by) ? null : self::NO_SPENDING_LIMIT,
        ])));
    }

    /**
     * @param  User  $by  who asked, or who pays where the legal officer began it
     * @param  User|null  $officerOf  on whose authority the legal officer began it, or null where a person asked
     * @return array{0: ?LegalSourceSearch, 1: list<string>}
     */
    public function ask(Jurisdiction $place, string $subject, ?string $language, User $by, ?User $officerOf = null, ?LegalEntity $for = null): array
    {
        $missing = $for !== null && ! ($this->companies->wants($for, (int) $place->id, $subject) && $this->companies->of($for)->may_pay)
            ? ['the_company_does_not_want_it'] : $this->missing($by, $for);

        if ($missing !== []) {
            return [null, $missing];
        }

        self::giveUpOnTheLost($place, $subject);

        try {
            // Its own transaction, so that a second one running into the first leaves what is around it whole.
            $search = DB::transaction(static fn (): LegalSourceSearch => LegalSourceSearch::query()->create([
                'jurisdiction_id' => $place->id, 'topic' => $subject, 'language' => $language, 'state' => LegalSourceSearch::WAITING,
                'asked_by' => $by->id, 'asked_at' => now(), 'begun_by_officer' => $officerOf !== null,
            ]));
        } catch (UniqueConstraintViolationException) {
            return [null, ['searched_already']];
        }

        $this->audit->log(self::ASKED, $search, [], [
            'jurisdiction_id' => (int) $place->id, 'topic' => $subject, 'language' => $language,
            ...($officerOf === null ? [] : ['paid_for_by' => (int) $by->id]),
        ], $officerOf ?? $by);
        if ($for !== null) {
            $this->companies->isFor($for, $search, $officerOf ?? $by, $officerOf !== null);
        }

        LookForLegalSources::dispatch((int) $search->id, $for === null ? null : (int) $for->id);

        return [$search, []];
    }

    /**
     * Which of these nobody has looked for yet. What was looked for once is not looked for again without
     * a person asking, however little turned up.
     *
     * @param  list<array{place: Jurisdiction, subject: string}>  $wanted
     * @return array{new: list<array{place: Jurisdiction, subject: string}>, before: int, under_way: int, stopped: int}
     */
    public static function notLookedFor(array $wanted): array
    {
        $found = ['new' => [], 'before' => 0, 'under_way' => 0, 'stopped' => 0];
        $states = LegalSourceSearch::query()
            ->whereIn('jurisdiction_id', array_map(static fn (array $one): int => (int) $one['place']->id, $wanted))
            ->where(static fn ($search) => $search->where('state', '<>', LegalSourceSearch::STOPPED)->orWhere('ended_at', '>=', now()->subDays(self::AGAIN_AFTER_DAYS)))
            ->get(['jurisdiction_id', 'topic', 'state'])
            ->groupBy(static fn (LegalSourceSearch $search): string => $search->jurisdiction_id.' '.$search->topic);

        foreach ($wanted as $one) {
            $there = $states->get($one['place']->id.' '.$one['subject'])?->pluck('state') ?? collect();

            match (true) {
                $there->isEmpty() => $found['new'][] = $one,
                $there->contains(LegalSourceSearch::DONE) => $found['before']++,
                $there->intersect(LegalSourceSearch::UNDER_WAY)->isNotEmpty() => $found['under_way']++,
                default => $found['stopped']++,
            };
        }

        return $found;
    }

    /** Do it once. A second worker with the same message finds it taken. */
    public function carryOut(int $searchId, ?int $company = null): void
    {
        $mine = LegalSourceSearch::query()->whereKey($searchId)->where('state', LegalSourceSearch::WAITING)
            ->update(['state' => LegalSourceSearch::RUNNING, 'started_at' => now(), 'updated_at' => now()]);

        if ($mine !== 1) {
            return;
        }

        $search = LegalSourceSearch::query()->with(['jurisdiction', 'asker'])->findOrFail($searchId);
        $by = $search->asker;

        // Either can have been taken back while this waited its turn.
        if ($by === null || ! PlaceResearch::mayAsk($by)) {
            $this->end($search, self::NOT_ALLOWED);

            return;
        }

        if (! PaidResearch::isOn()) {
            $this->end($search, self::PAID_RESEARCH_IS_OFF);

            return;
        }

        $errand = $this->companies->errandOf($search, $company);

        // What a company asked for is never paid for by anybody else.
        if ($errand === null && $this->companies->isACompanys($search)) {
            $this->end($search, self::NOT_ALLOWED);

            return;
        }

        $allowance = $errand === null ? $this->allowances->of($by) : $this->allowances->ofCompany($errand->legalEntity, 'law-search:'.$search->id, $by, true);
        $answer = $this->web->find(
            self::nameOf($search->jurisdiction),
            RuleCitation::topics()[$search->topic]['en'],
            $search->language,
            self::countryOf($search->jurisdiction),
            $allowance,
        );
        $kept = KeptPages::of($answer);

        DB::transaction(function () use ($search, $answer, $kept, $errand): void {
            $search->finds()->createMany($kept->finds);
            $search->forceFill(['model' => $answer->model, 'cost_usd' => $errand === null ? $answer->cost : null]);
            $this->end($search, $answer->why, count($kept->finds), $kept->leftOut);
        });

        // What stands on the site of a public body is read at once, and is a source that is only observed.
        foreach (array_slice(array_filter($kept->finds, static fn (array $one): bool => $one['what'] === LegalSourceFind::SOURCE), 0, self::READ_AT_ONCE) as $one) {
            if ($this->reading->whyNot((string) $one['address'], $search->jurisdiction) === null) {
                $this->reading->first(['address' => (string) $one['address'], 'title' => $one['title'], 'topic' => $search->topic, 'how' => 'search'], $search->jurisdiction, $allowance);
            }
        }
    }

    public function wasCutOff(int $searchId): void
    {
        $search = LegalSourceSearch::query()->find($searchId);

        if ($search !== null && $search->isUnderWay()) {
            $this->end($search, self::CUT_OFF);
        }
    }

    /** @param  array<string, int>  $leftOut  how many, by why they were not kept */
    private function end(LegalSourceSearch $search, ?string $why, int $kept = 0, array $leftOut = []): void
    {
        $search->forceFill([
            'state' => $why === null ? LegalSourceSearch::DONE : LegalSourceSearch::STOPPED,
            'why' => $why,
            'left_out' => (object) $leftOut,
            'ended_at' => now(),
        ])->save();

        $this->audit->log(self::ENDED, $search, [], ['state' => $search->state, 'why' => $why, 'found' => $kept, 'not_kept' => array_sum($leftOut)], $search->asker);
    }

    /** A state on its own can be a name that several countries have, so it is said with what it lies in. */
    private static function countryOf(Jurisdiction $place): ?string
    {
        return preg_match('/^[A-Z]{2}$/', (string) $place->country_code) === 1 ? $place->country_code : null;
    }

    private static function nameOf(Jurisdiction $place): string
    {
        $names = [(string) $place->name];

        for ($around = $place->parent()->first(), $up = 0; $around !== null && $up < 5; $around = $around->parent()->first(), $up++) {
            $names[] = (string) $around->name;
        }

        return implode(', ', $names);
    }

    private static function giveUpOnTheLost(Jurisdiction $place, string $subject): void
    {
        LegalSourceSearch::query()->where('jurisdiction_id', $place->id)->where('topic', $subject)
            ->whereIn('state', LegalSourceSearch::UNDER_WAY)
            ->where('updated_at', '<', now()->subMinutes(self::GIVEN_UP_AFTER_MINUTES))
            ->update(['state' => LegalSourceSearch::STOPPED, 'why' => self::CUT_OFF, 'ended_at' => now(), 'updated_at' => now()]);
    }
}
