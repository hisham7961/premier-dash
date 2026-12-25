<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Planner;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Outlook;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Domain\Workforce\Work\Fields;
use App\Domain\Workforce\Work\Method;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use App\Domain\Workforce\Work\Playbook;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Brick\Math\BigDecimal;

/**
 * Makes a plan out of a request: the steps of the playbook it means, who does each, what it costs as far as that is
 * known, what is missing and what it will not do. It writes nothing and begins nothing. The same request, answers and
 * office give the same plan.
 *
 * Beside the answers of {@see Asked}, `$known` takes what somebody wants otherwise: `who` (step => d12), `without`
 * (steps), `add` (steps), `take_instead` (who could where nobody has the role), `chief` (who joins the parts), and `model`,
 * which has one asked now. What that one proposed is kept as `proposed`, so that no later step asks for it again.
 */
final readonly class ChiefPlanner implements Planner
{
    /** Said of every plan, whatever was asked for. */
    private const NEVER = ['contact_outside', 'publish', 'buy', 'pay', 'sign', 'write_odoo'];

    private const RISKS = ['routine' => 0, 'moderate' => 1, 'sensitive' => 2];

    public function __construct(
        private Asked $asked,
        private Playbooks $playbooks,
        private PlanCheck $check,
        private ByAModel $model,
        private Fields $fields,
        private SkillCatalogue $skills,
        private Outlook $outlook,
        private OfficeClock $clock,
    ) {}

    public function for(string $request, ActingFor $acting, array $known = []): PlanDraft
    {
        $team = Team::of($acting);
        $chief = $this->chief($team, $acting->office, $known);
        $wantsAModel = ($known['model'] ?? false) === true;
        $proposed = ['said' => array_diff_key($known['proposed'] ?? [], ['by' => 1]), 'model' => (string) ($known['proposed']['by'] ?? '')];
        $said = $this->asked->read($request, $acting, $known);
        $whyNoModel = null;
        unset($known['model']);

        // A model is asked where the rules found no way, somebody wants one and it is let, and never otherwise.
        if ($said->playbook === null && $said->methods === [] && $said->problems === []) {
            if ($proposed['model'] === '') {
                [$proposed, $whyNoModel] = $wantsAModel ? $this->model->propose($request, $acting, $chief) : [null, null];
            }

            if ($proposed !== null) {
                $said = $this->asked->read($request, $acting, $known, $proposed['said'], $proposed['model']);
                // Only what could be used of it.
                $known['proposed'] = ['by' => $proposed['model']] + array_filter(['playbook' => $said->playbook, 'methods' => $said->methods]) + array_intersect_key($said->inputs, array_filter($said->from, static fn (string $one): bool => $one === 'model'));
            }
        }

        $book = $said->playbook === null ? null : $this->playbooks->get($said->playbook);
        // Another day, `last month` is another month: the plan holds to the days it was made for.
        $period = $said->period ?? (isset($said->from['period']) && $book?->period !== null ? ['range' => $book->period] : null);
        $days = $period === null ? null : $this->days($period, $acting->office);
        $understood = [
            'purpose' => $book === null ? null : self::purpose($book, $said), 'playbook' => $book?->key, 'version' => $book?->version, 'inputs' => $said->inputs, 'from' => $said->from, 'language' => $said->language,
            'period' => $period, 'days' => $days, 'model' => $said->model, 'why_no_model' => $whyNoModel, 'decides' => $book->decides ?? 'none', 'kind' => $book?->kind,
            'result' => $book?->result, 'outside' => $said->outside, 'priority' => $said->priority, 'due_on' => $said->dueOn,
            // What somebody said beside the request, so that another version begins from it.
            'known' => $known,
        ];
        $by = $said->model !== null ? 'model' : ($book === null ? 'rules' : 'playbook');
        $empty = new PlanDraft([], $said->questions, $said->problems, $by, $understood, willNot: array_values(array_unique([...$said->outside, ...self::NEVER])), chief: $chief === null ? null : (int) $chief->id);

        if ($said->questions !== [] || $said->problems !== []) {
            return $empty;
        }

        $steps = $book === null ? $this->single($said->methods) : $book->steps;
        $steps = $this->changed($steps, $known);

        $children = (int) min(array_filter([config('premier.workforce.ceilings.children'), $chief?->version->terms['limits']['children'] ?? null], is_numeric(...)));

        if (($wrong = $this->check->problems($steps)) !== [] || count($steps) > $children) {
            return $empty->with(['problems' => $wrong !== [] ? $wrong : ['plan_has_too_many_steps']]);
        }

        $understood['decides'] = self::decides($understood['decides'], $steps);

        // A person hands the parts out where the Chief of Staff may not, and gives none of them back to whoever joins them.
        $but = $chief === null || $team->handsOn($chief) ? null : (int) $chief->id;
        $isNew = array_diff_key(array_flip(array_column($known['add'] ?? [], 'key')), array_flip(array_map(static fn (PlanStep $one): string => $one->key, $book->steps ?? [])));
        $steps = array_map(fn (PlanStep $one): PlanStep => $team->fill(
            $this->told($one, $said, $period, $acting->office), self::employee($known['who'][$one->key] ?? null) ?? $one->deployment, ($known['take_instead'] ?? false) === true, $but,
        ), PlanCheck::inOrder($steps));
        $reviewer = isset($known['reviewer']) ? WhoIsMeant::by((string) $known['reviewer'], $acting->office)?->person : null;
        $steps = array_map(static fn (PlanStep $one): PlanStep => $team->reviewed($one, $reviewer ?? $acting->user, $chief === null || $but !== null), $steps);
        [$question, $steps] = $this->stillMissing($steps, $team, $acting->office, $known);

        return $empty->with([
            'understood' => $understood, 'steps' => $steps, 'by' => $isNew !== [] || ($known['without'] ?? []) !== [] ? 'person' : $by, 'questions' => $question === null ? [] : [$question],
            'problems' => array_keys(array_filter([
                'nobody_joins_the_parts' => $chief === null || ! $team->has((int) $chief->id),
                'nobody_for_a_step_it_needs' => array_any($steps, static fn (PlanStep $one): bool => $one->why !== null && ! $one->mayBeMissing),
                'nobody_for_any_step' => array_all($steps, static fn (PlanStep $one): bool => $one->why !== null),
            ])),
            'missing' => [
                ...($chief === null ? [['step' => 'whole', 'role' => 'chief_of_staff', 'needed' => true, 'why' => Team::NOBODY, 'instead' => $team->couldJoin()]] : []),
                ...array_values(array_map(static fn (PlanStep $one): array => ['step' => $one->key, 'role' => $one->role, 'needed' => ! $one->mayBeMissing, 'why' => $one->why, 'instead' => $one->instead], array_filter($steps, static fn (PlanStep $one): bool => $one->why !== null))),
            ],
            'cost' => $this->cost($steps, $team, $acting->office),
            'limits' => ['steps' => $children, 'at_once' => (int) config('premier.workforce.orders.children_at_once'), 'attempts' => (int) config('premier.workforce.ceilings.attempts'), 'seconds' => (int) config('premier.workforce.ceilings.seconds')],
        ]);
    }

    /** The highest risk of a step, which is that of the whole. @param  list<PlanStep>  $steps */
    public static function risk(array $steps): string
    {
        return array_reduce($steps, static fn (string $most, PlanStep $one): string => self::RISKS[$one->risk] > self::RISKS[$most] ? $one->risk : $most, 'routine');
    }

    /** Who has the last word: whoever the playbook names, or whoever the work of a single step needs, where that is more. @param  list<PlanStep>  $steps */
    private static function decides(string $said, array $steps): string
    {
        $weighs = ['none' => 0, 'person' => 1, 'strategic' => 2, 'legal' => 2];

        return array_reduce($steps, static function (string $most, PlanStep $one) use ($weighs): string {
            $needs = Methods::all()[$one->method ?? '']->decides ?? 'none';

            return $weighs[$needs] > $weighs[$most] ? $needs : $most;
        }, $said);
    }

    private function chief(Team $team, WorkforceOffice $office, array $known): ?WorkforceDeployment
    {
        $chosen = self::employee($known['chief'] ?? null) ?? (($known['take_instead'] ?? false) === true && $team->chief() === null ? $team->couldJoin()[0] ?? null : null);

        return $chosen === null ? $team->chief() : ($team->one($chosen) ?? WorkforceDeployment::query()->where('office_id', $office->id)->find($chosen));
    }

    private static function employee(mixed $said): ?int
    {
        return is_int($said) ? $said : (is_string($said) && preg_match('/^d([1-9]\d{0,14})$/D', $said, $of) === 1 ? (int) $of[1] : null);
    }

    /**
     * One step for each kind of work whose words were in the request, each by whoever it was made for.
     *
     * @param  list<string>  $methods
     * @return list<PlanStep>
     */
    private function single(array $methods): array
    {
        return array_values(array_map(static fn (Method $one): PlanStep => new PlanStep($one->key, $one->names, null, role: $one->roles[0] ?? null, risk: $one->risk, method: $one->key, mayBeMissing: count($methods) > 1), array_intersect_key(Methods::all(), array_flip($methods))));
    }

    /**
     * What somebody wants otherwise. A step that is left out is waited for by nobody, and what stood behind it stands
     * behind what was before it.
     *
     * @param  list<PlanStep>  $steps
     * @return list<PlanStep>
     */
    private function changed(array $steps, array $known): array
    {
        foreach ($known['without'] ?? [] as $gone) {
            $before = array_find($steps, static fn (PlanStep $one): bool => $one->key === $gone)->after ?? [];
            $steps = array_values(array_map(
                static fn (PlanStep $one): PlanStep => in_array($gone, $one->after, true) ? $one->with(['after' => array_values(array_unique([...array_diff($one->after, [$gone]), ...$before]))]) : $one,
                array_filter($steps, static fn (PlanStep $one): bool => $one->key !== $gone),
            ));
        }

        foreach ($known['add'] ?? [] as $one) {
            $method = Methods::all()[$one['method'] ?? ''] ?? null;
            $title = trim((string) ($one['title'] ?? ''));
            $steps[] = new PlanStep(
                (string) ($one['key'] ?? $one['method'] ?? ''), $title === '' ? ($method->names ?? array_fill_keys(['en', 'ar'], (string) ($one['key'] ?? ''))) : ['en' => $title, 'ar' => $title], null, $one['with'] ?? [], $one['after'] ?? [], role: $one['role'] ?? $method->roles[0] ?? null,
                risk: PlanCheck::atLeast($one['risk'] ?? 'routine', $one['method'] ?? null), method: $one['method'] ?? null, mayBeMissing: ($one['may_be_missing'] ?? true) === true,
            );
        }

        return $steps;
    }

    /** A step with what was asked in the places that stand for it, and with its days. */
    private function told(PlanStep $step, Understood $said, ?array $period, WorkforceOffice $office): PlanStep
    {
        $today = $this->clock->today($office);
        $days = $this->days($period, $office);
        $stands = $said->inputs + ['today' => $today->toDateString(), 'from' => $days['from'], 'to' => $days['to']];
        $put = static function (mixed $one) use (&$put, $stands): mixed {
            return match (true) {
                is_array($one) => array_values(array_filter(array_map($put, $one), static fn (mixed $of): bool => $of !== null && $of !== '')) === [] ? null : (array_is_list($one) ? array_values(array_filter(array_map($put, $one), static fn (mixed $of): bool => $of !== null)) : array_map($put, $one)),
                is_string($one) && preg_match('/^\{(\w+)\}$/D', $one, $of) === 1 => $stands[$of[1]] ?? null,
                default => $one,
            };
        };
        $fields = array_filter(array_map($put, $step->input), static fn (mixed $one): bool => $one !== null);

        return $step->with(['input' => array_filter([
            'method' => $step->method, 'skill' => $fields, 'period' => $period === null ? null : $period + $days, 'companies' => $said->inputs['companies'] ?? null, 'question' => $said->inputs['subject'] ?? null,
        ], static fn (mixed $one): bool => $one !== null && $one !== [])]);
    }

    /** @return array{from: string, to: string} the first and the last day of the time it is about */
    private function days(?array $period, WorkforceOffice $office): array
    {
        if (isset($period['from'], $period['to'])) {
            return ['from' => $period['from'], 'to' => $period['to']];
        }

        $days = DateRange::preset($period['range'] ?? 'last_month', $this->clock->today($office));

        return ['from' => $days->start->toDateString(), 'to' => $days->end->toDateString()];
    }

    /**
     * What a kind of work still has to be told, the first of it, so that nobody begins and then stands still. A step
     * the rest can go without is not worth a question: it is left out and says why.
     *
     * @param  list<PlanStep>  $steps
     * @return array{0: array<string, mixed>|null, 1: list<PlanStep>}
     */
    private function stillMissing(array $steps, Team $team, WorkforceOffice $office, array $known): array
    {
        $question = null;

        foreach ($steps as $at => $step) {
            $method = $team->method($step);
            $said = $known['fields'][$step->key] ?? [];
            $steps[$at] = $step = $said === [] ? $step : $step->with(['input' => ['skill' => $said + ($step->input['skill'] ?? [])] + $step->input]);

            if ($step->why !== null || $method === null || ($missing = $this->fields->missing($method, new WorkforceOrder(['input' => $step->input, 'office_id' => $office->id]), [], $office)) === []) {
                continue;
            }

            if ($step->mayBeMissing) {
                $steps[$at] = $step->with(['deployment' => null, 'why' => 'has_to_be_told_more', 'instead' => []]);
            } else {
                $question ??= ['key' => 'fields', 'step' => $step->key, 'field' => $missing[0]['name'], 'words' => self::both('asks.field', static fn (string $in): array => ['field' => $missing[0]['label'][$in], 'step' => $step->title[$in]]),
                    'type' => $missing[0]['type'], 'choices' => $missing[0]['choices'], 'more' => false];
            }
        }

        return [$question, $steps];
    }

    /**
     * What it will probably cost: nothing where only engines work, an amount where this office paid for the same skills
     * often enough, and otherwise not known.
     *
     * @param  list<PlanStep>  $steps
     * @return array{state: string, amount: string|null, currency: string|null, why: string|null}
     */
    private function cost(array $steps, Team $team, WorkforceOffice $office): array
    {
        [$all, $currency] = [BigDecimal::zero(), null];

        foreach ($steps as $step) {
            foreach ($step->deployment === null ? [] : ($team->method($step)?->steps ?? []) as $one) {
                if ($this->skills->get($one->skill)?->definition()->cost === 'none') {
                    continue;
                }

                $usual = $this->outlook->ofASkill($office, $one->skill);

                if ($usual['usual'] === null || ($currency !== null && $currency !== $usual['currency'])) {
                    return ['state' => 'unknown', 'amount' => null, 'currency' => null, 'why' => $usual['why'] ?? 'not_the_same_currency'];
                }

                [$all, $currency] = [$all->plus($usual['usual']), $usual['currency']];
            }
        }

        return $currency === null ? ['state' => 'nothing', 'amount' => null, 'currency' => null, 'why' => null] : ['state' => 'expected', 'amount' => (string) $all, 'currency' => $currency, 'why' => null];
    }

    /** @return array{en: string, ar: string} */
    private static function purpose(Playbook $book, Understood $said): array
    {
        $about = array_filter([$said->inputs['subject'] ?? null]);

        return ['en' => implode(': ', [$book->names['en'], ...$about]), 'ar' => implode(': ', [$book->names['ar'], ...$about])];
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $key, \Closure $with): array
    {
        return ['en' => (string) __('workforce_chief.'.$key, $with('en'), 'en'), 'ar' => (string) __('workforce_chief.'.$key, $with('ar'), 'ar')];
    }
}
