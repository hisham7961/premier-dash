<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Figures\WhenItWasRead;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyEvidence;
use App\Models\StrategyLesson;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Puts together what the board is told about one question, out of the engines and the parts of the center.
 *
 * It is read as nobody, inside the one company, and every fact carries what its reader has to hold. A part
 * that fails keeps no other from being heard and is named as one that failed. A figure of days whose books
 * were not read yet is not known, whatever the books say so far.
 */
final readonly class PacketMaker
{
    public const FIGURES = ['net_invoiced_sales', 'gross_profit', 'net_profit', 'cash', 'receivables', 'payables'];

    /** What an engine of assumptions shows of the books, so whoever may not read them is not shown it. */
    public const SIMULATED_NEEDS = [Permissions::STRATEGY_VIEW_FINANCE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES];

    /** Days before the session that the other parts of the center are asked about. */
    private const LOOK_BACK_DAYS = 90;

    private const MONTHS = 12;

    /** @param  iterable<SpeaksInABrief>  $parts  the parts of the center, without the board itself */
    public function __construct(
        private InsideOneCompany $inside,
        private CompanyContext $companies,
        private EntityClock $clock,
        private BooksOfACompany $books,
        private CompanyFigures $figures,
        private WhenItWasRead $reading,
        private DatedNumbers $dated,
        private ProjectEngine $projects,
        private SimulationEngine $whatIf,
        private ReadsTheLaw $law,
        private EvidenceDesk $evidence,
        private iterable $parts,
    ) {}

    /** The twelve months that are over, by the calendar of the company. */
    public function days(Knowledge $who): DateRange
    {
        $month = $this->clock->today($who->company)->startOfMonth();

        return DateRange::of($month->subMonths(self::MONTHS), $month->subDay());
    }

    public function make(Knowledge $who, StrategyDecisionVersion $version): Packet
    {
        return $this->inside->run($who->company, function () use ($who, $version): Packet {
            $days = $this->days($who);
            $facts = $missing = [];

            foreach ([
                'profile' => fn (): array => self::profile($who),
                'figures' => fn (): array => $this->figures($who, $days),
                'forecast' => fn (): array => $this->forecast($who, $days),
                'money' => fn (): array => $this->money($who, $version),
                'whatif' => fn (): array => $this->whatIf($who, $version, $days),
                'law' => fn (): array => $this->law($who, self::countriesOf($version)),
                'evidence' => fn (): array => $this->evidence($version),
                'assumptions' => fn (): array => $this->assumptions($version),
                'lessons' => static fn (): array => self::lessons($who, $version),
            ] as $part => $ask) {
                self::tried($part, $ask, $facts, $missing);
            }

            foreach ($this->parts as $at => $speaks) {
                self::tried('part', fn (): array => $this->heard($who, $speaks), $facts, $missing);
            }

            return Packet::of($facts, $missing);
        });
    }

    /**
     * The same questions again for facts a conclusion rests on, over the same days.
     *
     * @param  list<string>  $keys
     * @return array{0: array<string, Fact>, 1: list<string>} the answers of now, and the ones that cannot be had now
     */
    public function again(Knowledge $who, StrategyDecisionVersion $version, DateRange $days, array $keys): array
    {
        return $this->inside->run($who->company, function () use ($who, $version, $days, $keys): array {
            $asks = static fn (string $section): bool => array_any($keys, static fn (string $key): bool => str_starts_with($key, $section.'.'));
            $of = static fn (string $section): array => array_values(array_map(
                static fn (string $key): string => substr($key, strlen($section) + 1),
                array_filter($keys, static fn (string $key): bool => str_starts_with($key, $section.'.')),
            ));
            $facts = $missing = [];

            foreach (array_filter([
                'goal' => $asks('goal') || $asks('limit') ? static fn (): array => self::profile($who) : null,
                'figure' => $asks('figure') ? fn (): array => $this->figures($who, $days, $of('figure')) : null,
                'whatif' => $asks('whatif') ? fn (): array => $this->whatIf($who, $version, $days) : null,
                'money' => $asks('money') ? fn (): array => $this->money($who, $version) : null,
                'law' => $asks('law') ? fn (): array => $this->law($who, $of('law')) : null,
            ]) as $part => $ask) {
                self::tried($part, $ask, $facts, $missing);
            }

            $now = Packet::of($facts)->facts;
            $failed = array_column($missing, 'part');
            $unanswered = array_values(array_filter($keys, static fn (string $key): bool => in_array(explode('.', $key)[0], $failed, true)
                || (($now[$key] ?? null)?->more['waits'] ?? false) === true));

            return [array_intersect_key($now, array_flip($keys)), $unanswered];
        });
    }

    /** @return list<string> the countries the options are about */
    public static function countriesOf(StrategyDecisionVersion $version): array
    {
        return array_values(array_unique(array_merge([], ...array_map(static fn (array $one): array => $one['countries'] ?? [], $version->options))));
    }

    /**
     * @param  Closure(): list<Fact>  $ask
     * @param  list<Fact>  $facts
     * @param  list<array{part: string, said: Said}>  $missing
     */
    private static function tried(string $part, Closure $ask, array &$facts, array &$missing): void
    {
        try {
            // A query that fails would otherwise take the rest of the transaction it stands in with it.
            array_push($facts, ...DB::transaction($ask));
        } catch (Throwable $e) {
            report($e);
            $missing[] = ['part' => $part, 'said' => Said::of('strategy_board.failed', ['part' => Said::of('strategy_board.sections.'.$part)])];
        }
    }

    /** @return list<Fact> */
    private static function profile(Knowledge $who): array
    {
        $facts = [];

        foreach (['goal' => $who->goals(), 'limit' => $who->limits()] as $kind => $statements) {
            foreach ($statements as $one) {
                if ($one->saysSomething()) {
                    $facts[] = new Fact(
                        $kind.'.'.$one->key, 'profile', Said::of('strategy_board.facts.'.$kind, ['words' => self::wordsOf($one)]), $one->standing, $one->needs,
                        Fact::markOf($one->value, $one->standing, $one->market), on: $one->on, evidenceIds: $one->evidenceIds, link: '/strategy/knowledge?section='.$kind.'s&entity='.$who->company->id,
                        more: $kind === 'limit' && is_array($one->value) ? array_intersect_key($one->value, ['kind' => 1, 'amount' => 1, 'currency' => 1]) : [],
                    );
                }
            }
        }

        return $facts;
    }

    /** @return array{en: string, ar: string} in the words it was written in, where there is only one of the two */
    private static function wordsOf(Statement $one): array
    {
        $plain = is_array($one->value) ? (string) ($one->value['text'] ?? $one->value['name'] ?? $one->value['name_ar'] ?? $one->key) : (string) $one->value;

        return ['en' => $one->name('en') ?? $plain, 'ar' => $one->name('ar') ?? $plain];
    }

    /**
     * @param  list<string>  $ids
     * @return list<Fact>
     */
    private function figures(Knowledge $who, DateRange $days, array $ids = self::FIGURES): array
    {
        return array_map(function (string $id) use ($who, $days): Fact {
            $figure = $this->figures->metric($who->company, $id, $days);
            $waits = $figure->metric->isAvailable() ? $this->reading->waitsFor($who, $id, $days) : null;
            $metric = $waits === null ? $figure->metric : Metric::missingAs($figure->metric, []);

            return new Fact(
                'figure.'.$id, 'figures', Said::of($waits === null ? 'strategy_board.facts.figure' : 'strategy_board.facts.figure_waits', ['name' => self::nameOf($id), 'day' => $days->endDate()]),
                $waits === null && $metric->isAvailable() ? Standing::VERIFIED_INTERNAL : Standing::UNKNOWN, self::financeNeeds($figure),
                $waits === null ? $figure->digest() : Fact::markOf('waits'), $waits === null ? $metric : null, $days->startDate(), $days->endDate(), $days->endDate(),
                more: $waits === null ? array_filter(['parts' => array_map(static fn (array $one): array => ['name' => $one['name'], 'metric' => $one['metric']], $figure->parts)]) : ['waits' => true],
            );
        }, $ids);
    }

    /** @return list<string> */
    private static function financeNeeds(Figure $figure): array
    {
        return Packet::together([$figure->needs, [Permissions::STRATEGY_VIEW_FINANCE]]);
    }

    /** @return array{en: string, ar: string} */
    public static function nameOf(string $metric): array
    {
        return MetricRegistry::has($metric)
            ? ['en' => MetricRegistry::get($metric)->label, 'ar' => MetricRegistry::get($metric)->labelAr]
            : ['en' => (string) __('strategy_board.figures.'.$metric, [], 'en'), 'ar' => (string) __('strategy_board.figures.'.$metric, [], 'ar')];
    }

    /** The three months ahead out of the months that were read, by the one engine of forecasts. @return list<Fact> */
    private function forecast(Knowledge $who, DateRange $days): array
    {
        $over = DateRange::of(CarbonImmutable::parse($days->startDate())->subMonths(self::MONTHS), $days->endDate());
        $months = $this->figures->series($who->company, 'net_invoiced_sales', 'month', $over);
        $isRead = $months !== [] && $this->reading->waitsFor($who, 'net_invoiced_sales', $over) === null;
        $told = $isRead ? $this->dated->project(array_map(static fn (Figure $one): array => [
            'on' => $one->days->startDate(), 'value' => $one->metric->isAvailable() ? $one->metric->decimal() : null,
        ], $months), 'month', 3, $this->clock->today($who->company)->toDateString(), DatedNumbers::SUM) : null;
        $isKnown = $told?->isAvailable() === true && $told->periodsSinceTheLast === 0;
        $points = $isKnown ? json_decode((string) json_encode($told), true, flags: JSON_THROW_ON_ERROR) : null;

        return [new Fact(
            'forecast.net_invoiced_sales', 'forecast', Said::of($isKnown ? 'strategy_board.facts.forecast' : 'strategy_board.facts.no_forecast', ['name' => self::nameOf('net_invoiced_sales')]),
            $isKnown ? Standing::ESTIMATED : Standing::UNKNOWN, $months === [] ? [Permissions::STRATEGY_VIEW_FINANCE, Permissions::FINANCE_VIEW] : self::financeNeeds($months[0]), Fact::markOf($points),
            from: $over->startDate(), to: $over->endDate(), on: $over->endDate(),
            more: $isKnown ? ['currency' => $months[0]->metric->money()?->currency, 'points' => $points['points'], 'method' => $points['projection']['method'] ?? null, 'accuracy' => $points['projection']['accuracy'] ?? null] : [],
        )];
    }

    /** @return list<Fact> */
    private function money(Knowledge $who, StrategyDecisionVersion $version): array
    {
        $facts = [];

        foreach ($version->options as $option) {
            if (isset($option['project'])) {
                $told = $this->projects->work(ProjectPlan::of($option['project']), $this->books->of($who->company)->companyIds()[0] ?? null);
                $worst = $told->worst();
                $base = $told->base();
                $by = $base->npv->isAvailable() ? 'npv' : 'netCash';
                $facts[] = new Fact(
                    'money.'.$option['key'], 'money', Said::of('strategy_board.facts.project', ['option' => $option['name']]),
                    $base->{$by}->isAvailable() ? Standing::ESTIMATED : Standing::UNKNOWN, [Permissions::STRATEGY_VIEW_FINANCE],
                    Fact::markOf($told->plan->digest(), $told->engineVersion, $told->rates),
                    more: [
                        'measure' => $by === 'npv' ? 'npv' : 'net_cash', 'currency' => $told->plan->currency, 'base' => $base->{$by}->decimal(), 'best' => $told->best()?->{$by}->decimal(),
                        'worst' => $worst?->{$by}->decimal(), 'has_worst' => $worst !== null, 'lowest_cash' => ($worst ?? $base)->lowestCash->decimal(),
                        'figures' => json_decode((string) json_encode($told), true, flags: JSON_THROW_ON_ERROR),
                    ],
                );
            } elseif (isset($option['cost'])) {
                $isAssumed = ($option['cost']['basis'] ?? 'assumed') === 'assumed';
                $facts[] = new Fact(
                    'money.'.$option['key'], 'money', Said::of('strategy_board.facts.cost_alone', ['option' => $option['name'], 'amount' => $option['cost']['amount'].' '.$option['cost']['currency']]),
                    $isAssumed ? Standing::ESTIMATED : Standing::OWNER_STATED, [Permissions::STRATEGY_VIEW_FINANCE], Fact::markOf($option['cost']),
                    more: ['measure' => 'cost', 'currency' => $option['cost']['currency'], 'base' => null, 'best' => null, 'worst' => null, 'has_worst' => false, 'lowest_cash' => bcmul('-1', $option['cost']['amount'], 6),
                        'basis' => $isAssumed ? 'assumed' : 'quoted', 'is_backed' => ! $isAssumed && $this->standingOf($version, $option['evidence_ids'] ?? []) !== []],
                );
            }
        }

        return $facts;
    }

    /** @return list<Fact> */
    private function whatIf(Knowledge $who, StrategyDecisionVersion $version, DateRange $days): array
    {
        $with = array_values(array_filter($version->options, static fn (array $one): bool => ($one['levers'] ?? []) !== []));

        if ($with === []) {
            return [];
        }

        $books = $this->books->of($who->company);
        $why = $books->whyNotRead ?? $books->whyNotAdded ?? ($books->keptHere ? Said::of('strategy_board.facts.own_books_are_not_simulated') : null) ?? $this->reading->waitsFor($who, 'net_profit', $days);

        if ($why !== null) {
            return array_map(static fn (array $one): Fact => new Fact('whatif.'.$one['key'], 'whatif', $why, Standing::UNKNOWN, self::SIMULATED_NEEDS, Fact::markOf('waits'), more: ['waits' => true]), $with);
        }

        $baseline = $this->whatIf->baseline(MetricContext::from($this->companies, $days, $books->currency));
        $kept = static fn (array $metrics): array => array_map(static fn (Metric $one): array => $one->toKept(), $metrics);

        return array_map(function (array $one) use ($baseline, $kept, $days): Fact {
            $told = $this->whatIf->under($baseline, array_map(static fn (array $lever): Assumption => Assumption::of($lever['lever'], (string) $lever['percent']), $one['levers']));
            $change = $told['impact']['net_profit']['change'];

            return new Fact(
                'whatif.'.$one['key'], 'whatif', Said::of('strategy_board.facts.whatif', ['option' => $one['name']]), $change->isAvailable() ? Standing::ESTIMATED : Standing::UNKNOWN, self::SIMULATED_NEEDS,
                Fact::markOf($kept($baseline), $one['levers']), $change, $days->startDate(), $days->endDate(), $days->endDate(),
                more: ['currency' => $change->money()?->currency, 'levers' => $one['levers'], 'now' => $baseline['net_profit'], 'then' => $told['scenario']['net_profit'], 'change' => $change->decimal()],
            );
        }, $with);
    }

    /**
     * @param  list<string>  $countries
     * @return list<Fact>
     */
    private function law(Knowledge $who, array $countries): array
    {
        return array_map(function (string $country) use ($who): Fact {
            $standing = $this->law->standing($who->company, $country);
            $isSaid = in_array($standing->state, [LegalStanding::CLEAR, LegalStanding::BLOCKED, LegalStanding::PARTLY_KNOWN], true);
            $said = ['blockers' => Said::allToKept($standing->blockers), 'conditions' => Said::allToKept($standing->conditions)];
            $references = array_map(static fn (LegalReference $one): array => $one->jsonSerialize(), $standing->references);

            return new Fact(
                'law.'.$country, 'law', Said::of('strategy_board.facts.law', ['country' => $country, 'standing' => $standing->said()]), $isSaid ? Standing::VERIFIED_INTERNAL : Standing::UNKNOWN, [Permissions::LEGAL_VIEW],
                Fact::markOf($standing->state, $said, array_map(static fn (array $one): array => [$one['type'], $one['id'], $one['version']], $references)),
                on: $standing->asOf, severity: $standing->state === LegalStanding::BLOCKED ? 'high' : null, more: ['country' => $country, 'state' => $standing->state, ...$said, 'references' => $references, 'oldest_on' => $standing->oldestOn],
            );
        }, $countries);
    }

    /** What the writer laid beside the question, and whether any of it has been corrected or is out of date. @return list<Fact> */
    private function evidence(StrategyDecisionVersion $version): array
    {
        $ids = self::evidenceIdsOf($version);
        $stale = $this->evidence->staleUnder($version);

        return StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $version->legal_entity_id)->whereKey($ids)->orderBy('id')->get()
            ->map(static fn (StrategyEvidence $one): Fact => new Fact(
                'evidence.'.$one->id, 'evidence', Said::of(isset($stale[$one->id]) ? 'strategy_board.facts.evidence_'.$stale[$one->id] : 'strategy_board.facts.evidence', ['kind' => Said::of('strategy_core.evidence.kinds.'.$one->kind)]),
                $one->standing, $one->needs, Fact::markOf($one->digest, $stale[$one->id] ?? null), on: $one->observed_at?->toDateString(), evidenceIds: [(int) $one->id], more: ['stale' => $stale[$one->id] ?? null],
            ))->values()->all();
    }

    /** @return list<int> */
    public static function evidenceIdsOf(StrategyDecisionVersion $version): array
    {
        return array_values(array_unique(array_map(intval(...), array_merge(
            [], ...array_map(static fn (array $one): array => $one['evidence_ids'] ?? [], [...$version->options, ...$version->assumptions]),
        ))));
    }

    /**
     * What the writer called it is a claim. It is told as verified or observed only where evidence of that standing
     * is laid beside it and still holds, and otherwise as something somebody of the company said.
     *
     * @return list<Fact>
     */
    private function assumptions(StrategyDecisionVersion $version): array
    {
        return array_map(function (array $one) use ($version): Fact {
            $held = $this->standingOf($version, $one['evidence_ids'] ?? []);
            $isBacked = match ($one['basis']) {
                'verified' => in_array(Standing::VERIFIED_INTERNAL, $held, true),
                'observed' => array_intersect([Standing::VERIFIED_INTERNAL, Standing::OBSERVED_PUBLIC], $held) !== [],
                'quoted' => $held !== [],
                default => false,
            };

            return new Fact(
                'assumption.'.$one['key'], 'assumptions', Said::of('strategy_board.facts.assumption', ['words' => $one['text']]),
                match (true) {
                    $one['basis'] === 'assumed' => Standing::ESTIMATED,
                    $isBacked && $one['basis'] === 'verified' => Standing::VERIFIED_INTERNAL,
                    $isBacked && $one['basis'] === 'observed' => Standing::OBSERVED_PUBLIC,
                    default => Standing::OWNER_STATED,
                }, [], Fact::markOf($one), evidenceIds: $one['evidence_ids'] ?? [], more: ['basis' => $one['basis'], 'source' => $one['source'] ?? null, 'is_backed' => $isBacked],
            );
        }, $version->assumptions);
    }

    /**
     * @param  list<int>  $ids
     * @return list<string> how sure each of these is that is there and still holds
     */
    private function standingOf(StrategyDecisionVersion $version, array $ids): array
    {
        return $ids === [] ? [] : array_values(StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $version->legal_entity_id)
            ->whereKey(array_diff($ids, array_keys($this->evidence->staleUnder($version))))->pluck('standing')->all());
    }

    /** What this company learned from questions of the same kind, where somebody agreed that it is a lesson. @return list<Fact> */
    private static function lessons(Knowledge $who, StrategyDecisionVersion $version): array
    {
        return StrategyLesson::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyLesson::APPROVED)
            ->where('kind', $version->decision()->whateverItNeeds()->value('kind'))->where('decision_id', '!=', $version->decision_id)->orderByDesc('reviewed_at')->limit(10)->get()
            ->map(static fn (StrategyLesson $one): Fact => new Fact(
                'lesson.'.$one->id, 'lessons', Said::of('strategy_board.facts.lesson', ['words' => $one->text]), Standing::OWNER_STATED, $one->needs, Fact::markOf($one->text), on: $one->reviewed_at?->toDateString(),
                link: BoardPages::decision((int) $one->decision_id, (int) $one->legal_entity_id),
            ))->values()->all();
    }

    /** @return list<Fact> */
    private function heard(Knowledge $who, SpeaksInABrief $speaks): array
    {
        $today = $this->clock->today($who->company);
        $part = $speaks->part(new BriefAsk($who, DateRange::of($today->subDays(self::LOOK_BACK_DAYS), $today)));

        return $part === null ? [] : array_map(static fn (BriefFact $one, int $at): Fact => new Fact(
            'part.'.$part->section.'.'.$at, $part->section, $one->said, $one->figure === null || $one->figure->metric->isAvailable() ? Standing::VERIFIED_INTERNAL : Standing::UNKNOWN,
            Packet::together([$one->needs, $one->figure->needs ?? []]), Fact::markOf($one->said->toKept(), $one->figure?->digest()), $one->figure?->metric,
            $one->figure?->days->startDate(), $one->figure?->days->endDate(), $one->on, $one->severity, $one->evidenceIds, $one->link,
        ), $part->facts, array_keys($part->facts));
    }
}
