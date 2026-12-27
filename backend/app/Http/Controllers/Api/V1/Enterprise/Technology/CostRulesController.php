<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Technology;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Technology\CostRules;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\Told;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Technology\ProposeCostRuleRequest;
use App\Http\Support\Refusal;
use App\Models\EnterpriseCostRule;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Whose a cost of a service is, and by what costs that several share are divided. Proposed by one person and approved by another. */
final class CostRulesController extends Controller
{
    private const int MOST = 200;

    /** What can be chosen is what was told in so many days. */
    private const int DAYS = 90;

    private const array PEOPLE = ['project:id,name', 'proposedBy:id,name', 'decidedBy:id,name'];

    public function __construct(private readonly EnterpriseScope $scope, private readonly CostRules $rules) {}

    public function index(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;
        $rules = EnterpriseCostRule::query()->where('legal_entity_id', $company)->with(self::PEOPLE)->orderByRaw("case state when 'proposed' then 0 when 'holds' then 1 else 2 end")->orderByDesc('id')->limit(self::MOST)->get();
        $days = DateRange::of(now()->subDays(self::DAYS)->toDateString(), now()->toDateString());
        $lines = static fn () => Told::rows(ToldSources::COST_LINES, $company, $days);
        $plain = static fn (?iterable $all): array => array_map(static fn (string $one): array => ['value' => $one, 'title' => $one], [...($all ?? [])]);

        return response()->json(['data' => $rules->map(static fn (EnterpriseCostRule $one): array => self::told($one))->all(), 'meta' => [
            'may_propose' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_PLAN_BUDGETS, $company),
            'projects' => array_map(static fn (int $id, string $name): array => ['value' => $id, 'title' => $name], array_keys($names = Projects::of($company)->names), $names),
            'labels' => array_map(static fn (object $one): array => ['value' => $one->tag."\n".$one->value, 'title' => $one->tag.' = '.$one->value], $lines()?->whereNull('f.project_key')->crossJoin(DB::raw('lateral jsonb_each_text(f.tags) as mark'))->selectRaw('mark.key as tag, mark.value as value')->distinct()->orderByRaw('1, 2')->limit(self::MOST)->get()->all() ?? []),
            'services' => $plain($lines()?->distinct()->orderBy('f.service')->limit(self::MOST)->pluck('f.service')),
            'categories' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_tech.categories.'.$one)], $lines()?->distinct()->orderBy('f.category')->pluck('f.category')->all() ?? []),
            'measures' => $plain(Told::rows(ToldSources::USAGE_DAYS, $company, $days)?->distinct()->orderBy('f.measure')->limit(self::MOST)->pluck('f.measure')),
            'grows' => self::choices('grows', EnterpriseCostRule::GROWS), 'divided_by' => self::choices('divided_by', EnterpriseCostRule::DIVIDED_BY),
        ]]);
    }

    public function propose(ProposeCostRuleRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): EnterpriseCostRule => $this->rules->propose((int) $this->scope->company()->id, $request->said(), $request->user()), 201);
    }

    public function end(Request $request, int $entity, EnterpriseCostRule $rule): JsonResponse
    {
        return $this->unlessNotSettled(fn (): EnterpriseCostRule => $this->rules->end($rule, $request->user()));
    }

    /** @param  Closure(): EnterpriseCostRule  $does */
    private function unlessNotSettled(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => self::told($does()->refresh()->load(self::PEOPLE))], $status);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_tech', array_intersect($not->problems, ['answered_already', NotSettled::ALREADY_WAITING]) === [] ? 422 : 409);
        }
    }

    /**
     * @param  list<string>  $all
     * @return list<array{value: string, title: Said}>
     */
    private static function choices(string $what, array $all): array
    {
        return array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of("enterprise_tech.rules.{$what}.{$one}")], $all);
    }

    /** @return array<string, mixed> */
    private static function told(EnterpriseCostRule $rule): array
    {
        $word = static fn (string $what, ?string $one): ?array => $one === null ? null : ['value' => $one, 'title' => Said::of("enterprise_tech.rules.{$what}.{$one}")];
        $projects = Projects::of((int) $rule->legal_entity_id);
        $project = $rule->fabric_entity_id === null ? null : $projects->now((int) $rule->fabric_entity_id);
        // The database keeps no order of them: whoever bears most stands first.
        $shares = $rule->shares ?? [];
        uksort($shares, static fn (int|string $one, int|string $other): int => BigDecimal::of($shares[$other])->compareTo($shares[$one]) ?: (int) $one <=> (int) $other);

        return [
            'id' => (int) $rule->id, 'kind' => $word('kinds', $rule->kind), 'state' => ['value' => $rule->state, 'title' => Said::of('enterprise_tech.said_states.'.$rule->state)], 'version' => $rule->version,
            'about' => match (true) {
                $rule->tag !== null => Said::of('enterprise_tech.rules.about_label', ['label' => $rule->tag.' = '.$rule->value]),
                $rule->service !== null => Said::of('enterprise_tech.rules.about_service', ['service' => $rule->service]),
                $rule->category !== null => Said::of('enterprise_tech.rules.about_category', ['category' => Said::of('enterprise_tech.categories.'.$rule->category)]),
                default => Said::of('enterprise_tech.rules.about_all'),
            },
            'project' => $project === null ? null : ['id' => $project, 'name' => $projects->names[$project] ?? $rule->project?->name], 'grows' => $word('grows', $rule->grows), 'divided_by' => $word('divided_by', $rule->divided_by), 'measure' => $rule->measure,
            'shares' => $rule->shares === null ? null : array_map(static fn (int|string $project, int|string $weight): array => ['name' => $projects->names[$projects->now((int) $project)] ?? '#'.$project, 'weight' => (string) $weight], array_keys($shares), $shares),
            'from_day' => $rule->from_day->toDateString(), 'until_day' => $rule->until_day?->toDateString(), 'why' => $rule->why, 'proposed_by' => $rule->proposedBy?->name, 'proposed_at' => $rule->proposed_at?->toIso8601String(), 'decided_by' => $rule->decidedBy?->name, 'decided_at' => $rule->decided_at?->toIso8601String(),
            'approval_id' => $rule->state === EnterpriseCostRule::PROPOSED ? $rule->approval_id : null,
        ];
    }
}
