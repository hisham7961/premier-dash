<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Fabric\Authority\NotSettled;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\EnterprisePriceRule;
use App\Models\FabricEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a company says of its prices. Somebody proposes the least an article is sold for, or why a store has another
 * price, and somebody else approves it. It holds as the next version until a later one, its last day, or somebody ends it.
 */
final readonly class PriceRules implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $trail) {}

    /** @param  array{kind: string, article: ?int, store: ?int, amount: ?string, currency: ?string, percent: ?string, reason: string, why: string, until: ?string}  $said */
    public function propose(int $company, array $said, User $by): EnterprisePriceRule
    {
        return DB::transaction(function () use ($company, $said, $by): EnterprisePriceRule {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_price_rules', $company]);
            $said['article'] === null || FabricEntity::query()->where('legal_entity_id', $company)->where('kind', 'product')->whereNull('joined_into_id')->whereKey($said['article'])->exists() || throw new NotSettled(['no_such_article']);
            $said['store'] === null || ConnectSource::query()->where('legal_entity_id', $company)->whereKey($said['store'])->where('state', ConnectSource::GIVEN)->exists() || throw new NotSettled(['no_such_store']);
            $same = EnterprisePriceRule::query()->where('legal_entity_id', $company)->where('kind', $said['kind'])->where('fabric_entity_id', $said['article'])->where('connect_source_id', $said['store']);
            (clone $same)->where('state', EnterprisePriceRule::PROPOSED)->doesntExist() || throw new NotSettled([NotSettled::ALREADY_WAITING]);
            $rule = EnterprisePriceRule::query()->create([
                'legal_entity_id' => $company, 'kind' => $said['kind'], 'fabric_entity_id' => $said['article'], 'connect_source_id' => $said['store'], 'version' => 1 + (int) (clone $same)->max('version'),
                'amount' => $said['amount'], 'currency' => $said['currency'], 'percent' => $said['percent'], 'reason' => $said['reason'], 'why' => trim($said['why']), 'until' => $said['until'], 'proposed_by' => $by->id, 'proposed_at' => now(),
            ])->refresh();
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::ENTERPRISE_PRICE_RULE_CHANGE, $by, self::asked($rule), legalEntityId: $company, subjectType: EnterprisePriceRule::class, subjectId: (int) $rule->id, subjectVersion: (string) $rule->version, note: $rule->why,
            );
            $request === null && throw new NotSettled($problems);
            $rule->update(['approval_id' => $request->id]);

            return $rule;
        });
    }

    /** One that holds is ended by one person: from then on the audit tells the difference again, and nothing is hidden by it. */
    public function end(EnterprisePriceRule $rule, User $by): EnterprisePriceRule
    {
        return DB::transaction(function () use ($rule, $by): EnterprisePriceRule {
            $held = EnterprisePriceRule::query()->lockForUpdate()->findOrFail($rule->id);
            $held->state === EnterprisePriceRule::HOLDS || throw new NotSettled(['answered_already']);
            $held->update(['state' => EnterprisePriceRule::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $this->trail->log('enterprise.price_rule.ended', $held, [], self::named($held), $by);

            return $held;
        });
    }

    /**
     * Those that hold on a day, the ones of an article before the ones of a whole store, and of two alike the higher one first.
     * `about_article` is the article as it stands now: a rule goes on holding for one that was joined to another since.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<EnterprisePriceRule>
     */
    public static function holding(array $companies, string $on): array
    {
        return EnterprisePriceRule::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $companies)->where('state', EnterprisePriceRule::HOLDS)->where(static fn (Builder $its): Builder => $its->whereNull('until')->orWhere('until', '>=', $on))
            ->selectRaw("enterprise_price_rules.*, coalesce((select its.joined_into_id from fabric_entities as its where its.id = fabric_entity_id and its.legal_entity_id = enterprise_price_rules.legal_entity_id and its.state = 'joined'), fabric_entity_id) as about_article")
            ->orderByRaw('fabric_entity_id is null, connect_source_id is null, amount desc nulls last, id')->get()->all();
    }

    /** @return array<string, mixed> everything that was proposed and counts for anything */
    public static function asked(EnterprisePriceRule $rule): array
    {
        return [
            'kind' => $rule->kind, 'rule' => (int) $rule->id, 'version' => $rule->version, 'article' => $rule->fabric_entity_id, 'article_name' => $rule->article?->name, 'store' => $rule->connect_source_id, 'store_name' => $rule->store?->name,
            'amount' => $rule->amount, 'currency' => $rule->currency === null ? null : trim($rule->currency), 'percent' => $rule->percent, 'reason' => $rule->reason, 'until' => $rule->until?->toDateString(), 'why' => $rule->why,
        ];
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $rule = self::behind($request);

        return $rule === null ? [] : [(int) $rule->proposed_by];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $rule = self::behind($request);

        return match (true) {
            $rule === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_KEEP_TERMS, (int) $request->legal_entity_id) => ['not_permitted'],
            $decision === Approval::APPROVED && ($rule->state !== EnterprisePriceRule::PROPOSED || ! ApprovalDigest::matches(self::asked($rule), (string) $request->payload_digest)) => ['state_moved'],
            default => [],
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $rule = self::behind($decided, true);

        if ($rule === null) {
            return;
        }

        if ($decided->isApproved()) {
            EnterprisePriceRule::query()->where('legal_entity_id', $rule->legal_entity_id)->where('kind', $rule->kind)->where('fabric_entity_id', $rule->fabric_entity_id)->where('connect_source_id', $rule->connect_source_id)
                ->where('state', EnterprisePriceRule::HOLDS)->update(['state' => EnterprisePriceRule::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $this->gate->consume(ApprovalOperation::ENTERPRISE_PRICE_RULE_CHANGE, (int) $decided->id, $by, (array) $decided->payload, 'enterprise_price_rule:'.$rule->id);
        }

        $rule->update(['state' => $decided->isApproved() ? EnterprisePriceRule::HOLDS : EnterprisePriceRule::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->trail->log($decided->isApproved() ? 'enterprise.price_rule.approved' : 'enterprise.price_rule.refused', $rule, [], self::named($rule), $by);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $rule = self::behind($request, true);

        if ($rule?->state === EnterprisePriceRule::PROPOSED) {
            $rule->update(['state' => EnterprisePriceRule::WITHDRAWN]);
            $this->trail->log('enterprise.price_rule.withdrawn', $rule, [], self::named($rule), $by);
        }
    }

    private static function behind(Approval $request, bool $lock = false): ?EnterprisePriceRule
    {
        return $request->legal_entity_id === null ? null : EnterprisePriceRule::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn (Builder $its): Builder => $its->lockForUpdate())->find($request->subject_id);
    }

    /** @return array<string, mixed> */
    private static function named(EnterprisePriceRule $rule): array
    {
        return ['legal_entity_id' => (int) $rule->legal_entity_id, 'kind' => $rule->kind, 'article' => $rule->fabric_entity_id, 'store' => $rule->connect_source_id, 'version' => $rule->version, 'reason' => $rule->reason];
    }
}
