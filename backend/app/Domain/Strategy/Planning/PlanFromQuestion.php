<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Goals\GoalForecast;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Money\Money;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Gap;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Makes a draft of a wish such as "twice the subscriptions in a year", one step after the other: who we are, where
 * we stand, what we can carry, who else is there, what may come anyway, what the law says, and the work. Every step
 * says what it found or what is missing. What is wanted stays a target, and what may come stands beside it.
 */
final readonly class PlanFromQuestion
{
    public const STEPS = ['profile', 'base', 'capacity', 'rivals', 'cases', 'law', 'roadmap', 'outcome'];

    public const FOUND = 'found';

    /** Something is there, and not all of it. */
    public const PARTLY = 'partly';

    public const MISSING = 'missing';

    /** It can only be told later. */
    public const LATER = 'later';

    private const MONTHS_READ = 24;

    public function __construct(private CompanyFigures $figures, private GoalForecast $forecast, private ReadsTheLaw $law, private EntityClock $clock, private PlanDesk $desk) {}

    /**
     * @param  array{question: string, language: string, metric: string, over: string, how: string, by: string, until: string, countries?: list<string>, name?: string|null}  $asked
     * @return array{0: StrategyPlanVersion|null, 1: list<string>}
     */
    public function make(Knowledge $who, array $asked, User $by): array
    {
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
        $until = CarbonImmutable::parse($asked['until']);

        if (! in_array($asked['over'], MeasuredBy::spans($asked['metric']), true)) {
            return [null, ['span_does_not_fit']];
        }

        if ($until->isBefore($today->addMonth())) {
            return [null, ['too_little_time']];
        }

        $needs = $this->figures->needs($who->company, [$asked['metric']]);

        if (! Needed::holds($by, $needs, (int) $who->company->id)) {
            return [null, ['figure_not_shown']];
        }

        $span = GoalSpan::endingBy($asked['over'], $asked['over'] === GoalSpan::DAY ? $today : $today->subDay());
        $base = $this->figures->metric($who->company, $asked['metric'], $span);
        $from = $base->metric->isAvailable() ? $base->metric->decimal() : null;
        $target = $asked['how'] === 'value' ? $asked['by'] : ($from === null ? null : GoalProgress::wanted($from, $asked['how'], $asked['by']));
        $currency = $base->metric->money()?->currency;
        $ahead = $this->ahead($who, $asked, $today, $until, $currency);
        $places = $asked['countries'] ?? $this->ourPlaces($who);
        $say = static fn (string $key, array $with = []): string => Said::of('strategy_plans.from_a_question.'.$key, $with)->in($asked['language']);
        $objective = strtolower((string) Str::ulid());
        $theme = strtolower((string) Str::ulid());
        $checks = self::checks($today, $until);

        $steps = [
            $this->profile($who),
            $this->base($asked, $base, $from, $target, $needs),
            $this->capacity($who),
            $this->rivals(),
            $this->cases($ahead, $target, $needs, $asked),
            $this->lawIn($who, $places),
            self::step('roadmap', self::FOUND, [Said::of('strategy_plans.steps.roadmap', ['count' => count($checks)])]),
            self::step('outcome', self::LATER, [Said::of('strategy_plans.steps.outcome')]),
        ];

        return $this->desk->begin($who, [
            'name' => $asked['name'] ?? Str::limit($asked['question'], 180), 'language' => $asked['language'], 'summary' => $asked['question'],
            'starts_on' => $today->toDateString(), 'ends_on' => $until->toDateString(), 'owner_id' => $by->id, 'countries' => $places,
            'themes' => [['key' => $theme, 'name' => MeasuredBy::said($asked['metric'])->in($asked['language']), 'why' => $asked['question'], 'priority' => 1]],
            'objectives' => [[
                'key' => $objective, 'name' => $asked['question'], 'theme_key' => $theme, 'due_on' => $until->toDateString(), 'person_id' => $by->id,
                // Without a base there is nothing to count from, and a target nobody can place is not made up.
                'key_results' => $target === null ? [] : [[
                    'name' => MeasuredBy::said($asked['metric'])->in($asked['language']), 'measure' => 'metric', 'metric' => $asked['metric'], 'over' => $asked['over'], 'target' => $target, 'target_on' => $until->toDateString(),
                    'person_id' => $by->id, 'note' => $say('a_target_is_no_promise'),
                ]],
            ]],
            'assumptions' => $from === null ? [] : [[
                'text' => $say('the_base_holds'), 'basis' => 'verified', 'metric' => $asked['metric'], 'over' => $asked['over'], 'expected' => $from, 'tolerance' => '10',
            ]],
            'initiatives' => $this->work($asked, $objective, $theme, $today, $until, $checks, $from, $target, $places, $who, $say),
        ], $by, question: [...$asked, 'asked_on' => $today->toDateString()], steps: $steps);
    }

    /**
     * What the plan would rest on, without a plan: for a page that shows the steps before anything is kept.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    public static function told(array $steps, User $reader, int $companyId): array
    {
        return array_map(static fn (array $one): array => [
            'key' => $one['key'], 'name' => Said::of('strategy_plans.steps.names.'.$one['key']),
            ...(Needed::holds($reader, $one['needs'] ?? [], $companyId) ? ['state' => $one['state'], 'said' => Said::allFromKept($one['said'])] : ['state' => 'withheld', 'said' => []]),
        ], $steps);
    }

    /** @return array<string, mixed> */
    private function profile(Knowledge $who): array
    {
        $ready = $who->isReadyFor(Purpose::PLANNING);

        return self::step('profile', match ($ready->state) {
            'ready' => self::FOUND,
            'exploratory' => self::PARTLY,
            default => self::MISSING,
        }, [Said::of('strategy_plans.steps.profile_'.$ready->state), ...array_map(static fn (Gap $one): Said => $one->said(), $ready->gaps)]);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  list<string>  $needs
     * @return array<string, mixed>
     */
    private function base(array $asked, Figure $base, ?string $from, ?string $target, array $needs): array
    {
        $figure = MeasuredBy::said($asked['metric']);

        return $from === null
            ? self::step('base', self::MISSING, [Said::of('strategy_plans.steps.base_unknown', ['figure' => $figure, 'why' => $base->metric->explained()]), Said::of('strategy_plans.steps.base_needed')], $needs)
            : self::step('base', self::FOUND, [Said::of('strategy_plans.steps.base', ['figure' => $figure, 'value' => self::written($from, $base->metric), 'from' => InSentence::day($base->days->startDate()), 'to' => InSentence::day($base->days->endDate()), 'target' => self::written((string) $target, $base->metric), 'until' => InSentence::day($asked['until'])])], $needs);
    }

    /** @return array<string, mixed> */
    private function capacity(Knowledge $who): array
    {
        $said = $needs = [];

        foreach ($who->limits() as $one) {
            $text = is_array($one->value) ? ($one->value['text'] ?? (isset($one->value['amount'], $one->value['currency']) ? InSentence::amount($one->value['amount'].' '.$one->value['currency']) : $one->value['level'] ?? null)) : $one->value;

            if (is_string($text) && $text !== '') {
                $said[] = Said::of('strategy_plans.steps.limit', ['text' => $text]);
                $needs = [...$needs, ...$one->needs];
            }
        }

        return $said === [] ? self::step('capacity', self::MISSING, [Said::of('strategy_plans.steps.capacity_unknown')]) : self::step('capacity', self::PARTLY, [...$said, Said::of('strategy_plans.steps.capacity_to_check')], array_values(array_unique($needs)));
    }

    /** @return array<string, mixed> */
    private function rivals(): array
    {
        $rivals = StrategyParty::query()->where('state', StrategyParty::CONFIRMED)->whereHas('roles', static fn ($roles) => $roles->where('role', PartyRole::COMPETITOR))->orderBy('name')->get();

        return $rivals->isEmpty() ? self::step('rivals', self::MISSING, [Said::of('strategy_plans.steps.rivals_unknown')])
            : self::step('rivals', self::FOUND, [Said::of('strategy_plans.steps.rivals', ['count' => $rivals->count(), 'names' => $rivals->take(8)->pluck('name')->implode(', ')])], array_values(array_unique(array_merge(...$rivals->pluck('needs')->all()))));
    }

    /**
     * @param  list<string>  $needs
     * @param  array<string, mixed>  $asked
     * @return array<string, mixed>
     */
    private function cases(Metric $ahead, ?string $target, array $needs, array $asked): array
    {
        $needs = array_values(array_unique([...$needs, Permissions::DASHBOARD_VIEW_FORECASTS]));

        if (! $ahead->isAvailable()) {
            return self::step('cases', self::MISSING, [Said::of('strategy_plans.steps.cases_unknown', ['why' => $ahead->explained()])], $needs);
        }

        $said = [Said::of('strategy_plans.steps.cases', ['value' => self::written($ahead->decimal(), $ahead), 'until' => InSentence::day($asked['until'])])];

        if (isset($ahead->meta['lower'], $ahead->meta['upper'])) {
            $said[] = Said::of('strategy_plans.steps.cases_between', ['low' => self::written($ahead->meta['lower'], $ahead), 'high' => self::written($ahead->meta['upper'], $ahead)]);
        }

        if ($target !== null) {
            $said[] = Said::of('strategy_plans.steps.cases_and_target', ['target' => self::written($target, $ahead)]);
        }

        return self::step('cases', self::FOUND, $said, $needs);
    }

    /**
     * @param  list<string>  $places
     * @return array<string, mixed>
     */
    private function lawIn(Knowledge $who, array $places): array
    {
        if ($places === []) {
            return self::step('law', self::MISSING, [Said::of('strategy_plans.steps.no_place')]);
        }

        $states = array_combine($places, array_map(fn (string $country): string => $this->law->standing($who->company, $country)->state, $places));

        return self::step('law', array_unique(array_values($states)) === [LegalStanding::CLEAR] ? self::FOUND : (array_intersect($states, [LegalStanding::CLEAR, LegalStanding::PARTLY_KNOWN, LegalStanding::BLOCKED]) === [] ? self::MISSING : self::PARTLY),
            array_map(static fn (string $country, string $state): Said => Said::of('strategy_plans.steps.law', ['country' => PlaceName::of($country), 'standing' => Said::of('strategy_core.law.'.$state)]), array_keys($states), array_values($states)), [Permissions::LEGAL_VIEW]);
    }

    /**
     * The work a goal of this kind begins with. Each line is a question somebody has to settle for this company, with
     * its days; what the answer is, nobody writes before it is known.
     *
     * @param  array<string, mixed>  $asked
     * @param  list<CarbonImmutable>  $checks
     * @param  list<string>  $places
     * @return list<array<string, mixed>>
     */
    private function work(array $asked, string $objective, string $theme, CarbonImmutable $today, CarbonImmutable $until, array $checks, ?string $from, ?string $target, array $places, Knowledge $who, \Closure $say): array
    {
        $selling = array_filter(array_map(static fn (Statement $one): ?string => $one->market, $who->markets('present')));
        $isNewPlace = array_diff($places, $selling) !== [] && $selling !== [];
        $first = $today->addMonthNoOverflow()->min($until);
        $lines = array_values(array_filter(['find_out', MeasuredBy::family($asked['metric']).'_first', MeasuredBy::family($asked['metric']).'_second', $isNewPlace ? 'new_place' : null]));
        $way = $from === null || $target === null ? [] : GoalProgress::evenWay($from, $today, $target, $until, $checks);
        $before = null;
        $work = [];

        foreach ($lines as $at => $line) {
            $key = strtolower((string) Str::ulid());
            $begins = $at === 0 ? $today : $first->addDay()->min($until);
            $work[] = [
                'key' => $key, 'name' => $say('work.'.$line.'.name'), 'what' => $say('work.'.$line.'.what'), 'objective_keys' => [$objective], 'theme_key' => $theme,
                'starts_on' => $begins->toDateString(), 'due_on' => ($at === 0 ? $first : $until)->toDateString(), 'waits_for' => $before === null ? [] : [$before],
                'milestones' => $at !== 1 ? [] : array_map(static fn (CarbonImmutable $day, int $n): array => [
                    'name' => isset($way[$n]) ? $say('look', ['value' => $way[$n]['value']]) : $say('look_again'), 'on' => $day->toDateString(),
                ], $checks, array_keys($checks)),
            ];
            $before ??= $key;
        }

        return $work;
    }

    /** @param  array<string, mixed>  $asked */
    private function ahead(Knowledge $who, array $asked, CarbonImmutable $today, CarbonImmutable $until, ?string $currency): Metric
    {
        $end = GoalSpan::lastWholeMonth($today->subDay());
        $months = array_map(static fn (Figure $of): array => ['on' => $of->days->startDate(), 'value' => $of->metric->decimal()],
            $this->figures->series($who->company, $asked['metric'], 'month', DateRange::of($end->startOfMonth()->subMonthsNoOverflow(self::MONTHS_READ - 1)->toDateString(), $end->toDateString())));

        return $this->forecast->of($months, $asked['over'], $until, $today, MeasuredBy::adds($asked['metric']), $currency);
    }

    /** @return list<string> where the company sells, by its profile */
    private function ourPlaces(Knowledge $who): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (Statement $one): ?string => $one->market, $who->markets('present')))));
    }

    /** @return list<CarbonImmutable> the end of each quarter on the way, and the day itself */
    private static function checks(CarbonImmutable $today, CarbonImmutable $until): array
    {
        $days = [];

        for ($day = $today->endOfQuarter()->startOfDay(); $day->isBefore($until) && count($days) < 12; $day = $day->addDay()->endOfQuarter()->startOfDay()) {
            $day->isAfter($today->addMonth()) && $days[] = $day;
        }

        return [...$days, $until];
    }

    private static function written(string $value, Metric $like): string
    {
        $money = $like->money();

        return InSentence::amount($money === null ? $value : Money::of($value, $money->currency)->toResponseString().' '.$money->currency);
    }

    /**
     * @param  list<Said>  $said
     * @param  list<string>  $needs
     * @return array<string, mixed>
     */
    private static function step(string $key, string $state, array $said, array $needs = []): array
    {
        return ['key' => $key, 'state' => $state, 'said' => Said::allToKept($said), 'needs' => $needs];
    }
}
