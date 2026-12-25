<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Support\CanonicalJson;

/**
 * What a version says an employee may do and how, read into types. What was never said has the narrowest meaning:
 * no skill, no permission, no budget, the first level. A limit is never above the ceiling of the installation as it
 * is today, whatever was allowed when the version was written.
 *
 * It is what was agreed and no proof of a right: whether something may be done now is asked of `Capabilities`.
 * {@see TermsCheck} writes them, and nothing gets into a version past it.
 */
final readonly class Terms
{
    /** From this level on an employee may begin work of its own. */
    public const BEGINS_FROM = 3;

    /** @var list<string> */
    public const LANGUAGES = ['ar', 'en', 'both'];

    /** @var list<string> */
    public const TONES = ['formal', 'plain', 'brief', 'warm'];

    /** What it may draw on, beside what its skills read by themselves. @var list<string> */
    public const SOURCES = ['figures', 'records', 'documents', 'profile', 'knowledge', 'public'];

    /** What it may begin by itself from the third level on. @var list<string> */
    public const MAY_BEGIN = ['open_task', 'ask_colleague', 'send_message', 'notify', 'make_report', 'propose_decision', 'propose_strategy', 'propose_purchase', 'propose_staff', 'plan_work', 'open_meeting'];

    /** @var list<string> */
    public const MODELS = ['none', 'thrifty', 'balanced', 'careful'];

    /** @var list<string> */
    public const RHYTHMS = ['day', 'workday', 'week', 'month', 'quarter'];

    /** @var list<string> */
    public const RESULTS = ['report', 'brief', 'figures', 'finding', 'draft', 'proposal', 'task', 'notice'];

    /** Beside the number of a person of the office. @var list<string> */
    public const RECIPIENTS = ['asker', 'manager', 'responsible', 'reviewer'];

    /** From the least to the most. @var list<string> */
    public const REVIEWS = ['checks', 'reviewer', 'person', 'qualified'];

    /** @var list<string> */
    public const LIMITS = ['at_once', 'depth', 'children', 'attempts', 'seconds', 'pages', 'tokens'];

    /** Every word of a version, with what it means where nothing was said. */
    public const UNSAID = [
        'duties' => [], 'goals' => [], 'instructions' => null, 'language' => 'ar', 'tone' => 'plain', 'skills' => [], 'permissions' => [], 'sources' => self::SOURCES,
        'level' => 1, 'may_begin' => [],
        'limits' => ['at_once' => 1, 'depth' => null, 'children' => null, 'attempts' => null, 'seconds' => null, 'pages' => null, 'tokens' => null],
        'budget' => ['run' => null, 'day' => null, 'month' => null, 'currency' => null],
        'model' => ['policy' => 'balanced', 'allowed' => []],
        'schedules' => [], 'triggers' => [], 'results' => [],
        'review' => ['routine' => 'checks', 'moderate' => 'reviewer', 'sensitive' => 'person'],
        'escalate_to' => 'manager', 'training' => ['curriculum' => null, 'required' => []], 'activities' => [], 'brands' => [],
    ];

    /**
     * @param  list<array{en: string|null, ar: string|null}>  $duties
     * @param  list<array{en: string|null, ar: string|null, measure: string|null, target: string|null}>  $goals
     * @param  array<string, int|null>  $skills  version by key; null until it is handed in for its tests
     * @param  list<string>  $permissions  the ceiling
     * @param  list<string>  $sources
     * @param  list<string>  $mayBegin
     * @param  array<string, int>  $limits
     * @param  array{run: string|null, day: string|null, month: string|null, currency: string|null}  $budget  null: nothing that costs money is done
     * @param  list<string>  $models  the only ones it may use; none named leaves it to the policy
     * @param  list<array{key: string, every: string, at: string, on: int|null, skill: string|null}>  $schedules  on the clock of the company; `on` is the day of the week, from Monday, or of the month
     * @param  list<string>  $triggers
     * @param  list<array{kind: string, to: string|int}>  $results
     * @param  array{routine: string, moderate: string, sensitive: string}  $review
     * @param  array{curriculum: string|null, required: list<string>}  $training
     * @param  list<string>  $activities
     * @param  list<int>  $brands  numbers of `strategy_brands`; none named means all of its companies
     */
    private function __construct(
        public array $duties,
        public array $goals,
        public ?string $instructions,
        public string $language,
        public string $tone,
        public array $skills,
        public array $permissions,
        public array $sources,
        public int $level,
        public array $mayBegin,
        public array $limits,
        public array $budget,
        public string $modelPolicy,
        public array $models,
        public array $schedules,
        public array $triggers,
        public array $results,
        public array $review,
        public string|int $escalateTo,
        public array $training,
        public array $activities,
        public array $brands,
    ) {}

    /** @param  array<string, mixed>  $stored  `terms` of a version */
    public static function read(array $stored): self
    {
        $said = self::whole($stored);
        $most = self::ceilings();

        return new self(
            duties: $said['duties'], goals: $said['goals'], instructions: $said['instructions'], language: $said['language'], tone: $said['tone'],
            skills: array_column($said['skills'], 'version', 'key'), permissions: $said['permissions'], sources: $said['sources'],
            level: $said['level'], mayBegin: $said['level'] >= self::BEGINS_FROM ? $said['may_begin'] : [],
            limits: array_combine(self::LIMITS, array_map(static fn (string $one): int => min($said['limits'][$one] ?? $most[$one], $most[$one]), self::LIMITS)),
            budget: $said['budget'], modelPolicy: $said['model']['policy'], models: $said['model']['allowed'],
            schedules: $said['schedules'], triggers: $said['triggers'], results: $said['results'], review: $said['review'],
            escalateTo: $said['escalate_to'], training: $said['training'], activities: $said['activities'], brands: $said['brands'],
        );
    }

    /**
     * What was said, with the narrowest meaning of what was not.
     *
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    public static function whole(array $said): array
    {
        $whole = array_replace(self::UNSAID, array_intersect_key($said, self::UNSAID));

        foreach (['limits', 'budget', 'model', 'review', 'training'] as $part) {
            $whole[$part] = array_replace(self::UNSAID[$part], is_array($whole[$part]) ? array_intersect_key($whole[$part], self::UNSAID[$part]) : []);
        }

        return $whole;
    }

    /** @return array<string, int> the most a version may allow, today */
    public static function ceilings(): array
    {
        return array_map(intval(...), (array) config('premier.workforce.ceilings'));
    }

    /**
     * What is different from another version, and which of it has to be tested and approved anew: whatever lets an
     * employee do more, see more, cost more, be looked at less, know less than was required, or be told something
     * else than before: in instructions, as a duty or a goal, when to begin and to whom to bring what it made. In
     * which language and tone it speaks is neither. A word that is not decided here has to be tested.
     *
     * @param  array<string, mixed>  $before  `terms` of the other version
     * @param  array<string, mixed>  $after
     * @return array{changed: list<string>, material: list<string>}
     */
    public static function between(array $before, array $after): array
    {
        [$before, $after] = [self::whole($before), self::whole($after)];
        // The database keeps the words of a record in an order of its own.
        $same = static fn (mixed $said): string => CanonicalJson::encode(['said' => $said]);
        $changed = array_values(array_filter(array_keys(self::UNSAID), static fn (string $key): bool => $same($before[$key]) !== $same($after[$key])));
        $more = static fn (array $one, array $other): bool => array_diff(array_map($same, $other), array_map($same, $one)) !== [];

        return ['changed' => $changed, 'material' => array_values(array_filter($changed, static fn (string $key): bool => match ($key) {
            'skills', 'permissions', 'sources', 'may_begin', 'triggers', 'duties', 'goals', 'schedules', 'results' => $more($before[$key], $after[$key]),
            'level' => $after['level'] > $before['level'],
            // No limit named is the ceiling of the installation, and no budget named is no money at all.
            'limits' => array_any(self::LIMITS, static fn (string $one): bool => ($after['limits'][$one] ?? PHP_INT_MAX) > ($before['limits'][$one] ?? PHP_INT_MAX)),
            'review' => array_any(array_keys($after['review']), static fn (string $one): bool => array_search($after['review'][$one], self::REVIEWS, true) < array_search($before['review'][$one], self::REVIEWS, true)),
            'training' => $before['training']['curriculum'] !== $after['training']['curriculum'] || $more($after['training']['required'], $before['training']['required']),
            'language', 'tone' => false,
            default => true,
        }))];
    }
}
