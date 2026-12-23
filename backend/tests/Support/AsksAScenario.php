<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * A planning scenario asked over the wire, from the packs that answer it to the reader who asks.
 *
 * Every rule here is invented. The figures are round on purpose, so that an expectation can be
 * worked out on paper, and none of them is any country's.
 */
trait AsksAScenario
{
    use SupersedesAnApprovedRule;

    private function place(string $code, string $name): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => mb_substr($code, 0, 2),
            'name' => $name,
            'name_ar' => $name,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /**
     * Several rules of one subject in one pack, approved one by one and published together.
     *
     * @param  array<string, array{0: string, 1: array<string, mixed>, 2?: array<string, mixed>, 3?: array<string, mixed>}>  $rules  key => [kind, outcome, condition, inputs]
     * @return array<string, LegalRuleVersion>
     */
    private function pack(Jurisdiction $place, string $topic, array $rules): array
    {
        $made = [];
        $last = array_key_last($rules);

        foreach ($rules as $key => $rule) {
            $made[$key] = $this->approvedRule(
                $place,
                $rule[0],
                $rule[1],
                key: $key,
                packCode: $place->code.'.'.$topic,
                topic: $topic,
                expression: $rule[2] ?? ['always' => true],
                inputs: $rule[3] ?? [],
                publish: $key === $last,
            );
        }

        return $made;
    }

    /** A supposed thing a rule reads by name. */
    private function supplied(string $type, array $more = []): array
    {
        return ['type' => $type, 'source' => 'supplied', ...$more];
    }

    /** An entity whose books are this company's. */
    private function entityIn(string $name, Jurisdiction $place, int $companyId, string $currency): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => $place->country_code,
            'jurisdiction_id' => $place->id,
            'functional_currency' => $currency,
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            'link_state' => 'verified',
            'verified_by' => $this->ruleCurator()->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    /** Somebody who may plan and see every figure a plan comes to. */
    private function planner(array $companyIds, array $without = []): User
    {
        return $this->userWith(array_values(array_diff([
            Permissions::DASHBOARD_VIEW,
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_SIMULATIONS,
            Permissions::REPORTS_VIEW_COMBINED,
        ], $without)), $companyIds);
    }

    /**
     * @param  array<string, mixed>  $legal
     * @param  array<string, mixed>  $more
     */
    private function saved(User $author, string $type, array $legal, array $more = [], string $query = ''): int
    {
        static $named = 0;

        $response = $this->actingAs($author)->postJson('/api/v1/legal/simulations'.$query, [
            'name' => 'A plan '.(++$named),
            'scenario_type' => $type,
            'legal_definition' => ['as_of' => '2026-06-15', ...$legal],
            ...$more,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function outcomeOf(User $reader, int $scenario, string $query = ''): TestResponse
    {
        return $this->actingAs($reader)->getJson('/api/v1/legal/simulations/'.$scenario.'/outcome'.$query);
    }

    /**
     * @param  array<string, mixed>  $legal
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function answered(User $author, string $type, array $legal, array $more = [], string $query = ''): array
    {
        return $this->outcomeOf($author, $this->saved($author, $type, $legal, $more, $query), $query)->assertOk()->json('data');
    }

    /**
     * The line one rule version wrote in a list of them.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function lineOf(array $lines, LegalRuleVersion $version, ?string $side = null): array
    {
        foreach ($lines as $line) {
            if ((int) ($line['rule_version_id'] ?? 0) === (int) $version->id && ($side === null || ($line['side'] ?? null) === $side)) {
                return $line;
            }
        }

        self::fail('No line cites rule version '.$version->id.'.');
    }

    /**
     * The content of every table there is, but for the scenario's own two and the request's trail.
     *
     * Every table rather than a list of the ones worth worrying about: a list is what somebody
     * forgets to add the next table to.
     *
     * @return array<string, string> table => digest of its rows
     */
    private function restOfTheWorld(): array
    {
        $own = ['what_if_scenarios', 'what_if_scenario_runs', 'migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'personal_access_tokens', 'user_sessions'];
        $tables = DB::table('pg_tables')->where('schemaname', 'public')->whereNotIn('tablename', $own)->orderBy('tablename')->pluck('tablename');

        return $tables->mapWithKeys(static fn (string $table): array => [
            $table => (string) DB::selectOne('select md5(coalesce(string_agg(t::text, chr(10) order by t::text), \'\')) as digest from "'.$table.'" t')->digest,
        ])->all();
    }
}
