<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Guard\ChangeOfAGuardian;
use App\Domain\Strategy\Guard\Connected;
use App\Domain\Strategy\Guard\CostOfAWay;
use App\Domain\Strategy\Guard\Due;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\GuardWords;
use App\Domain\Strategy\Guard\InPart;
use App\Domain\Strategy\Guard\LastSeen;
use App\Domain\Strategy\Guard\Questions;
use App\Domain\Strategy\Guard\Watching;
use App\Domain\Strategy\Planning\PlanLinks;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyFinding;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyGuardianVersion;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyIncidentStep;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;

/** The guardians and what they found, in the shape the web and the phone read. */
final class GuardAnswer
{
    /** States of a question that tell something of the figures it was asked of. */
    private const ANSWERED = ['found', 'nothing', 'good', 'unavailable'];

    /** @return array<string, mixed> */
    public static function guardian(StrategyGuardian $one, CarbonImmutable $now, ?StrategyGuardRun $last, User $reader, Questions $questions): array
    {
        return [
            'key' => $one->guardian, 'name' => GuardWords::guardian($one->guardian), 'objective' => Said::of("strategy_guard.guardians.{$one->guardian}.objective"),
            'is_connected' => Guardians::isConnected($one->guardian), 'version' => $one->version, 'is_on' => $one->is_on, 'priority' => $one->priority, 'cadence' => $one->cadence,
            'looked_at' => $one->looked_at?->toIso8601String(), 'next_look_at' => Due::next($one, $now)?->toIso8601String(),
            'is_waiting_to_look' => $one->asked_at !== null, 'heard_since' => $one->heard_since?->toIso8601String(), 'is_late' => Due::isLate($one, $now),
            'last_run' => $last === null ? null : self::run($last, false, $reader, $questions),
        ];
    }

    /** @return array<string, mixed> */
    public static function settings(StrategyGuardian $one, Questions $questions): array
    {
        $watching = new Watching($one, $questions);

        return [
            ...Watching::settings($one),
            'questions' => array_values(array_map(static function ($question) use ($one, $questions, $watching): array {
                $detector = $questions->detector($question->key);

                return [
                    'key' => $question->key, 'name' => Said::of("strategy_guard.questions.{$question->key}.name"), 'engine' => $question->engine,
                    'is_asked' => ! in_array($question->key, $one->left_out, true),
                    'set_aside' => ($one->struggles[$question->key]['times'] ?? 0) >= 3,
                    'limits' => array_map(static fn (string $name, string $limit): array => [
                        'key' => $name, 'name' => Said::of('strategy_guard.limits.'.$name), 'value' => $limit, 'usual' => $questions->usual($question->key)[$name],
                        'is_set_here' => isset($one->limits[$question->key][$name]),
                    ], array_keys($limits = $watching->limits($question, $detector?->scales() ?? [])), $limits),
                ];
            }, $questions->of($one->guardian))),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(StrategyGuardianVersion $one): array
    {
        return [
            'version' => $one->version, 'changes' => self::changes($one->changes), 'because' => $one->because, 'by' => $one->changedBy?->name,
            'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id, 'at' => $one->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function proposal(StrategyGuardianProposal $one, User $reader, Questions $questions): array
    {
        // How often a question was wrong tells how often it found something.
        $learned = $one->learned !== null && self::holds($reader, self::needsOf($one->learned, $questions), $one) ? $one->learned : null;

        return [
            'id' => (int) $one->id, 'state' => $one->state, 'state_said' => Said::of('strategy_guard.proposal_states.'.$one->state), 'instead_of' => $one->instead_of, 'settings' => $one->settings, 'changes' => self::changes($one->changes), 'learned' => $learned,
            'because' => $one->because, 'by' => $one->proposedBy?->name, 'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id, 'at' => $one->created_at->toIso8601String(),
        ];
    }

    /**
     * What it asked and what came of that, as far as this reader may see the figures behind an answer. That
     * something was found is an answer too, so it is left out with the number that would tell it.
     *
     * @return array<string, mixed>
     */
    public static function run(StrategyGuardRun $one, bool $whole, User $reader, Questions $questions): array
    {
        $checks = array_map(static fn (array $check): array => ! in_array($check['state'], self::ANSWERED, true) || self::holds($reader, self::needsOf($check, $questions), $one)
            ? $check : [...$check, 'state' => 'withheld', 'count' => null, 'why' => null], $one->checks);
        $states = array_count_values(array_column($checks, 'state'));

        return [
            'id' => (int) $one->id, 'guardian' => $one->guardian, 'state' => $one->state, 'state_said' => Said::of('strategy_guard.runs.'.$one->state),
            'because' => $one->because, 'because_said' => Said::of('strategy_guard.because.'.$one->because), 'heard' => $one->heard, 'guardian_version' => $one->guardian_version,
            'days' => [$one->days_from->toDateString(), $one->days_to->toDateString()], 'ahead_to' => $one->ahead_to->toDateString(), 'data_as_of' => $one->data_as_of?->toIso8601String(),
            'counts' => (object) (isset($states['withheld']) ? $states : $one->counts), 'started_at' => $one->started_at->toIso8601String(), 'finished_at' => $one->finished_at?->toIso8601String(),
            ...(! $whole ? [] : [
                'sources' => self::sources($one->coverage),
                'checks' => array_map(static fn (array $check): array => [
                    'question' => $check['question'], 'name' => $check['question'] === null ? null : Said::of("strategy_guard.questions.{$check['question']}.name"),
                    'state' => $check['state'], 'state_said' => Said::of('strategy_guard.checks.'.$check['state']), 'count' => $check['count'], 'why' => self::why($check['why'] ?? null),
                ], $checks),
            ]),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return list<array<string, mixed>>
     */
    public static function sources(array $sources): array
    {
        return array_map(static fn (array $one): array => [
            ...$one, 'name' => Said::of('strategy_guard.sources.'.$one['source']), 'state_said' => Said::of('strategy_guard.standing.'.$one['state']),
        ], $sources);
    }

    /** @return array<string, mixed> */
    public static function incident(StrategyIncident $one): array
    {
        return [
            'id' => (int) $one->id, 'guardian' => $one->guardian, 'guardian_name' => GuardWords::guardian($one->guardian), 'cause' => $one->cause, 'cause_name' => Said::of('strategy_guard.causes.'.$one->cause),
            'title' => self::two($one->titled), 'said' => self::two(LastSeen::forReaders((int) $one->legal_entity_id)->said($one)), 'state' => $one->state, 'state_said' => Said::of('strategy_guard.states.'.$one->state),
            'severity' => $one->severity, 'severity_said' => Said::of('strategy_guard.severity.'.$one->severity), 'urgency' => $one->urgency, 'urgency_said' => Said::of('strategy_guard.urgency.'.$one->urgency),
            'direction' => $one->direction, 'confidence' => Confidence::fromKept($one->confidence), 'on' => $one->on_day->toDateString(), 'data_as_of' => $one->data_as_of?->toIso8601String(),
            'opened_at' => $one->opened_at->toIso8601String(), 'last_seen_at' => $one->last_seen_at->toIso8601String(), 'seen_times' => $one->seen_times, 'reopened_times' => $one->reopened_times,
            'quiet_until' => $one->quiet_until?->toDateString(), 'escalated_at' => $one->escalated_at?->toIso8601String(),
            'holder' => $one->holder === null ? null : ['id' => (int) $one->holder->id, 'name' => $one->holder->name], 'book' => $one->impact['book'] ?? null,
            'verdict' => $one->verdict, 'verdict_said' => $one->verdict === null ? null : GuardWords::verdict($one->verdict),
        ];
    }

    /** @return array<string, mixed> with everything on it that this reader may see */
    public static function wholeIncident(StrategyIncident $one, User $reader): array
    {
        [$ways, $order] = app(CostOfAWay::class)->ordered($one->remedies()->with(['holder', 'askedBy', 'costBy'])->orderBy('rank')->get(), $reader);
        $links = app(PlanLinks::class);
        $clues = array_values(array_filter($one->diagnosis, static fn (array $clue): bool => self::holds($reader, $clue['needs'], $one)));

        return [
            ...self::incident($one),
            'objective' => $one->objective === null ? null : Said::fromKept($one->objective),
            'about' => ['of' => $one->impact['of'] ?? null, 'key' => $one->impact['key'] ?? null, 'book' => $one->impact['book'] ?? null, 'figures' => (object) ($one->impact['figures'] ?? [])],
            'missing' => array_map(self::two(...), $one->missing),
            'also_seen_by' => self::alsoSeenBy($one, $reader), 'parts_withheld' => max(0, count($one->parts ?? []) - 1 - count(InPart::besides($one, $reader))),
            'closes' => Said::of('strategy_guard.closes.'.(count($one->parts ?? []) > 1 ? 'shared' : 'alone')),
            'diagnosis' => ['note' => Said::of('strategy_guard.not_a_cause'), 'withheld' => count($one->diagnosis) - count($clues), 'clues' => array_map(self::clue(...), $clues)],
            'findings' => $one->findings()->orderByDesc('id')->limit(20)->get()->map(self::finding(...))->values()->all(),
            'connected' => array_map(static fn (array $other): array => [
                'id' => (int) $other['incident']->id, 'title' => self::two($other['incident']->titled), 'severity' => $other['incident']->severity, 'how' => $other['how'],
            ], Connected::with($one)),
            'remedies' => $ways->map(static fn (StrategyRemedy $remedy): array => self::remedy($remedy, $reader))->all(),
            // What the order of the ways rests on where somebody wrote down what one costs.
            'remedies_order' => $order,
            'plans' => $links->of($one), 'plans_withheld' => $links->withheld($one),
            'history' => $one->steps()->with('person')->orderByDesc('id')->limit(100)->get()->map(static fn (StrategyIncidentStep $step): array => [
                'step' => $step->step, 'said' => Said::fromKept($step->said), 'note' => $step->note, 'by' => $step->person?->name, 'at' => $step->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * How the figure behind an incident went, month after month.
     *
     * @param  array{metric: string, of_all: bool, points: list<Figure>}|null  $course
     * @return array<string, mixed>|null
     */
    public static function course(?array $course): ?array
    {
        return $course === null ? null : [
            'metric' => $course['metric'], 'kind' => self::kind($course['metric']), ...self::metricName($course['metric']), 'of_all' => $course['of_all'],
            'points' => array_map(static fn (Figure $one): array => [
                'days' => [$one->days->startDate(), $one->days->endDate()], 'metric' => $one->metric,
                'is_whole' => $one->days->endDate() === CarbonImmutable::parse($one->days->startDate())->endOfMonth()->toDateString(),
            ], $course['points']),
        ];
    }

    /** @return array<string, mixed> */
    public static function remedy(StrategyRemedy $one, User $reader): array
    {
        $simulated = $one->simulated === [] ? null : $one->simulated;
        $maySee = $simulated !== null && self::holds($reader, $simulated['needs'], $one);

        return [
            'id' => (int) $one->id, 'incident_id' => (int) $one->incident_id, 'way' => $one->way, 'name' => Said::fromKept($one->titled), 'what' => Said::fromKept($one->told), 'expected' => Said::fromKept($one->expected),
            'state' => $one->state, 'state_said' => Said::of('strategy_guard.remedy_states.'.$one->state), 'weight' => $one->weight, 'weight_said' => Said::of('strategy_guard.weights.'.$one->weight),
            'needs_approval' => $one->weight === StrategyRemedy::MATERIAL, 'risk' => $one->risk, 'effort' => $one->effort, 'role' => $one->role, 'role_said' => Said::of('strategy_guard.roles.'.$one->role), 'rank' => $one->rank,
            'assumptions' => array_map(static fn (array $given): array => $given + ['name' => Said::of('strategy_guard.levers.'.$given['lever'])], $one->assumptions),
            // Nothing here knows what it costs. It is there where somebody wrote it down, as their word, and else it is not said at all.
            'cost' => app(CostOfAWay::class)->told($one, $reader), 'may_say_cost' => CostOfAWay::isOpen($one),
            'simulated' => $maySee ? ['days' => $simulated['days'], 'lines' => array_map(static fn (array $line): array => [
                'figure' => $line['figure'], 'now' => Metric::fromKept($line['now']), 'then' => Metric::fromKept($line['then']), 'change' => Metric::fromKept($line['change']),
            ], $simulated['lines'])] : null,
            'simulated_withheld' => $simulated !== null && ! $maySee,
            'measure' => $one->measure === null ? null : ['metric' => $one->measure, 'kind' => self::kind($one->measure), ...self::metricName($one->measure), 'better' => $one->better, 'days' => $one->measure_days, 'expected_change' => $one->expected_change === null ? null : Watching::plain((string) $one->expected_change)],
            'because' => $one->because, 'holder' => $one->holder === null ? null : ['id' => (int) $one->holder->id, 'name' => $one->holder->name], 'asked_by' => $one->askedBy?->name,
            'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id, 'task_id' => $one->task_id === null ? null : (int) $one->task_id,
            'due_on' => $one->due_on?->toDateString(), 'is_late' => $one->state === StrategyRemedy::UNDERWAY && $one->due_on !== null && self::hasGone($one),
            'started_on' => $one->started_on?->toDateString(), 'done_on' => $one->done_on?->toDateString(), 'done_note' => $one->done_note, 'measure_on' => $one->measure_on?->toDateString(),
            'waits_for' => $one->waits === null ? null : Said::fromKept($one->waits),
            'result' => $one->outcome === null ? null : [
                'outcome' => $one->outcome, 'outcome_said' => GuardWords::outcome($one->outcome), 'before' => Metric::fromKept($one->before), 'after' => Metric::fromKept($one->after),
                'change' => $one->change['by'] ?? null, 'in_points' => $one->change['in_points'] ?? false, 'measured_at' => $one->measured_at?->toIso8601String(),
                'beside' => array_values(array_map(static fn (array $other): array => ['kind' => $other['kind'], 'incident_id' => $other['id'], 'title' => self::two($other['titled']), 'on' => $other['on']],
                    array_filter($one->beside, static fn (array $other): bool => self::holds($reader, $other['needs'], $one)))),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function forecast(StrategyForecast $one): array
    {
        $metric = static fn (?array $kept): ?Metric => $kept === null ? null : Metric::fromKept($kept);

        return [
            'id' => (int) $one->id, 'metric' => $one->metric, 'kind' => self::kind($one->metric), ...self::metricName($one->metric), 'days' => [$one->days_from->toDateString(), $one->days_to->toDateString()], 'made_on' => $one->made_on->toDateString(),
            'expected' => $metric($one->expected), 'low' => $metric($one->low), 'high' => $metric($one->high), 'past' => $metric($one->past),
            'method' => $one->method, 'method_version' => $one->method_version, 'method_label' => ForecastMethod::named($one->method, $one->method_version),
            'months_known' => $one->observations, 'times_checked_before' => $one->folds, 'error_percent' => $one->error_percent === null ? null : Watching::plain((string) $one->error_percent),
            'state' => $one->state, 'state_said' => Said::of('strategy_guard.forecast_states.'.$one->state), 'actual' => $metric($one->actual), 'off_percent' => $one->off_percent === null ? null : Watching::plain((string) $one->off_percent), 'was_within' => $one->was_within,
            'checked_at' => $one->checked_at?->toIso8601String(), 'waits_for' => $one->waits === null ? null : Said::fromKept($one->waits),
        ];
    }

    /**
     * What is open in the words of one guardian, for whoever may see its figures and not all the others.
     *
     * @param  array{incident: StrategyIncident, guardian: string, part: array<string, mixed>}  $seen
     * @return array<string, mixed>
     */
    public static function inPart(array $seen): array
    {
        return ['id' => (int) $seen['incident']->id, ...self::partOf($seen['incident'], $seen['guardian'], $seen['part'])];
    }

    /**
     * What to begin with: matters that may be one, and why this one of them stands first.
     *
     * @param  list<array{lead: StrategyIncident, with: list<StrategyIncident>, because: string, guardians: int}>  $matters
     * @return list<array<string, mixed>>
     */
    public static function together(array $matters): array
    {
        $short = static fn (StrategyIncident $one): array => ['id' => (int) $one->id, 'title' => self::two($one->titled), 'severity' => $one->severity];

        return array_map(static fn (array $one): array => [
            ...$short($one['lead']), 'because' => $one['because'], 'because_said' => Said::of('strategy_guard.begin.'.$one['because']), 'guardians' => $one['guardians'],
            'with' => array_map($short, $one['with']),
        ], $matters);
    }

    /** @return list<array<string, mixed>> */
    private static function alsoSeenBy(StrategyIncident $one, User $reader): array
    {
        $parts = InPart::besides($one, $reader);

        return array_map(static fn (string $guardian, array $part): array => self::partOf($one, $guardian, $part), array_keys($parts), array_values($parts));
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private static function partOf(StrategyIncident $one, string $guardian, array $part): array
    {
        return [
            'guardian' => $guardian, 'guardian_name' => GuardWords::guardian($guardian), 'title' => self::two($part['titled']), 'said' => self::two(LastSeen::forReaders((int) $one->legal_entity_id)->partSaid($one, $guardian)),
            'severity' => $part['severity'], 'severity_said' => Said::of('strategy_guard.severity.'.$part['severity']), 'at' => $part['at'],
        ];
    }

    /** @return array<string, mixed> */
    private static function finding(StrategyFinding $one): array
    {
        return [
            'id' => (int) $one->id, 'question' => $one->detector, 'question_name' => Said::of("strategy_guard.questions.{$one->detector}.name"), 'engine' => $one->engine, 'severity' => $one->severity, 'direction' => $one->direction,
            'title' => self::two($one->titled), 'said' => self::two($one->told), 'method' => self::two($one->method),
            'look_at' => $one->look_at === null ? null : ['said' => $one->look_at['said'] === null ? null : self::two($one->look_at['said']), 'where' => $one->look_at['where']],
            'figures' => (object) $one->figures, 'limits' => (object) $one->limits, 'limitations' => array_map(self::two(...), $one->limitations),
            'days' => [$one->days_from->toDateString(), $one->days_to->toDateString()], 'data_as_of' => $one->data_as_of?->toIso8601String(), 'run_id' => (int) $one->run_id, 'at' => $one->created_at->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $clue
     * @return array<string, mixed>
     */
    private static function clue(array $clue): array
    {
        // One that is no figure is told in a sentence, and there is nothing to lay beside the days before.
        if ($clue['metric'] === null) {
            return [...array_diff_key($clue, ['needs' => true, 'metric' => true]), 'is_sentence' => true, 'kind' => null, 'name' => Said::of("strategy_guard.besides.{$clue['key']}"), 'role_said' => Said::of('strategy_guard.clues.'.$clue['role']), 'said' => Said::fromKept($clue['said'])];
        }

        $line = match ($clue['role']) {
            'supports', 'alternative' => 'for',
            'contradicts' => 'against',
            default => null,
        };

        return [
            'key' => $clue['key'], 'is_sentence' => false, 'kind' => self::kind($clue['metric']), 'name' => Said::of("strategy_guard.why.{$clue['key']}.name"), 'role' => $clue['role'], 'role_said' => Said::of('strategy_guard.clues.'.$clue['role']),
            'said' => $line === null ? null : Said::of("strategy_guard.why.{$clue['key']}.{$line}"), 'now' => Metric::fromKept($clue['now']), 'before' => Metric::fromKept($clue['before']),
            'change' => $clue['change'], 'in_points' => $clue['in_points'], 'days' => $clue['days'], 'days_before' => $clue['days_before'],
        ];
    }

    /**
     * @param  list<array{setting: string, was: mixed, now: mixed}>  $changes
     * @return list<array<string, mixed>>
     */
    private static function changes(array $changes): array
    {
        return array_map(static fn (array $one): array => $one + ['text' => ChangeOfAGuardian::inWords($one, 'en'), 'text_ar' => ChangeOfAGuardian::inWords($one, 'ar')], $changes);
    }

    /** What sort of figure it is. Without it a share is drawn as a count. */
    public static function kind(string $metric): ?string
    {
        return MetricRegistry::has($metric) ? MetricRegistry::get($metric)->valueType : null;
    }

    /** @return array{name: string, name_ar: string} */
    public static function metricName(string $metric): array
    {
        $known = MetricRegistry::get($metric);

        return ['name' => $known->label, 'name_ar' => $known->labelAr];
    }

    /**
     * @param  array<string, mixed>|null  $why  a sentence of the center, or what a detector said of itself
     * @return array{text: string, text_ar: string}|null
     */
    private static function why(?array $why): ?array
    {
        return match (true) {
            $why === null => null,
            isset($why['key']) => ['text' => Said::fromKept($why)->in('en'), 'text_ar' => Said::fromKept($why)->in('ar')],
            default => self::two($why),
        };
    }

    /**
     * @param  array<string, string>  $words
     * @return array{text: string, text_ar: string}
     */
    private static function two(array $words): array
    {
        return ['text' => Said::daysInWords($words['en'] ?? '', 'en'), 'text_ar' => Said::daysInWords($words['ar'] ?? $words['en'] ?? '', 'ar')];
    }

    /**
     * @param  array<string, mixed>  $about  an answer or a judgement of one question
     * @return list<string>
     */
    private static function needsOf(array $about, Questions $questions): array
    {
        $question = $questions->get((string) ($about['question'] ?? ''));

        return $about['needs'] ?? ($question === null ? [] : $questions->needs($question));
    }

    /** Whether its day is over where the company is, and not where the server stands. */
    private static function hasGone(StrategyRemedy $one): bool
    {
        return $one->due_on->toDateString() < app(EntityClock::class)->today(LegalEntity::query()->findOrFail($one->legal_entity_id))->toDateString();
    }

    /** @param  list<string>  $needs */
    private static function holds(User $reader, array $needs, StrategyIncident|StrategyRemedy|StrategyGuardRun|StrategyGuardianProposal $of): bool
    {
        foreach ($needs as $permission) {
            if (! CompanyAuthority::holdsForEntity($reader, $permission, (int) $of->legal_entity_id)) {
                return false;
            }
        }

        return true;
    }
}
