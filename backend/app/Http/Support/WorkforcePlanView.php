<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Plans\ChiefPlanner;
use App\Domain\Workforce\Plans\PlanCheck;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use App\Domain\Workforce\Work\Playbook;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceRun;
use Carbon\CarbonImmutable;

/** A plan as a page shows it: what was understood, the steps with who has each, what is missing, what it costs and what it will not do. */
final class WorkforcePlanView
{
    private const WORDS = 'workforce_chief.';

    /**
     * @param  array<string, Playbook>  $all
     * @param  list<string>  $activities  what the companies of the office do, as far as somebody said
     * @return list<array<string, mixed>>
     */
    public static function playbooks(array $all, array $activities): array
    {
        return array_values(array_map(static fn (Playbook $one): array => [
            'key' => $one->key, 'version' => $one->version, ...self::pair('name', $one->names), ...self::pair('purpose', $one->purpose), ...self::pair('result', $one->result),
            'takes' => array_map(static fn (string $key): array => ['key' => $key, 'needed' => $one->takes[$key], ...Words::text(self::WORDS.'asks.'.$key)], array_keys($one->takes)),
            'decides' => ['key' => $one->decides, ...Words::text(self::WORDS.'decides.'.$one->decides)],
            // Null: it fits whatever a company does.
            'fits' => $one->fits === [] || $activities === [] ? null : array_intersect($one->fits, $activities) !== [],
            'steps' => array_map(static fn (PlanStep $step): array => ['key' => $step->key, ...self::pair('title', $step->title), 'role' => self::role($step->role), 'after' => $step->after, 'may_be_missing' => $step->mayBeMissing, 'risk' => $step->risk], $one->steps),
        ], $all));
    }

    /** @return array<string, mixed> one version that is kept, with how it stands */
    public static function version(WorkforcePlan $plan, WorkforceOffice $office): array
    {
        $steps = $plan->steps()->with(['order.deployment'])->get();
        $orders = $steps->pluck('order_id')->filter()->unique()->all();

        return self::head($plan) + self::draft($plan->draft(), $office, $steps->keyBy('key')->all(), [
            'runs' => WorkforceRun::query()->toBase()->whereIn('order_id', $orders)->groupBy('order_id')->selectRaw("order_id, count(began_at) as many, min(began_at) as began, max(ended_at) as ended, bool_or(state <> 'ended') as goes_on")->get()->keyBy('order_id')->all(),
            // Only one that passed, and only where this reader may open what it rests on.
            'results' => WorkforceDeliverable::query()->whereIn('order_id', $orders)->where('state', WorkforceDeliverable::PASSED)->orderBy('number')->pluck('id', 'order_id')->all(),
        ]);
    }

    /** @return array<string, mixed> a line of the versions of a project */
    public static function head(WorkforcePlan $plan): array
    {
        return [
            'number' => $plan->number, 'state' => $plan->state, 'state_text' => Words::text(self::WORDS.'plan_states.'.$plan->state), 'because' => $plan->because, 'by' => Who::person($plan->author),
            'accepted_as' => $plan->accepted_as, 'accepted_by' => Who::person($plan->accepter), 'accepted_at' => $plan->accepted_at?->toIso8601String(), 'approval_id' => $plan->approval_id, 'at' => $plan->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, WorkforcePlanStep>  $done  what each step became, by key
     * @param  array{runs?: array<int, object>, results?: array<int, int>}  $of  the attempts and the result of each piece of work, by its number
     * @return array<string, mixed>
     */
    public static function draft(PlanDraft $draft, WorkforceOffice $office, array $done = [], array $of = []): array
    {
        $numbers = array_filter([$draft->chief, ...array_map(static fn (PlanStep $one): ?int => $one->deployment, $draft->steps), ...array_merge(...array_column($draft->missing, 'instead'))]);
        $staff = WorkforceDeployment::query()->where('office_id', $office->id)->with(['employee', 'department'])->whereKey(array_unique($numbers))->get()->keyBy('id');
        $people = User::query()->whereKey(array_filter(array_map(static fn (PlanStep $one): ?int => $one->reviewer, $draft->steps)))->get()->keyBy('id');
        $who = static fn (?int $one): ?array => Who::employee($one === null ? null : $staff->get($one));
        $said = $draft->understood;
        $longest = PlanCheck::lengths($draft->steps) ?? [];
        $steps = array_column($draft->steps, null, 'key');
        // What a part lacks, by its name and with the way there, for whoever looks at the plan now.
        $ways = static function (array $one) use ($steps, $office): array {
            [$step, $reader] = [$steps[$one['step']] ?? null, app(LegalEntityContext::class)->user()];

            return $step === null || $reader === null ? [] : app(WaysOut::class)->of($one['why'], $office, $reader, null, (int) $reader->id, Methods::all()[$step->method]?->needs() ?? array_filter([$step->skill]));
        };

        return [
            'can_begin' => $draft->canBegin(), 'made_by' => ['key' => $draft->by, ...Words::text(self::WORDS.'made_by.'.$draft->by)], 'chief' => $who($draft->chief),
            'understood' => [
                'purpose' => isset($said['purpose']) ? self::pair('text', $said['purpose']) : null, 'playbook' => $said['playbook'] ?? null, 'version' => $said['version'] ?? null, 'language' => $said['language'] ?? null, 'period' => $said['period'] ?? null,
                // The days this version is held to, and where the time is known from.
                'days' => $said['days'] ?? null, 'period_from' => isset($said['from']['period']) ? ['key' => $said['from']['period'], ...Words::text(self::WORDS.'from.'.$said['from']['period'])] : null, 'request' => $said['request'] ?? null,
                'inputs' => self::inputs($said, $office), 'known' => (object) ($said['known'] ?? []), 'outside' => array_map(self::willNot(...), $said['outside'] ?? []),
                'decides' => ['key' => $said['decides'] ?? 'none', ...Words::text(self::WORDS.'decides.'.($said['decides'] ?? 'none'))],
                'model' => $said['model'] ?? null, 'why_no_model' => isset($said['why_no_model']) ? ['key' => $said['why_no_model'], ...Words::text(self::WORDS.'model.'.$said['why_no_model'])] : null,
            ],
            'question' => $draft->questions === [] ? null : self::question($draft->questions[0]),
            'problems' => Refusal::sentences($draft->problems, 'workforce_chief'),
            'steps' => array_map(static fn (PlanStep $one): array => [
                'key' => $one->key, ...self::pair('title', $one->title), 'method' => $one->method, 'skill' => $one->skill, 'role' => self::role($one->role), 'who' => $who($one->deployment), 'reviewer' => Who::person($people->get($one->reviewer ?? 0)),
                'after' => $one->after, 'at' => $longest[$one->key] ?? 1, 'risk' => $one->risk, 'risk_text' => Words::text(self::WORDS.'risks.'.$one->risk), 'may_be_missing' => $one->mayBeMissing, 'why_nobody' => $one->why === null ? null : WorkforceOrderView::why($one->why),
                'instead' => array_values(array_filter(array_map($who, $one->instead))), 'became' => isset($done[$one->key]) ? self::became($done[$one->key], $of) : null,
            ], $draft->steps),
            'missing' => array_map(static fn (array $one): array => ['step' => $one['step'], 'role' => self::role($one['role']), 'needed' => $one['needed'], 'why' => WorkforceOrderView::why($one['why']), 'ways' => $ways($one), 'instead' => array_values(array_filter(array_map($who, $one['instead'])))], $draft->missing),
            'risk' => ChiefPlanner::risk($draft->steps), 'cost' => $draft->cost + self::cost($draft->cost), 'limits' => $draft->limits === [] ? null : $draft->limits, 'will_not' => array_map(self::willNot(...), $draft->willNot),
        ];
    }

    /**
     * @param  array{runs?: array<int, object>, results?: array<int, int>}  $of
     * @return array<string, mixed> how far a step is
     */
    private static function became(WorkforcePlanStep $step, array $of): array
    {
        $order = $step->order;
        $runs = $of['runs'][$order?->id] ?? null;
        $result = $of['results'][$order?->id] ?? null;
        $at = static fn (?string $moment): ?string => $moment === null ? null : CarbonImmutable::parse($moment, 'UTC')->toIso8601String();

        return [
            // A piece of work whose records are closed to this reader is there and says nothing of itself.
            'order_id' => $order?->id, 'stage' => $order?->stage->value, 'why' => $order?->stage_reason === null ? null : WorkforceOrderView::why($order->stage_reason),
            'kept_from' => $step->kept_from, 'left_out' => $step->left_out === null ? null : WorkforceOrderView::why($step->left_out), 'left_out_at' => $step->left_out_at?->toIso8601String(), 'to' => $order === null ? null : '/workforce/work/'.$order->id,
            // By the attempts that were made, and nothing where there was none.
            'attempts' => (int) ($runs->many ?? 0), 'began_at' => $at($runs->began ?? null), 'ended_at' => ($runs->goes_on ?? false) ? null : $at($runs->ended ?? null),
            'result' => $result === null ? null : ['id' => (int) $result, 'to' => '/workforce/results/'.$result],
        ];
    }

    /** @return list<array<string, mixed>> what it is about, each with where that is known from */
    private static function inputs(array $said, WorkforceOffice $office): array
    {
        $names = static fn (string $key, mixed $value): array => match ($key) {
            'country', 'countries' => ['en' => implode(', ', array_map(static fn (string $one): string => CountryCodes::names($one)['name'], (array) $value)), 'ar' => implode('، ', array_map(static fn (string $one): string => CountryCodes::names($one)['name_ar'], (array) $value))],
            'companies' => ['en' => implode(', ', array_map(static fn (LegalEntity $one): string => (string) $one->displayName('en'), $all = LegalEntity::query()->whereKey(array_intersect($value, $office->companyIds()))->orderBy('id')->get()->all())), 'ar' => implode('، ', array_map(static fn (LegalEntity $one): string => (string) $one->displayName('ar'), $all))],
            default => ['en' => (string) $value, 'ar' => (string) $value],
        };

        return array_map(static fn (string $key): array => ['key' => $key, 'value' => $said['inputs'][$key], ...self::pair('text', $names($key, $said['inputs'][$key])), 'from' => ['key' => $said['from'][$key], ...Words::text(self::WORDS.'from.'.$said['from'][$key])]], array_keys($said['inputs'] ?? []));
    }

    /** @return array<string, mixed> */
    private static function question(array $one): array
    {
        return [
            'key' => $one['key'], 'step' => $one['step'] ?? null, 'field' => $one['field'] ?? null, ...self::pair('text', $one['words']), 'type' => $one['type'] ?? 'text', 'more' => $one['more'] ?? false,
            'choices' => isset($one['choices']) ? array_map(static fn (array $choice): array => ['value' => $choice['value'], ...self::pair('label', $choice['label'])], $one['choices']) : null,
        ];
    }

    /** @return array{key: string, name: string, name_ar: string}|null */
    private static function role(?string $key): ?array
    {
        $template = TemplateCatalogue::get($key);

        return $template === null ? null : ['key' => (string) $key, ...self::pair('name', $template->title)];
    }

    /** @return array{key: string, text: string, text_ar: string} */
    private static function willNot(string $key): array
    {
        return ['key' => $key, ...Words::text(self::WORDS.'will_not.'.$key)];
    }

    /** @return array{text: string, text_ar: string} */
    private static function cost(array $cost): array
    {
        $with = ['amount' => (string) ($cost['amount'] ?? ''), 'currency' => (string) ($cost['currency'] ?? '')];

        return ['text' => (string) __(self::WORDS.'costs.'.$cost['state'], $with, 'en'), 'text_ar' => (string) __(self::WORDS.'costs.'.$cost['state'], $with, 'ar')];
    }

    /**
     * @param  array{en: string, ar: string}  $both
     * @return array<string, string>
     */
    private static function pair(string $name, array $both): array
    {
        return [$name => $both['en'], $name.'_ar' => $both['ar']];
    }
}
