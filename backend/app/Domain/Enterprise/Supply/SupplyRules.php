<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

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
use App\Domain\Intelligence\Economics\BroughtIn;
use App\Domain\Support\ReadOnce;
use App\Models\Approval;
use App\Models\EnterpriseSupplyRule;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a company says of its supply, in versions. How a score is weighed and how a bill is shared out change figures and
 * need a second person. What a store holds is a thing somebody saw, and one person writes it down.
 */
final readonly class SupplyRules implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public const PARTS = ['quality', 'price', 'fulfilment', 'reliability'];

    public const BILLS = ['freight', 'insurance', 'duty', 'clearance', 'handling', 'inland', 'storage', 'inspection', 'tax', 'other'];

    public const DRIVERS = [BroughtIn::BY_QUANTITY, BroughtIn::BY_VALUE, BroughtIn::BY_WEIGHT, BroughtIn::BY_VOLUME, BroughtIn::BY_SHARE];

    public const OF_A_STORE = ['pieces', 'cost_a_month', 'least_days', 'most_days', 'days_to_reach'];

    public function __construct(private ApprovalGate $gate, private AuditLogger $trail) {}

    /**
     * How a kind of bill is shared out here: what was said of this one consignment before what holds for all of them.
     *
     * @return ?array{by: string, shares: array<string, string>, version: int, is_of_one: bool}
     */
    public function dividing(int $company, string $bill, int $source, string $consignment): ?array
    {
        $its = $this->holding($company, EnterpriseSupplyRule::DIVIDING);
        $ofOne = $its[self::ofOne($bill, $source, $consignment)] ?? null;
        $rule = $ofOne ?? $its[$bill] ?? null;

        return $rule === null ? null : ['by' => (string) $rule['says']['by'], 'shares' => (array) ($rule['says']['shares'] ?? []), 'version' => $rule['version'], 'is_of_one' => $ofOne !== null];
    }

    public static function ofOne(string $bill, int $source, string $consignment): string
    {
        return $bill.'@'.$source.'/'.$consignment;
    }

    /** @return ?array{weights: array<string, int>, version: int} null is that nobody approved any */
    public function weights(int $company): ?array
    {
        $rule = $this->holding($company, EnterpriseSupplyRule::SCORE)[''] ?? null;

        return $rule === null ? null : ['weights' => array_map(intval(...), array_intersect_key($rule['says'], array_flip(self::PARTS))), 'version' => $rule['version']];
    }

    /** @return array<string, array{says: array<string, mixed>, version: int}> by the store, `<origin>/<number>` */
    public function stores(int $company): array
    {
        return $this->holding($company, EnterpriseSupplyRule::STORE);
    }

    /** @return array<string, array{says: array<string, mixed>, version: int}> by what it is about */
    private function holding(int $company, string $kind): array
    {
        return ReadOnce::of("supply rules {$company} {$kind}", static fn (): array => EnterpriseSupplyRule::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->where('kind', $kind)->where('state', EnterpriseSupplyRule::HOLDS)
            ->get()->mapWithKeys(static fn (EnterpriseSupplyRule $one): array => [$one->about => ['says' => $one->says, 'version' => $one->version]])->all());
    }

    /** @param  array{kind: string, about: string, says: array<string, mixed>, why: string}  $said */
    public function say(int $company, array $said, User $by): EnterpriseSupplyRule
    {
        return DB::transaction(function () use ($company, $said, $by): EnterpriseSupplyRule {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_supply_rules', $company]);
            $problems = self::problems($company, $said);
            $problems === [] || throw new NotSettled($problems);
            $same = EnterpriseSupplyRule::query()->where('legal_entity_id', $company)->where('kind', $said['kind'])->where('about', $said['about']);
            (clone $same)->where('state', EnterpriseSupplyRule::PROPOSED)->doesntExist() || throw new NotSettled([NotSettled::ALREADY_WAITING]);
            $isSeen = $said['kind'] === EnterpriseSupplyRule::STORE;

            if ($isSeen) {
                (clone $same)->where('state', EnterpriseSupplyRule::HOLDS)->update(['state' => EnterpriseSupplyRule::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            }

            $rule = EnterpriseSupplyRule::query()->create([
                'legal_entity_id' => $company, 'kind' => $said['kind'], 'about' => $said['about'], 'version' => 1 + (int) (clone $same)->max('version'), 'says' => $said['says'], 'why' => trim($said['why']),
                'proposed_by' => $by->id, 'proposed_at' => now(), ...($isSeen ? ['state' => EnterpriseSupplyRule::HOLDS, 'decided_by' => $by->id, 'decided_at' => now()] : []),
            ])->refresh();

            if ($isSeen) {
                $this->trail->log('enterprise.supply_rule.said', $rule, [], self::named($rule), $by);

                return $rule;
            }

            [$request, $why] = $this->gate->request(
                ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE, $by, self::asked($rule), legalEntityId: $company, subjectType: EnterpriseSupplyRule::class, subjectId: (int) $rule->id, subjectVersion: (string) $rule->version, note: $rule->why,
            );
            $request === null && throw new NotSettled($why);
            $rule->update(['approval_id' => $request->id]);

            return $rule;
        });
    }

    /** Ended by one person: the figures go back to what the bill says itself, or say again that nobody approved anything. */
    public function end(EnterpriseSupplyRule $rule, User $by): EnterpriseSupplyRule
    {
        return DB::transaction(function () use ($rule, $by): EnterpriseSupplyRule {
            $held = EnterpriseSupplyRule::query()->lockForUpdate()->findOrFail($rule->id);
            $held->state === EnterpriseSupplyRule::HOLDS || throw new NotSettled(['answered_already']);
            $held->update(['state' => EnterpriseSupplyRule::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $this->trail->log('enterprise.supply_rule.ended', $held, [], self::named($held), $by);

            return $held;
        });
    }

    /**
     * @param  array{kind: string, about: string, says: array<string, mixed>, why: string}  $said
     * @return list<string>
     */
    private static function problems(int $company, array $said): array
    {
        [$about, $says] = [$said['about'], $said['says']];

        if ($said['kind'] === EnterpriseSupplyRule::SCORE) {
            return array_sum(array_map(intval(...), array_intersect_key($says, array_flip(self::PARTS)))) === 100 ? [] : ['parts_are_not_a_hundred'];
        }

        if ($said['kind'] === EnterpriseSupplyRule::STORE) {
            return Stock::knowsStore($company, $about) ? (($says['least_days'] ?? 0) > ($says['most_days'] ?? PHP_INT_MAX) ? ['least_is_more_than_most'] : []) : ['no_such_store'];
        }

        [$bill, $one] = explode('@', $about, 2) + [1 => null];
        $lines = $one === null ? null : self::linesOf($company, $one);

        return match (true) {
            ! in_array($bill, self::BILLS, true) => ['no_such_bill'],
            $one !== null && $lines === null => ['no_such_consignment'],
            $says['by'] !== BroughtIn::BY_SHARE => [],
            $one === null => ['shares_are_of_one_consignment'],
            array_diff($lines ?? [], array_map(strval(...), array_keys($says['shares'] ?? []))) !== [] || array_diff(array_map(strval(...), array_keys($says['shares'] ?? [])), $lines ?? []) !== [] => ['shares_miss_an_article'],
            ! array_reduce($says['shares'] ?? [], static fn (BigDecimal $sum, mixed $part): BigDecimal => $sum->plus((string) $part), BigDecimal::zero())->isEqualTo(100) => ['parts_are_not_a_hundred'],
            default => [],
        };
    }

    /** @return ?list<string> its articles by their key; null where the company has no such consignment */
    private static function linesOf(int $company, string $one): ?array
    {
        $names = self::articlesOf($company, $one);

        return $names === null ? null : array_map(strval(...), array_keys($names));
    }

    /** @return ?array<string, string> what each article of it is called, by the key of its line; null where the company has no such consignment */
    public static function articlesOf(int $company, string $one): ?array
    {
        [$source, $key] = explode('/', $one, 2) + [1 => ''];
        $id = ctype_digit($source) && strlen($source) < 18 ? DB::table('fabric_freights')->where('legal_entity_id', $company)->where('connect_source_id', (int) $source)->where('key', $key)->whereNull('gone_at')->value('id') : null;

        return $id === null ? null : DB::table('fabric_freight_lines')->where('legal_entity_id', $company)->where('parent_id', $id)->orderBy('id')->get(['key', 'sku'])->mapWithKeys(static fn (object $line): array => ['k'.$line->key => (string) ($line->sku ?? $line->key)])->all();
    }

    /** @return array<string, mixed> everything that was proposed and counts for anything, and by which names a person knows it */
    public static function asked(EnterpriseSupplyRule $rule): array
    {
        [$bill, $one] = explode('@', $rule->about, 2) + [1 => null];
        $names = $one === null ? [] : self::articlesOf((int) $rule->legal_entity_id, $one) ?? [];

        return [
            'kind' => $rule->kind, 'rule' => (int) $rule->id, 'version' => $rule->version, 'about' => $rule->about, 'says' => $rule->says, 'why' => $rule->why, 'bill' => $rule->kind === EnterpriseSupplyRule::DIVIDING ? $bill : null,
            'consignment' => $one === null ? null : explode('/', $one, 2)[1] ?? $one, 'shares' => array_map(static fn (string $line, mixed $part): array => ['article' => $names[$line] ?? $line, 'part' => (string) $part], array_map(strval(...), array_keys($rule->says['shares'] ?? [])), $rule->says['shares'] ?? []),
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
            $decision === Approval::APPROVED && ($rule->state !== EnterpriseSupplyRule::PROPOSED || ! ApprovalDigest::matches(self::asked($rule), (string) $request->payload_digest)) => ['state_moved'],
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
            EnterpriseSupplyRule::query()->where('legal_entity_id', $rule->legal_entity_id)->where('kind', $rule->kind)->where('about', $rule->about)
                ->where('state', EnterpriseSupplyRule::HOLDS)->update(['state' => EnterpriseSupplyRule::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $this->gate->consume(ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE, (int) $decided->id, $by, (array) $decided->payload, 'enterprise_supply_rule:'.$rule->id);
        }

        $rule->update(['state' => $decided->isApproved() ? EnterpriseSupplyRule::HOLDS : EnterpriseSupplyRule::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->trail->log($decided->isApproved() ? 'enterprise.supply_rule.approved' : 'enterprise.supply_rule.refused', $rule, [], self::named($rule), $by);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $rule = self::behind($request, true);

        if ($rule?->state === EnterpriseSupplyRule::PROPOSED) {
            $rule->update(['state' => EnterpriseSupplyRule::WITHDRAWN]);
            $this->trail->log('enterprise.supply_rule.withdrawn', $rule, [], self::named($rule), $by);
        }
    }

    private static function behind(Approval $request, bool $lock = false): ?EnterpriseSupplyRule
    {
        return $request->legal_entity_id === null ? null : EnterpriseSupplyRule::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn (Builder $its): Builder => $its->lockForUpdate())->find($request->subject_id);
    }

    /** @return array<string, mixed> */
    private static function named(EnterpriseSupplyRule $rule): array
    {
        return ['legal_entity_id' => (int) $rule->legal_entity_id, 'kind' => $rule->kind, 'about' => $rule->about, 'version' => $rule->version];
    }
}
