<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Supply;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Supply\Lying;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Supply\StockDifferences;
use App\Domain\Enterprise\Supply\SupplyRules;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Intelligence\Supply\SupplierScore;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Supply\LookAtStockRequest;
use App\Http\Requests\Enterprise\Supply\SaySupplyRuleRequest;
use App\Http\Support\Refusal;
use App\Models\EnterpriseStockLook;
use App\Models\EnterpriseSupplyRule;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What a company says of its stores, of its suppliers' score and of the bills of a consignment, and what a difference in stock was. */
final class SupplyRulesController extends Controller
{
    private const int MOST = 200;

    public function __construct(private readonly EnterpriseScope $scope, private readonly SupplyRules $rules, private readonly StockDifferences $differences, private readonly Stock $stock, private readonly Rates $rates) {}

    public function index(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;
        $stores = $this->stores($company, $request);
        $rules = EnterpriseSupplyRule::query()->where('legal_entity_id', $company)->with(['proposedBy:id,name', 'decidedBy:id,name'])->orderByRaw("case state when 'proposed' then 0 when 'holds' then 1 else 2 end")->orderByDesc('id')->limit(self::MOST)->get();

        return response()->json(['data' => $rules->map(static fn (EnterpriseSupplyRule $one): array => self::told($one, $stores))->all(), 'meta' => [
            'may_say' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_KEEP_TERMS, $company), 'currency' => $this->rates->ownOf($company), 'usual_weights' => SupplierScore::USUAL,
            'kinds' => self::choices('rules.kinds', EnterpriseSupplyRule::KINDS), 'bills' => self::choices('costs', SupplyRules::BILLS), 'drivers' => self::choices('rules.drivers', SupplyRules::DRIVERS), 'parts' => self::choices('suppliers.part', SupplyRules::PARTS),
            'of_a_store' => self::choices('rules.of_a_store', SupplyRules::OF_A_STORE), 'stores' => array_map(static fn (string $store, string $name): array => ['value' => $store, 'title' => $name], array_keys($stores), $stores),
        ]]);
    }

    /** Consignments a bill can be divided for on its own, by a part of their number, each with its articles. */
    public function consignments(Request $request): JsonResponse
    {
        $asked = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $company = (int) $this->scope->company()->id;
        $found = DB::table('fabric_freights')->where('legal_entity_id', $company)->whereNull('gone_at')->when($asked['search'] ?? null, static fn (object $its, string $part): object => $its->where('key', 'ilike', '%'.addcslashes($part, '\\%_').'%'))
            ->orderByDesc('on_day')->orderByDesc('id')->limit(20)->get(['connect_source_id', 'key']);

        return response()->json(['data' => $found->map(static function (object $one) use ($company): array {
            $articles = SupplyRules::articlesOf($company, $at = $one->connect_source_id.'/'.$one->key) ?? [];

            return ['value' => $at, 'title' => (string) $one->key, 'articles' => array_map(static fn (string $line, string $name): array => ['value' => $line, 'title' => $name], array_map(strval(...), array_keys($articles)), $articles)];
        })->all()]);
    }

    public function say(SaySupplyRuleRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): array => $this->one($this->rules->say((int) $this->scope->company()->id, $request->said(), $request->user()), $request), 201);
    }

    public function end(Request $request, int $entity, EnterpriseSupplyRule $rule): JsonResponse
    {
        return $this->unlessNotSettled(fn (): array => $this->one($this->rules->end($rule, $request->user()), $request));
    }

    public function differences(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;

        return response()->json(['data' => array_map(static fn (array $one): array => [
            'article' => $one['thing'], 'name' => $one['name'], 'counted' => $one['counted'], 'in_books' => $one['in_books'], 'more' => $one['more'], 'counted_on' => $one['counted_on'], 'look' => $one['look'] === null ? null : self::looked($one['look']),
        ], array_slice($this->differences->of([$company]), 0, self::MOST)), 'meta' => ['compared' => $this->differences->compared([$company]), 'may_look' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_RECONCILE, $company), 'found' => self::choices('rules.found', EnterpriseStockLook::FOUND)]]);
    }

    public function look(LookAtStockRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): array => self::looked($this->differences->look((int) $this->scope->company()->id, $request->said(), $request->user())->load('lookedBy:id,name')), 201);
    }

    /** @param  Closure(): array<string, mixed>  $does */
    private function unlessNotSettled(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (NotSettled $not) {
            return Refusal::because($not->problems, 'enterprise_supply', array_intersect($not->problems, ['answered_already', 'counted_again', 'looked_already', NotSettled::ALREADY_WAITING]) === [] ? 422 : 409);
        }
    }

    /** @return array<string, string> the name of every store by its number */
    private function stores(int $company, Request $request): array
    {
        $names = [];

        foreach ($this->stock->of([$company], CompanyAuthority::holdsForEntity($request->user(), Permissions::INVENTORY_VIEW, $company)) as $one) {
            /** @var Lying $one */
            $names[$one->store] = $one->storeName;
        }

        return $names;
    }

    /** @return array<string, mixed> */
    private function one(EnterpriseSupplyRule $rule, Request $request): array
    {
        return self::told($rule->refresh()->load(['proposedBy:id,name', 'decidedBy:id,name']), $this->stores((int) $rule->legal_entity_id, $request));
    }

    /**
     * @param  list<string>  $all
     * @return list<array{value: string, title: Said}>
     */
    private static function choices(string $what, array $all): array
    {
        return array_map(static fn (string $one): array => self::word($what, $one), $all);
    }

    /** @return array{value: string, title: Said} */
    private static function word(string $what, string $one): array
    {
        return ['value' => $one, 'title' => Said::of("enterprise_supply.{$what}.{$one}")];
    }

    /** @return array<string, mixed> */
    private static function looked(EnterpriseStockLook $one): array
    {
        return ['id' => (int) $one->id, 'found' => self::word('rules.found', $one->found), 'note' => $one->note, 'by' => $one->lookedBy?->name, 'at' => $one->looked_at?->toIso8601String()];
    }

    /**
     * @param  array<string, string>  $stores
     * @return array<string, mixed>
     */
    private static function told(EnterpriseSupplyRule $rule, array $stores): array
    {
        $asked = SupplyRules::asked($rule);
        $isOf = static fn (string $kind): bool => $rule->kind === $kind;

        return [
            'id' => (int) $rule->id, 'kind' => self::word('rules.kinds', $rule->kind), 'state' => self::word('rules.states', $rule->state), 'version' => $rule->version, 'why' => $rule->why,
            'store' => $isOf(EnterpriseSupplyRule::STORE) ? ['value' => $rule->about, 'title' => $stores[$rule->about] ?? $rule->about] : null, 'bill' => $asked['bill'] === null ? null : self::word('costs', $asked['bill']), 'consignment' => $asked['consignment'],
            'by' => $isOf(EnterpriseSupplyRule::DIVIDING) ? self::word('rules.drivers', (string) $rule->says['by']) : null, 'shares' => $asked['shares'],
            'says' => $isOf(EnterpriseSupplyRule::DIVIDING) ? [] : array_map(static fn (string $key, mixed $of): array => [...self::word($isOf(EnterpriseSupplyRule::STORE) ? 'rules.of_a_store' : 'suppliers.part', $key), 'is' => (string) $of], array_map(strval(...), array_keys($rule->says)), $rule->says),
            'proposed_by' => $rule->proposedBy?->name, 'proposed_at' => $rule->proposed_at?->toIso8601String(), 'decided_by' => $rule->decidedBy?->name, 'decided_at' => $rule->decided_at?->toIso8601String(), 'approval_id' => $rule->state === EnterpriseSupplyRule::PROPOSED ? $rule->approval_id : null,
        ];
    }
}
