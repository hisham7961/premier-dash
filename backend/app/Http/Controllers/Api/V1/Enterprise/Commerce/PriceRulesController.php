<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Commerce;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Commerce\PriceRules;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Commerce\ProposePriceRuleRequest;
use App\Http\Support\Refusal;
use App\Models\ConnectSource;
use App\Models\EnterprisePriceRule;
use App\Models\FabricEntity;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The least an article is sold for, and why a store has another price. No price anywhere is changed by it. */
final class PriceRulesController extends Controller
{
    private const int MOST = 200;

    public function __construct(private readonly EnterpriseScope $scope, private readonly PriceRules $rules) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->scope->company();
        $rules = EnterprisePriceRule::query()->where('legal_entity_id', $company->id)->with(['article:id,name', 'store:id,name', 'proposedBy:id,name', 'decidedBy:id,name'])
            ->orderByRaw("case state when 'proposed' then 0 when 'holds' then 1 else 2 end")->orderByDesc('id')->limit(self::MOST)->get();

        return response()->json(['data' => $rules->map(self::told(...))->all(), 'meta' => [
            'may_propose' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_KEEP_TERMS, (int) $company->id), 'currency' => FigureNow::currencyOf($company),
            'kinds' => self::choices('kinds', EnterprisePriceRule::KINDS), 'reasons' => self::choices('reasons', EnterprisePriceRule::REASONS),
            'stores' => ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->whereIn('kind', ['store', 'marketplace'])->orderBy('name')->get(['id', 'name'])->map(static fn (ConnectSource $one): array => ['value' => (int) $one->id, 'title' => $one->name])->all(),
        ]]);
    }

    /** The articles a rule can be about, by a part of their name, or one by its number. */
    public function articles(Request $request): JsonResponse
    {
        $asked = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'id' => ['nullable', 'integer', 'min:1']]);
        $found = FabricEntity::query()->where('legal_entity_id', $this->scope->company()->id)->where('kind', 'product')->whereNull('joined_into_id')->whereNotNull('name')
            ->when($asked['id'] ?? null, static fn (Builder $its, mixed $id): Builder => $its->whereKey((int) $id))
            ->when($asked['search'] ?? null, static fn (Builder $its, string $part): Builder => $its->where('name', 'ilike', '%'.addcslashes($part, '\\%_').'%'))->orderBy('name')->orderBy('id')->limit(20)->get(['id', 'name']);

        return response()->json(['data' => $found->map(static fn (FabricEntity $one): array => ['value' => (int) $one->id, 'title' => $one->name])->all()]);
    }

    public function propose(ProposePriceRuleRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): EnterprisePriceRule => $this->rules->propose((int) $this->scope->company()->id, $request->said(), $request->user()), 201);
    }

    public function end(Request $request, int $entity, EnterprisePriceRule $rule): JsonResponse
    {
        return $this->unlessNotSettled(fn (): EnterprisePriceRule => $this->rules->end($rule, $request->user()));
    }

    /** @param  Closure(): EnterprisePriceRule  $does */
    private function unlessNotSettled(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => self::told($does()->refresh()->load(['article:id,name', 'store:id,name', 'proposedBy:id,name', 'decidedBy:id,name']))], $status);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_commerce', array_intersect($not->problems, ['answered_already', NotSettled::ALREADY_WAITING]) === [] ? 422 : 409);
        }
    }

    /**
     * @param  list<string>  $all
     * @return list<array{value: string, title: Said}>
     */
    private static function choices(string $what, array $all): array
    {
        return array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of("enterprise_commerce.rules.{$what}.{$one}")], $all);
    }

    /** @return array<string, mixed> */
    private static function told(EnterprisePriceRule $rule): array
    {
        $word = static fn (string $what, string $one): array => ['value' => $one, 'title' => Said::of("enterprise_commerce.rules.{$what}.{$one}")];

        return [
            'id' => (int) $rule->id, 'kind' => $word('kinds', $rule->kind), 'state' => $word('states', $rule->state), 'version' => $rule->version,
            'article' => $rule->fabric_entity_id === null ? null : ['id' => $rule->fabric_entity_id, 'name' => $rule->article?->name], 'store' => $rule->connect_source_id === null ? null : ['id' => $rule->connect_source_id, 'name' => $rule->store?->name],
            'amount' => $rule->amount === null ? null : Metric::ok(Money::fromDatabase($rule->amount, trim((string) $rule->currency))), 'percent' => $rule->percent === null ? null : rtrim(rtrim((string) $rule->percent, '0'), '.'),
            'reason' => $word('reasons', $rule->reason), 'why' => $rule->why, 'until' => $rule->until?->toDateString(), 'proposed_by' => $rule->proposedBy?->name, 'proposed_at' => $rule->proposed_at?->toIso8601String(),
            'decided_by' => $rule->decidedBy?->name, 'decided_at' => $rule->decided_at?->toIso8601String(), 'approval_id' => $rule->state === EnterprisePriceRule::PROPOSED ? $rule->approval_id : null,
        ];
    }
}
