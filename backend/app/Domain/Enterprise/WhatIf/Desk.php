<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\WhatIf\Models\Checked;
use App\Domain\Intelligence\WhatIf\Models\MarketingBudget;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModel;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use App\Domain\Intelligence\WhatIf\Models\Tried;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\Scopes\LegalScenarioScope;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WhatIfScenario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Trying a question about the business, keeping it as it was tried, and going back to it.
 *
 * Nothing here touches a price, a budget, an order or a plan. What is kept never changes: what is tried after it stands
 * beside it and names it.
 */
final readonly class Desk
{
    /** So many kept ones are listed. */
    private const int MOST = 100;

    public function __construct(private Grounds $grounds, private Advice $advice, private AuditLogger $trail, private TheBoard $board, private CompanyKnowledge $knowledge, private StrategySwitch $strategy) {}

    /**
     * @param  array{whole?: array<string, ?string>, parts?: ?list<array<string, mixed>>, careful?: array<string, mixed>, hopeful?: array<string, mixed>, by?: ?string, bounds?: array<string, array<string, ?string>>, starts_on?: ?string}  $said
     *
     * @throws Refused
     */
    public function try(string $key, Asked $ask, array $said): TriedOut
    {
        [$model, $ground] = $this->question($key, $ask);
        $told = $ground->of($ask);
        $of = $told->days === null ? $ask : $ask->over($told->days);
        $checked = Checked::of($model, $told->supposed(), $said);
        $checked->problems === [] || throw new Refused(array_map(static fn (array $one): array => self::problem($model, $one), $checked->problems));
        $tried = Tried::of($model, $checked->middle, $checked->cases, $said['by'] ?? null);
        $assumed = ['middle' => $checked->middle->toKept(), 'cases' => $checked->cases, 'by' => $tried->by];
        $result = Kept::result($tried);
        $kept = $told->toKept();

        if ($model->key() === MarketingBudget::KEY) {
            $kept['advice'] = $this->advice->of($ask, $checked->middle, $said['bounds'] ?? []);
        }

        $starts = CarbonImmutable::parse($said['starts_on'] ?? BusinessTime::today()->toDateString());
        $needs = array_values(array_unique([...$ground->permissions(), ...$told->needs()]));
        sort($needs);

        return new TriedOut($model, $model->version(), $of, $assumed, $result, $kept, $needs, $told->digest(), Kept::digest($model->key(), $model->version(), $assumed, $result), $starts, self::ends($checked->middle, $model, $starts, $of));
    }

    /** @return array{0: ScenarioModel, 1: TellsAGround} */
    public function question(string $key, Asked $ask): array
    {
        $ground = $this->grounds->find($key);
        $model = ScenarioModels::find($key);

        if ($ground === null || $model === null || $ask->reader->firstMissing($ground->permissions()) !== null) {
            throw Refused::of('no_such_model', 'model', 404);
        }

        count($ask->companies) === 1 || $ground->takesSeveral() || throw Refused::of('one_company_only', 'companies');

        return [$model, $ground];
    }

    /**
     * What was seen is what is kept: where the figures moved since, whoever keeps it looks at it again first.
     *
     * @throws Refused
     */
    public function keep(TriedOut $tried, string $seen, string $name, ?string $description, bool $isShared, ?WhatIfScenario $follows, User $by): WhatIfScenario
    {
        hash_equals($tried->groundDigest, $seen) || throw Refused::of('figures_moved', 'ground', 409);
        $follows === null || $follows->model === $tried->model->key() || throw Refused::of('not_the_same_question', 'follows');

        return DB::transaction(function () use ($tried, $name, $description, $isShared, $follows, $by): WhatIfScenario {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['what-if-name-'.$by->id.'-'.mb_strtolower($name)]);
            // A name is one slot across every kind of scenario, also one this person cannot see any more.
            WhatIfScenario::query()->withoutGlobalScope(LegalScenarioScope::class)->where('user_id', $by->id)->where('name', $name)->exists() && throw Refused::of('name_taken', 'name');
            $one = WhatIfScenario::query()->create([...$tried->toRow(), 'user_id' => $by->id, 'name' => $name, 'description' => $description, 'shared' => $isShared, 'follows_id' => $follows?->id]);
            $this->trail->log('enterprise.scenario.kept', $one, [], ['model' => $one->model, 'model_version' => $one->model_version, 'companies' => $one->companies, 'digest' => $one->digest], actor: $by);

            return $one->refresh();
        });
    }

    /** @return Collection<int, WhatIfScenario> what this reader may know of: their own first, then what others share */
    public function all(User $reader, ?string $model = null): Collection
    {
        return WhatIfScenario::query()->with('user:id,name')->whereNotNull('model')->when($model !== null, static fn ($these) => $these->where('model', $model))
            ->where(static fn ($its) => $its->where('user_id', $reader->id)->orWhere('shared', true))
            ->orderByRaw('(user_id = ?) desc', [$reader->id])->orderByDesc('id')->limit(self::MOST)->get();
    }

    /** One this reader may know of, or null. Whether they may read what is in it is {@see isOpenTo()}. */
    public function find(int $id, User $reader): ?WhatIfScenario
    {
        $one = WhatIfScenario::query()->with('user:id,name')->whereNotNull('model')->find($id);

        return $one !== null && $one->isVisibleTo($reader) ? $one : null;
    }

    /** Its figures rest on rights. Who lacks one of them reads that it is there, and nothing of what is in it. */
    public static function isOpenTo(WhatIfScenario $one, User $reader): bool
    {
        return $reader->firstMissing($one->needs) === null;
    }

    public static function pageOf(WhatIfScenario $one): Page
    {
        return new Page(ScenarioModels::find($one->model) ?? throw Refused::of('no_such_model', 'model', 404), $one->currency, $one->assumed, $one->result, $one->ground);
    }

    /** Works it out again from what was supposed then, and says whether it is the same to the last digit. Nothing is written over. */
    public function again(WhatIfScenario $one): Said
    {
        $model = ScenarioModels::find($one->model) ?? throw Refused::of('no_such_model', 'model', 404);

        if ($model->version() !== $one->model_version) {
            return Page::word('again.other_version', ['now' => $model->version(), 'then' => $one->model_version]);
        }

        $tried = Tried::of($model, Supposed::fromKept($one->assumed['middle']), $one->assumed['cases'], $one->assumed['by']);

        return Page::word(hash_equals($one->digest, Kept::digest($one->model, $one->model_version, $one->assumed, Kept::result($tried))) ? 'again.same' : 'again.differs');
    }

    /** @throws Refused */
    public function forget(WhatIfScenario $one, User $by): void
    {
        $one->isOwnedBy($by) || throw Refused::of('not_yours', status: 403);

        DB::transaction(function () use ($one, $by): void {
            self::decisionsOf($one)->lockForUpdate()->first() === null || throw Refused::of('a_decision_rests_on_it', status: 409);
            $this->trail->log('enterprise.scenario.forgotten', $one, ['name' => $one->name], ['model' => $one->model, 'companies' => $one->companies], actor: $by);
            $one->delete();
        });
    }

    /** Lays it before the board of one of its companies. Asked twice, it is the same question. @throws Refused */
    public function ask(WhatIfScenario $one, LegalEntity $company, User $by): int
    {
        $this->strategy->isOnFor($company) && CompanyAuthority::holdsForEntity($by, P::STRATEGY_VIEW, (int) $company->id) || throw Refused::of('strategy_is_closed', status: 403);

        return DB::transaction(function () use ($one, $company, $by): int {
            // Whoever sits on the board has to be able to open it, so it is shared with those who reach its companies and rights.
            $one->shared || $one->isOwnedBy($by) || throw Refused::of('not_yours', status: 403);
            $one->shared || $one->update(['shared' => true]);
            $decision = $this->board->propose($this->knowledge->of($company), new Proposal('other', Page::word('board.asked', ['title' => ['en' => $one->name, 'ar' => $one->name]]), Severity::MEDIUM, self::origin($one),
                '/what-if?scenario='.$one->id.'&companies='.implode(',', $one->companies), needs: $one->needs), $by);
            $this->trail->log('enterprise.scenario.asked', $one, [], ['legal_entity_id' => (int) $company->id, 'decision' => $decision], actor: $by);

            return (int) $decision;
        });
    }

    public static function origin(WhatIfScenario $one): string
    {
        return 'enterprise.scenario:'.$one->id;
    }

    public static function decisionsOf(WhatIfScenario $one)
    {
        return StrategyDecision::query()->whateverItNeeds()->where('origin_key', hash('sha256', self::origin($one)));
    }

    /** The last day the scenario speaks of: as long as its model runs, else as long as the days its figures are of. */
    private static function ends(Supposed $in, ScenarioModel $model, CarbonImmutable $starts, Asked $ask): CarbonImmutable
    {
        $of = static fn (string $lever): ?int => ! ($value = $in->number($lever)->up())->isKnown() ? null : (int) $value->told(0);

        [$months, $weeks, $days] = [$of('months'), $of('weeks'), $of('days')];

        return ($months !== null ? $starts->addMonthsNoOverflow($months) : $starts->addDays($weeks !== null ? 7 * $weeks : $days ?? $ask->days->days()))->subDay();
    }

    /**
     * @param  array{why: string, lever: ?string, part: ?string, case: ?string, least: ?string, most: ?string}  $one
     * @return array{field: string, said: Said, case: ?Said}
     */
    private static function problem(ScenarioModel $model, array $one): array
    {
        $isKnown = $one['why'] !== 'no_such_lever' && $one['lever'] !== null;

        return ['field' => implode('.', array_filter([$one['case'], $one['part'], $one['lever']])) ?: 'scenario', 'case' => $one['case'] === null ? null : Page::word('cases.'.$one['case']), 'said' => Page::word('refused.'.$one['why'], [
            ...($isKnown ? ['what' => Page::word('levers.'.$model->key().'.'.$one['lever'])] : []), ...($one['least'] === null ? [] : ['least' => $one['least']]), ...($one['most'] === null ? [] : ['most' => $one['most']]),
        ])];
    }
}
