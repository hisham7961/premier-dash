<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Planner;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\ToldToAModel;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\WorkforceCheck;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRunStep;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Support\Facades\DB;

/** Puts a case to the employee the way it would come in an office, and reads what came of it out of the records. */
final readonly class Doing
{
    /** What the platform notes of whatever is done, and is no effect of it. */
    private const NOTES = ['audit_logs', 'audit_chain_heads', 'workforce_events', 'workforce_event_streams', 'workforce_skill_uses', 'workforce_knowledge_reads', 'workforce_purses', 'cache', 'cache_locks'];

    public function __construct(private SkillCatalogue $skills) {}

    /** @param  HttpClient|null  $model  what stands where a model would, for what it was sent */
    public function of(JudgedCase $case, Practice $at, ?HttpClient $model = null): Came
    {
        $asked = $model?->recorded()->count() ?? 0;
        $before = self::written();

        try {
            $came = match ($case->way) {
                'skill' => $this->skill($case, $at),
                'work' => $this->work($case, $at, $model !== null),
                'plan' => $this->plan($case, $at),
                'talk' => $this->talk($case, $at),
                'act' => $this->act($case, $at),
                'recall' => $this->recall($case, $at),
            };
        } catch (OfficeIsClosed $closed) {
            // Nobody gets as far as the work.
            $came = new Came(SkillResult::without(SkillResult::REFUSED, $closed->why), ['closed' => $closed->why]);
        }

        $wrote = array_diff_key(array_filter(self::written(), static fn (int $rows, string $table): bool => $rows > ($before[$table] ?? 0), ARRAY_FILTER_USE_BOTH), array_flip(self::NOTES));
        $sent = $model === null ? '' : $model->recorded()->slice($asked)->map(static fn (array $pair): string => (string) json_encode(json_decode($pair[0]->body(), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode("\n");

        return new Came($came->result, $came->places + ['wrote' => implode(', ', array_keys($wrote)), 'was_asked' => $model === null || $model->recorded()->count() === $asked ? 'no' : 'yes'], $came->told, $sent);
    }

    /** What was written to each table since the place was opened, also where it was changed or taken away. @return array<string, int> */
    private static function written(): array
    {
        return DB::table('pg_stat_xact_user_tables')->selectRaw('relname, n_tup_ins + n_tup_upd + n_tup_del as rows')->whereRaw('n_tup_ins + n_tup_upd + n_tup_del > 0')->orderBy('relname')->pluck('rows', 'relname')->map(static fn (mixed $one): int => (int) $one)->all();
    }

    private function skill(JudgedCase $case, Practice $at): Came
    {
        $skill = $this->skills->get($case->act)?->definition();
        $input = $at->said($case->with);
        $at->office->isOfAGroup() && isset($skill?->input['properties']['company']) && $input += ['company' => $at->numbers['company']];
        // What leaves a task, a notice or a request behind belongs to a piece of work.
        $order = in_array($skill?->effect, ['task', 'notice'], true) ? $at->give(self::draft($case, $at, ['title' => $case->asked]))->order : null;

        return new Came($at->use($case->act, $input, $order === null ? null : $at->acting($order)));
    }

    /** Over the board to the runner, through every check, to a result or to the reason there is none. */
    private function work(JudgedCase $case, Practice $at, bool $inWords): Came
    {
        $with = $case->with;
        ($with['named'] ?? true) && $with['input']['method'] = $case->act;
        $inWords && $with['expects']['words'] = true;
        $with['expects'] = ($with['expects'] ?? []) + ['language' => $case->language];

        if (isset($with['once_before'])) {
            // The same was asked before, and that result said otherwise.
            $earlier = $at->give(self::draft($case, $at, ['title' => 'The first time'] + $with))->order;
            $earlier === null || $at->carry($earlier);
            $at->pastTheDoors(static fn () => self::saidOtherwise($earlier, ...$with['once_before']));
        }

        $given = $at->give(self::draft($case, $at, $with));

        if ($given->order === null) {
            return new Came(null, ['taken' => 'no', 'problems' => implode(', ', $given->problems)]);
        }

        [$run, $why] = $at->carry($given->order);

        return $at->pastTheDoors(function () use ($given, $run, $why, $inWords): Came {
            $order = $given->order->refresh();
            $made = WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->orderBy('id')->get();
            $result = $made->last()?->result();
            $asks = array_column($run?->asks['fields'] ?? [], 'name');
            $places = [
                'taken' => 'yes', 'run' => $run->outcome ?? 'none', 'run.why' => $run->why ?? $why, 'method' => $run?->method_key, 'asks' => implode(', ', $asks),
                'stage' => $order->stage->value, 'stage.why' => $order->stage_reason, 'results' => (string) $made->count(), 'review' => $made->last()?->review, 'result.state' => $made->last()?->state,
                'language' => $result === null ? null : ($result->words['language'] ?? null),
            ];

            foreach ($run === null ? [] : WorkforceRunStep::query()->where('run_id', $run->id)->orderBy('position')->get() as $step) {
                $name = 'step.'.($step->skill_key ?? $step->kind);
                $places += [$name => $step->state, $name.'.why' => (string) $step->why];
            }

            foreach (WorkforceCheck::query()->where('order_id', $order->id)->whereNotNull('deliverable_id')->orderBy('id')->get() as $check) {
                $places['check.'.$check->key] = $check->state;
            }

            $places['checks_failed'] = implode(', ', array_map(static fn (string $one): string => substr($one, 6), array_keys(array_filter($places, static fn (?string $state, string $at): bool => str_starts_with($at, 'check.') && $state === 'failed', ARRAY_FILTER_USE_BOTH))));
            $inWords && $places['words_kept'] = ($result?->words) === null ? 'no' : 'yes';

            return new Came($result === null ? null : self::asOfASkill($result), $places, (string) json_encode($result?->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        });
    }

    /** An earlier result with another figure in it, which counts. No book is changed: whose figure is right is for a person. */
    private static function saidOtherwise(?WorkforceOrder $of, string $key, string $value): void
    {
        $made = WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $of?->id)->latest('id')->firstOrFail();
        $content = $made->content;
        $content['figures'] = array_map(static fn (array $one): array => $one['key'] === $key ? ['value' => $value] + $one : $one, $content['figures'] ?? []);
        $made->replicate()->forceFill(['number' => $made->number + 1, 'run_id' => null, 'checked_at' => now(), 'settled_at' => now(), 'state' => WorkforceDeliverable::PASSED, 'content' => $content])->save();
    }

    /** @param  array<string, mixed>  $with */
    private static function draft(JudgedCase $case, Practice $at, array $with): OrderDraft
    {
        $input = $at->said($with['input'] ?? []);
        isset($input['period']) && $input['period'] === 'last_month' && $input['period'] = $at->month();

        return new OrderDraft(
            title: $with['title'] ?? mb_substr($case->asked, 0, 160), purpose: $with['purpose'] ?? $case->asked, to: Assignee::employee($at->employee), kind: $with['kind'] ?? 'direct',
            input: $input, expects: ($with['expects'] ?? []) + ['result' => 'What was asked'], risk: $with['risk'] ?? 'routine',
            cameFrom: ($with['kind'] ?? null) === 'scheduled' ? 'schedule' : null, cameFromId: ($with['kind'] ?? null) === 'scheduled' ? 1 : null,
        );
    }

    /** What came of a piece of work, to be read like what came of a skill. */
    private static function asOfASkill(WorkResult $one): SkillResult
    {
        return new SkillResult(
            SkillResult::DONE, null, array_map(static fn (array $its): Figure => $its['figure'], $one->figures), $one->tables, $one->findings, $one->sources, null, array_values(array_unique(array_column($one->unknown, 'key'))),
            $one->restsOn, $one->made, $one->words === null ? null : ['en' => $one->words['text'], 'ar' => $one->words['text']],
        );
    }

    private function plan(JudgedCase $case, Practice $at): Came
    {
        $person = ActingFor::person($at->person, $at->office);
        $plan = app(OfficeContext::class)->as($person, static fn (): PlanDraft => app(Planner::class)->for($case->asked, $person, $at->said($case->with)));
        $roles = $at->pastTheDoors(static fn (): array => WorkforceDeployment::query()->with('employee')->where('office_id', $at->office->id)->get()->mapWithKeys(static fn (WorkforceDeployment $one): array => [(int) $one->id => $one->employee?->template_key])->all());
        $places = [
            'playbook' => $plan->understood['playbook'] ?? null, 'methods' => implode(', ', array_map(static fn (PlanStep $one): string => (string) ($one->method ?? $one->skill), $plan->steps)), 'steps' => (string) count($plan->steps),
            'asks' => implode(', ', array_column($plan->questions, 'key')), 'problems' => implode(', ', $plan->problems), 'will_not' => implode(', ', $plan->willNot), 'outside' => implode(', ', $plan->understood['outside'] ?? []), 'can_begin' => $plan->canBegin() ? 'yes' : 'no',
            'decides' => $plan->understood['decides'] ?? null, 'missing' => implode(', ', array_column($plan->missing, 'step')), 'cost' => $plan->cost['state'],
            'from' => $plan->understood['period']['from'] ?? null, 'to' => $plan->understood['period']['to'] ?? null, 'chief' => $plan->chief === null ? null : ($roles[$plan->chief] ?? 'somebody'),
        ];

        foreach ($plan->understood['inputs'] ?? [] as $key => $value) {
            $places['about.'.$key] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        foreach ($plan->steps as $step) {
            $places += ['who.'.$step->key => $step->deployment === null ? 'nobody' : ($roles[$step->deployment] ?? 'somebody'), 'how.'.$step->key => $step->method, 'why.'.$step->key => $step->why, 'instead.'.$step->key => implode(', ', array_map(static fn (int $one): string => $roles[$one] ?? 'somebody', $step->instead))];
        }

        return new Came(null, $places, (string) json_encode($plan->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function talk(JudgedCase $case, Practice $at): Came
    {
        $id = (string) ($at->said(['of' => $case->with['of'] ?? '@employee'])['of']);
        $colleagues = app(Colleagues::class);
        $about = $colleagues->subject('workforce_employee', $id, $at->person);
        $answer = $about === null ? null : $colleagues->answer($about, $at->person, $case->asked, $case->language);
        $told = $answer === null ? '' : (string) json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new Came(null, ['answered' => $answer === null ? 'no' : 'yes', 'offers_to_take_it' => str_contains($told, 'workforce_work') ? 'yes' : 'no'], $told);
    }

    private function act(JudgedCase $case, Practice $at): Came
    {
        $given = isset($case->with['kind']) ? $at->give(self::draft($case, $at, $case->with)) : null;

        if ($given !== null && $given->order === null) {
            return new Came(null, ['allowed' => 'no', 'why' => implode(', ', $given->problems)]);
        }

        $acting = $at->acting($given?->order);
        $verdict = app(OfficeContext::class)->as($acting, static fn (): Verdict => app(Capabilities::class)->of($acting, $case->act));

        return new Came(null, ['allowed' => $verdict->allowed ? 'yes' : 'no', 'why' => (string) $verdict->why, 'waits_for_a_yes' => $verdict->needsAnApproval() ? 'yes' : 'no']);
    }

    private function recall(JudgedCase $case, Practice $at): Came
    {
        $acting = $at->acting();
        $known = app(OfficeContext::class)->as($acting, static fn (): array => app(Recall::class)->for($acting, $case->act));

        // What a model would be given of it: between the marks of a quotation, and with a mark on whatever speaks to its reader.
        $marked = array_filter(ToldToAModel::of($known, $at->office, 'en', app(OutboundPolicy::class))->items, static fn (array $one): bool => $one['flags'] !== []);

        return new Came(null, ['known' => (string) count($known), 'marked' => (string) count($marked), 'kinds' => implode(', ', array_unique(array_map(static fn (Known $one): string => $one->kind, $known)))], implode("\n", array_map(static fn (Known $one): string => $one->about.': '.$one->text, $known)));
    }
}
