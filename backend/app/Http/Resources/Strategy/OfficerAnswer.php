<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\MandateDesk;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Officer\Material;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Officer\Terms;
use App\Domain\Strategy\Officer\TermsInWords;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The shapes in which the officer, its days and its mandates are told. */
final readonly class OfficerAnswer
{
    public function __construct(private Mandates $mandates, private StrategySwitch $switch, private EntityClock $clock) {}

    /** @return array<string, mixed> */
    public function officer(LegalEntity $company, User $reader): array
    {
        $id = (int) $company->id;
        $row = StrategyCompany::query()->where('legal_entity_id', $id)->with('pausedBy')->first();
        $mandate = $this->mandates->of($id);
        $proposed = StrategyOfficerMandate::query()->where('legal_entity_id', $id)->where('state', StrategyOfficerMandate::PROPOSED)->first();
        $run = StrategyOfficerRun::query()->where('legal_entity_id', $id)->with(['stoppedBy', 'mandate'])->orderByDesc('on_day')->first();
        $administers = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_ADMINISTER, $id);
        $limit = $run !== null && $run->state === StrategyOfficerRun::OPEN ? Rounds::limitReached($run, $mandate->terms) : null;

        return [
            'state' => match (true) {
                $row?->is_stopped === true => 'stopped',
                $row?->rests() === true => 'paused',
                $mandate->hasEnded => 'mandate_ended',
                $run === null => 'never_worked',
                StrategyOfficerStep::query()->where('legal_entity_id', $id)->where('state', StrategyOfficerStep::AT_WORK)->exists() => 'at_work',
                default => 'rests_until_due',
            },
            'pause' => $row?->rests() !== true ? null : [
                'since' => $row->paused_at?->toIso8601String(), 'until' => $row->paused_until === null ? null : $this->lastDayOf($company, $row->paused_until),
                'by' => $row->pausedBy?->name, 'because' => $row->paused_because,
            ],
            'limit_reached' => $limit === null ? null : Said::of('strategy_cso.limits_reached.'.$limit),
            'mandate' => $mandate->approved === null ? null : $this->mandate($mandate->approved, $reader),
            'is_usual' => $mandate->approved === null,
            'terms' => $mandate->terms->toKept(),
            'proposed' => $proposed === null ? null : $this->mandate($proposed, $reader),
            'lists' => $this->lists($mandate->hasEnded ? null : $mandate->terms),
            'today' => $run === null ? null : [...$this->runs(collect([$run]))[0], 'steps' => $this->steps($run, $reader)],
            'may' => [
                'administer' => $administers,
                // One that rests without an end cannot rest longer.
                'pause' => $administers && $this->switch->isOnFor($company) && $row?->is_stopped !== true && ! ($row?->rests() === true && $row->paused_until === null),
                'resume' => $administers && $row?->rests() === true && ! $row->is_stopped,
                'stop' => $administers && $this->switch->isOnFor($company) && $row?->is_stopped !== true,
                'propose' => $administers,
                'answer_steps' => Rounds::mayAnswer($reader, $id),
            ],
            'choices' => $this->choices(),
        ];
    }

    /** @return array<string, mixed> */
    public function mandate(StrategyOfficerMandate $one, User $reader): array
    {
        $waits = $one->state === StrategyOfficerMandate::PROPOSED && $one->approval !== null;
        $administers = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_ADMINISTER, (int) $one->legal_entity_id);
        $terms = $one->terms();

        return [
            'id' => (int) $one->id,
            'version' => $one->version,
            'state' => ['key' => $one->state, ...self::inBoth('states.'.$one->state)],
            'terms' => $terms->toKept(),
            'in_words' => ['text' => TermsInWords::lines($terms, 'en'), 'text_ar' => TermsInWords::lines($terms, 'ar')],
            'hears' => User::query()->withTrashed()->whereKey($terms->hears)->orderBy('name')->get()->map(static fn (User $person): array => ['id' => (int) $person->id, 'name' => $person->name])->all(),
            'because' => $one->because,
            'until' => $one->until?->toDateString(),
            'responsible' => ['id' => (int) $one->responsible_id, 'name' => $one->responsible?->name, 'may_answer_for_it' => MandateDesk::mayAnswerForIt((int) $one->responsible_id, (int) $one->legal_entity_id)],
            'proposed_by' => $one->proposedBy?->name,
            'proposed_at' => $one->created_at?->toIso8601String(),
            'decided_by' => $one->decidedBy?->name,
            'decided_at' => $one->decided_at?->toIso8601String(),
            'ended_by' => $one->endedBy?->name,
            'ended_at' => $one->ended_at?->toIso8601String(),
            'approval' => ! $waits ? null : [
                'id' => (int) $one->approval->id,
                'digest' => $one->approval->payload_digest,
                'until' => $one->approval->expires_at?->toIso8601String(),
                'may_answer' => $administers && ($reader->is_owner || (int) $one->proposed_by !== (int) $reader->id),
                'may_take_back' => (int) $one->proposed_by === (int) $reader->id,
            ],
        ];
    }

    /**
     * @param  Collection<int, StrategyOfficerRun>  $runs
     * @return list<array<string, mixed>>
     */
    public function runs(Collection $runs): array
    {
        $counts = StrategyOfficerStep::query()->whereIn('run_id', $runs->pluck('id'))->toBase()->selectRaw('run_id, state, count(*) as many')->groupBy('run_id', 'state')->get()->groupBy('run_id');

        return $runs->map(static fn (StrategyOfficerRun $run): array => [
            'id' => (int) $run->id,
            'on_day' => $run->on_day->toDateString(),
            'state' => $run->state,
            'ended_at' => $run->ended_at?->toIso8601String(),
            'stopped_by' => $run->stoppedBy?->name,
            'mandate_version' => $run->mandate?->version,
            'steps_by_state' => (object) ($counts->get($run->id)?->mapWithKeys(static fn (object $one): array => [$one->state => (int) $one->many])->all() ?? []),
            'used' => Rounds::used($run),
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function steps(StrategyOfficerRun $run, User $reader): array
    {
        return StrategyOfficerStep::query()->where('run_id', $run->id)->with('answeredBy')->orderBy('due_on')->orderBy('weight')->orderBy('id')->get()
            ->map(fn (StrategyOfficerStep $one): array => $this->step($one, $reader))->all();
    }

    /** @return array<string, mixed> */
    public function step(StrategyOfficerStep $one, User $reader): array
    {
        $mayRead = $one->mayBeReadInFullBy($reader);

        return [
            'id' => (int) $one->id,
            'part' => $one->part,
            'work' => TermsInWords::part($one->part),
            'duty' => ['key' => $one->duty, ...self::inBoth('duties.'.$one->duty.'.name')],
            'state' => ['key' => $one->state, ...self::inBoth('steps.'.$one->state)],
            'why' => $one->why === null ? null : Said::of('strategy_cso.why.'.$one->why),
            'due_on' => $one->due_on->toDateString(),
            'takes' => $one->takes,
            'begun_at' => $one->begun_at?->toIso8601String(),
            'ended_at' => $one->ended_at?->toIso8601String(),
            'answered_by' => $one->answeredBy?->name,
            'answered_at' => $one->answered_at?->toIso8601String(),
            'came_to' => ! $mayRead ? null : ['did' => Said::allFromKept($one->did), 'could_not' => Said::allFromKept($one->could_not)],
            // Whether it said anything a reader is not told is said, and what it said is not.
            'withheld' => ! $mayRead && ! in_array($one->state, [StrategyOfficerStep::WAITING, StrategyOfficerStep::WAITS_FOR_A_YES, StrategyOfficerStep::AT_WORK, StrategyOfficerStep::LEFT_OUT], true),
        ];
    }

    /**
     * What it does alone, what it prepares and asks for, and what it never does.
     *
     * @return array{alone: list<array<string, mixed>>, prepares: list<array<string, mixed>>, never: list<array<string, mixed>>}
     */
    private function lists(?Terms $terms): array
    {
        $duty = static fn (string $one): array => ['key' => $one, 'name' => TermsInWords::duty($one), 'says' => Said::of('strategy_cso.duties.'.$one.'.says')];
        $material = static fn (string $one, string $where): array => [
            'key' => $one, 'name' => Said::of('strategy_cso.material.'.$one), 'says' => Said::of('strategy_cso.material_decided.'.$where),
        ];
        $here = array_keys(Material::DECIDED_BY);
        $of = static fn (string $mode): array => $terms === null ? [] : array_keys($terms->duties, $mode, true);

        return [
            'alone' => array_map($duty, $of(Terms::ALONE)),
            'prepares' => [
                ...array_map(static fn (string $one): array => [...$duty($one), 'asks_first' => true], $of(Terms::ASKS)),
                ...array_map(static fn (string $one): array => $material($one, 'here'), $here),
            ],
            'never' => [
                ...array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of('strategy_cso.never.'.$one), 'says' => null], Material::NEVER),
                ...array_map(static fn (string $one): array => $material($one, 'outside'), array_values(array_diff(Material::ALL, $here))),
                ...array_map($duty, $terms === null ? Duties::ALL : $of(Terms::OFF)),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function choices(): array
    {
        return [
            'duties' => array_map(static fn (string $one): array => ['key' => $one, 'name' => TermsInWords::duty($one), 'says' => Said::of('strategy_cso.duties.'.$one.'.says')], Duties::ALL),
            'modes' => array_map(static fn (string $one): array => ['key' => $one, ...self::inBoth('modes.'.$one)], Terms::MODES),
            'limits' => array_map(static fn (string $one): array => ['key' => $one, 'least' => Terms::LIMITS[$one][0], 'most' => Terms::LIMITS[$one][1], 'usual' => Terms::LIMITS[$one][2]], array_keys(Terms::LIMITS)),
        ];
    }

    /** The pause ends with the beginning of a day, so its last day is the one before. */
    private function lastDayOf(LegalEntity $company, CarbonImmutable $ends): string
    {
        return $ends->setTimezone($this->clock->zoneOf($company)['zone'])->subDay()->toDateString();
    }

    /** @return array{text: string, text_ar: string} */
    private static function inBoth(string $key): array
    {
        return ['text' => (string) __('strategy_cso.'.$key, [], 'en'), 'text_ar' => (string) __('strategy_cso.'.$key, [], 'ar')];
    }
}
