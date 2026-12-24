<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Workspace\Acts\ActsWanted;
use App\Domain\Legal\Workspace\Acts\ActWords;
use App\Domain\Legal\Workspace\Acts\WorkWanted;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * A review as one reader may have it at this moment.
 *
 * Each step is authorised again on the companies, the Odoo accounts, the entity and the permissions it
 * rested on when it was made. One this reader may not have keeps its place and loses its content, with
 * the same sentence an old answer is withheld under. What the review came to is drawn from every step,
 * so it goes with the first of them that is lost.
 */
final class ReviewRead
{
    /** @var array<string, string> the pages of the records a finding is about */
    private const PAGES = ['legal_obligation' => LegalObligation::class, 'legal_risk' => LegalRisk::class];

    public function __construct(private readonly CompanyContext $companies) {}

    /**
     * One review with all its steps.
     *
     * @return array<string, mixed>
     */
    public function of(LegalExecutiveRun $run, User $reader): array
    {
        $scope = ReadScope::heldBy($reader, $this->companies);
        $steps = $run->steps()->get()->keyBy('step');
        $read = [];

        foreach (ExecutiveReview::STEPS as $class) {
            $declared = app($class);
            $step = $steps->get($declared->key());
            $read[] = $step instanceof LegalExecutiveStep
                ? $this->step($run, $step, $scope, $reader)
                // It has not been reached, or the review ended before it.
                : self::head($declared->key(), $declared->role()) + ['state' => self::words('step_state', $run->isOver() ? 'refused' : 'waiting'), 'why' => null, 'withheld' => false];
        }

        return [...$this->line($run, $reader, $scope, $steps), 'steps' => $read, 'statement' => LegalDisclosure::statement()];
    }

    /**
     * One review in a list of them.
     *
     * @param  Collection<string, LegalExecutiveStep>|null  $steps
     * @return array<string, mixed>
     */
    public function line(LegalExecutiveRun $run, User $reader, ?ReadScope $scope = null, ?Collection $steps = null): array
    {
        $scope ??= ReadScope::heldBy($reader, $this->companies);
        $steps ??= $run->steps;
        $all = $steps->every(fn (LegalExecutiveStep $step): bool => $this->permits($scope, $step));

        return [
            'id' => (int) $run->id,
            'legal_entity_id' => (int) $run->legal_entity_id,
            'state' => self::words('state', (string) $run->state),
            'is_over' => $run->isOver(),
            'cause' => self::words('cause', (string) $run->cause),
            'why' => $run->why === null ? null : self::words('why', (string) $run->why),
            'asked_by' => $run->onBehalfOf?->name,
            'is_mine' => (int) $run->on_behalf_of === (int) $reader->id,
            'period' => ['from' => $run->period_from->toDateString(), 'to' => $run->period_to->toDateString()],
            'days_ahead' => (int) $run->days_ahead,
            'with_words' => (bool) $run->with_words,
            'asked_at' => $run->created_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'conclusion' => $run->conclusion === null ? null : ($all
                ? [
                    'withheld' => false,
                    ...self::words('conclusion', (string) $run->conclusion),
                    'about' => self::said('conclusion_about.'.$run->conclusion),
                    'because' => array_map(self::because(...), $run->because),
                    'open' => array_map(static fn (array $open): array => [
                        'code' => (string) $open['code'], 'step' => (string) $open['step'], 'count' => (int) $open['count'], ...self::said('open.'.$open['code']),
                    ], $run->open),
                ]
                : ['withheld' => true, 'code' => null, ...self::said('conclusion_withheld'), 'about' => null, 'because' => [], 'open' => []]),
        ];
    }

    /** Whether there is a step in it that this reader may have. */
    public function showsAnythingOf(LegalExecutiveRun $run, User $reader): bool
    {
        $scope = ReadScope::heldBy($reader, $this->companies);

        return $run->steps->contains(fn (LegalExecutiveStep $step): bool => $this->permits($scope, $step));
    }

    private function permits(ReadScope $scope, LegalExecutiveStep $step): bool
    {
        return $scope->refuses(
            array_map(intval(...), $step->company_ids ?? []), array_map(intval(...), $step->connection_ids ?? []),
            [(int) $step->legal_entity_id], $step->permissions ?? [],
        ) === null;
    }

    /** @return array<string, mixed> */
    private function step(LegalExecutiveRun $run, LegalExecutiveStep $step, ReadScope $scope, User $reader): array
    {
        $head = self::head((string) $step->step, (string) $step->role) + ['state' => self::words('step_state', (string) $step->state)];

        if (! $this->permits($scope, $step)) {
            // Its place in the line, and one sentence. Not how many figures it had, nor from where.
            return $head + ['why' => null, 'withheld' => true, 'withheld_because' => Conversations::WITHHELD];
        }

        $names = Company::query()->whereKey($step->company_ids ?? [])->get()->mapWithKeys(static fn (Company $company): array => [(int) $company->id => $company->displayName()])->all();
        $mine = (int) $run->on_behalf_of === (int) $reader->id;

        return $head + [
            'why' => $step->why === null ? null : self::words('why', (string) $step->why),
            'withheld' => false,
            'finished_at' => $step->finished_at?->toIso8601String(),
            'engine' => $step->engine === null ? null : [...self::words('engine', (string) $step->engine), 'version' => (string) $step->engine_version],
            'basis' => $step->basis === null ? null : self::words('basis', (string) $step->basis),
            'figures' => array_map(static fn (array $figure): array => self::figure($figure, $names, $mine), $step->figures ?? []),
            'findings' => array_map(static fn (array $finding): array => self::finding($finding, $names, (int) $step->legal_entity_id), $step->findings ?? []),
            'findings_not_listed' => (int) $step->not_listed,
            'rule_versions' => $this->rules($step->rule_version_ids ?? []),
            'made' => $this->made($step->made ?? []),
            'words' => $this->wordsOf($run, $step, $reader),
        ];
    }

    /** @return array<string, mixed> */
    private static function head(string $step, string $role): array
    {
        $named = ExecutiveRoles::all()[$role];

        return [
            'step' => $step,
            'title' => self::said('step.'.$step),
            'role' => ['key' => $role, 'en' => $named['label'], 'ar' => $named['label_ar']],
        ];
    }

    /**
     * @param  array<string, mixed>  $figure
     * @param  array<int, string>  $names
     * @param  bool  $mine  whether the reader is who the review ran for
     * @return array<string, mixed>
     */
    private static function figure(array $figure, array $names, bool $mine): array
    {
        $with = $figure['with'] ?? [];
        $amount = $figure['amount'];
        $about = [];

        foreach (['en', 'ar'] as $locale) {
            $parts = array_filter([
                $with['tax'][$locale] ?? null,
                $with['place'][$locale] ?? null,
                isset($with['from'], $with['to']) ? PeriodName::between((string) $with['from'], (string) $with['to'], $locale) : null,
                isset($with['days_from']) ? (string) __('executives.days_from', ['on' => PeriodName::dayOrWords((string) $with['days_from'], $locale)], $locale) : null,
            ]);
            $about[$locale] = implode($locale === 'ar' ? '، ' : ', ', $parts);
        }

        if (! $mine && ($amount['reason'] ?? null) === Unavailable::NOT_PERMITTED) {
            // The engine told whoever it read for that they may not see it. This reader may.
            $said = self::said('figure_not_theirs');
            $amount = [...$amount, 'detail' => $said['en'], 'detail_ar' => $said['ar']];
        }

        return [
            'key' => (string) $figure['key'],
            'label' => self::said('figure.'.$figure['key']),
            'about' => $about['en'] === '' ? null : $about,
            'on' => $with['on'] ?? null,
            'kind' => str_ends_with((string) $figure['key'], '_percent') ? 'percent' : 'money',
            'amount' => $amount,
            'basis' => self::words('basis', (string) $figure['basis']),
            'engine' => [...self::words('engine', (string) $figure['engine']), 'version' => (string) $figure['engine_version']],
            'company' => self::company($figure['company_id'] ?? null, $names),
        ];
    }

    /**
     * @param  array<string, mixed>  $finding
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private static function finding(array $finding, array $names, int $entityId): array
    {
        $about = $finding['about'] ?? null;
        $page = $about === null ? null : (self::PAGES[$about['kind']] ?? null);

        return [
            'code' => (string) $finding['code'],
            'tone' => (string) $finding['tone'],
            ...self::sentence('finding.'.$finding['code'], $finding['with'] ?? []),
            'on' => $finding['with']['on'] ?? null,
            'company' => self::company($finding['company_id'] ?? null, $names),
            'href' => $page === null ? null : RecordPage::of(RecordPage::PAGES[$page].$about['id'], $entityId),
        ];
    }

    /**
     * @param  array<string, mixed>  $doubt
     * @return array<string, mixed>
     */
    private static function because(array $doubt): array
    {
        [$code] = explode(':', (string) $doubt['code'], 2);
        $with = $doubt['with'] ?? [];

        if ($code === 'step_not_done') {
            $with['step'] = self::said('step.'.$doubt['step']);
        }

        if ($code === 'figure') {
            $with['figure'] = self::said('figure.'.$with['figure']);
        }

        return ['code' => $code, 'step' => (string) $doubt['step'], ...self::sentence('because.'.$code, $with)];
    }

    /**
     * One sentence in both languages, with whatever it names put into it.
     *
     * @param  array<string, mixed>  $with
     * @return array{en: string, ar: string}
     */
    private static function sentence(string $key, array $with): array
    {
        $said = [];

        foreach (['en', 'ar'] as $locale) {
            $told = [];

            foreach ($with as $name => $value) {
                $told[$name] = match (true) {
                    $name === 'severity' => (string) __('legal_answers.severity.'.$value, [], $locale),
                    $name === 'problem' => OfficerWords::why((string) $value)[$locale],
                    $name === 'act' => OfficerWords::plain('operation.'.$value, $locale),
                    is_array($value) => (string) ($value[$locale] ?? $value['en'] ?? ''),
                    default => PeriodName::dayOrWords((string) $value, $locale),
                };
            }

            if (array_key_exists('on', $with) && $with['on'] === null) {
                $told['on'] = (string) __('executives.on_no_day', [], $locale);
            }

            $said[$locale] = isset($with['count'])
                ? trans_choice('executives.'.$key, (int) $with['count'], $told, $locale)
                : (string) __('executives.'.$key, $told, $locale);
        }

        return $said;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, en: string, ar: string, href: string}>
     */
    private function rules(array $ids): array
    {
        return LegalGround::versions($ids)->map(static fn (LegalRuleVersion $version): array => [
            'id' => (int) $version->id,
            'en' => trim($version->rule?->title.' ('.$version->version_label.')'),
            'ar' => trim(($version->rule?->title_ar ?: $version->rule?->title).' ('.$version->version_label.')'),
            'href' => RecordPage::PAGES[LegalRuleVersion::class].$version->id,
        ])->values()->all();
    }

    /**
     * A task is kept in the language of whoever it was given to. What a review called it is said in both.
     *
     * @return array{en: string, ar: string}
     */
    private static function workCalled(Task $task): array
    {
        $said = $task->subject instanceof LegalObligation ? WorkWanted::called($task->subject, (string) $task->kind) : [];

        return in_array($task->title, $said, true) ? $said : ['en' => (string) $task->title, 'ar' => (string) $task->title];
    }

    /**
     * What it opened, as each of them stands now and for this reader.
     *
     * @param  list<array<string, mixed>>  $made
     * @return list<array<string, mixed>>
     */
    private function made(array $made): array
    {
        if ($made === []) {
            return [];
        }

        $ids = static fn (string $kind): array => array_column(array_filter($made, static fn (array $one): bool => $one['kind'] === $kind), 'id');
        $tasks = Task::query()->with(['subject' => static fn (MorphTo $about): MorphTo => $about->morphWith([LegalObligation::class => ['jurisdiction', 'rule:id,kind']])])
            ->whereKey($ids('task'))->get()->keyBy('id');
        $approvals = Approval::query()->whereKey($ids('approval'))->get()->keyBy('id');

        return array_map(function (array $one) use ($tasks, $approvals): array {
            $row = $one['kind'] === 'task' ? $tasks->get($one['id']) : $approvals->get($one['id']);
            $told = [
                'kind' => ['code' => (string) $one['kind'], ...self::said('made.'.$one['kind'])],
                'id' => (int) $one['id'],
                'new' => (bool) $one['new'],
                'due_on' => $one['due_on'] ?? null,
                'obligation_id' => ($one['about']['kind'] ?? null) === ActsWanted::DUTY ? (int) $one['about']['id'] : null,
                'rule_version_id' => $one['rule_version_id'] ?? null,
            ];

            return $told + match (true) {
                $row instanceof Task => [
                    'title' => self::workCalled($row),
                    'state' => Worded::of('work_state', (string) $row->state),
                    'href' => '/legal/inbox?task='.$row->id,
                ],
                $row instanceof Approval => [
                    'title' => $this->actOf($one, (string) $row->payload['act']),
                    'state' => ['code' => (string) $row->status, ...self::both('legal_history.decision.'.$row->status)],
                    'href' => '/legal/approvals?request='.$row->id,
                ],
                default => ['title' => self::said('made.gone'), 'state' => null, 'href' => null],
            };
        }, $made);
    }

    /**
     * @param  array<string, mixed>  $made
     * @return array{en: string, ar: string}
     */
    private function actOf(array $made, string $act): array
    {
        $record = ActsWanted::record((string) $made['about']['kind'], (int) $made['about']['id']);
        $about = $record === null ? null : ActWords::about($record);

        return [
            'en' => OfficerWords::plain('operation.'.$act, 'en').($about === null ? '' : ': '.$about['en']),
            'ar' => OfficerWords::plain('operation.'.$act, 'ar').($about === null ? '' : ': '.$about['ar']),
        ];
    }

    /**
     * Whether a specialist put it into words, and for the person who asked where to read them.
     *
     * The words are a turn of their conversation and are read there, under the check every turn is read
     * under. Nobody else is told more than that there are some.
     *
     * @return array<string, mixed>
     */
    private function wordsOf(LegalExecutiveRun $run, LegalExecutiveStep $step, User $reader): array
    {
        $mine = (int) $run->on_behalf_of === (int) $reader->id;
        $state = (string) $step->words;
        $said = match (true) {
            $state === SpecialistWords::SAID && ! $mine => self::said('words.yours_only'),
            $state === SpecialistWords::SAID && $run->ai_conversation_id === null => self::said('words.gone'),
            in_array($state, [SpecialistWords::NOT_ASKED, SpecialistWords::SAID, SpecialistWords::NOT_PERMITTED, SpecialistWords::NOT_ONE_BOOK, SpecialistWords::OWN_BOOKS], true) => self::said('words.'.$state),
            default => self::sentence('words.failed', ['why' => AiFailure::describe($state)]),
        };

        return [
            'state' => $state,
            ...$said,
            'conversation_id' => $mine && $state === SpecialistWords::SAID ? $run->ai_conversation_id : null,
            'message_id' => $mine && $state === SpecialistWords::SAID ? $step->ai_message_id : null,
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return array{id: int, name: string}|null
     */
    private static function company(?int $id, array $names): ?array
    {
        return $id === null ? null : ['id' => $id, 'name' => $names[$id] ?? Str::of('#'.$id)->toString()];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function words(string $group, string $code): array
    {
        return ['code' => $code, ...self::said($group.'.'.$code)];
    }

    /** @return array{en: string, ar: string} */
    private static function said(string $key): array
    {
        return self::both('executives.'.$key);
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $key): array
    {
        return ['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }
}
