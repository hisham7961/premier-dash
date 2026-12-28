<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Companies of the connected center whose every table is filled, with the same keys, names, codes and amounts in each.
 *
 * The records of one company get their numbers from the same place on in every table, as `FillsTheCenter` does it for the
 * strategic center: a number of an address leads to a record of that company whichever table it is looked up in. Nobody
 * lists tables or addresses. The first come from the database by `EnterpriseRecords`, the second from the router.
 */
trait FillsEveryCompany
{
    use EnterpriseWorld;
    use FillsTheCenter;

    /** Where the numbers of each company begin. */
    private const FROM = ['ours' => 100_000, 'ownBooks' => 200_000, 'theirs' => 300_000];

    /** @return list<string> every right there is */
    private static function everyRight(): array
    {
        return array_keys(Permissions::catalogue());
    }

    /** The connected center, opened for everybody of the world with every right there is; what an adviser may do stays what it is. */
    private function openTheEnterpriseToEveryRight(): void
    {
        $this->openTheEnterprise(array_values(array_diff(self::everyRight(), [Permissions::STRATEGY_VIEW, Permissions::ENTERPRISE_VIEW, Permissions::REPORTS_VIEW_COMBINED])));
    }

    /** One row in every table of the center, and what stands of it in the tables everybody shares. */
    private function fillCompany(string $which): void
    {
        /** @var LegalEntity $company */
        $company = $this->{$which};

        foreach (self::numberedTables() as $table) {
            DB::statement("select setval(pg_get_serial_sequence('{$table}', 'id'), ".self::FROM[$which].')');
        }

        $by = $this->owner;
        DB::table('enterprise_switches')->where('legal_entity_id', $company->id)->delete();
        InventedAgreements::inForce($company, $by, $this->insider, 'rebate', 'Invented rebate of 5% of what is bought in a year.', ['steps' => [['from' => '10', 'percent' => '5']], 'on' => 'whole', 'measure' => 'amount', 'currency' => 'KWD']);
        DB::table('report_exports')->insert(['user_id' => $by->id, 'report_key' => 'enterprise_view', 'format' => 'csv', 'filters' => '{}', 'download_token' => Str::random(48), 'created_at' => now(), 'updated_at' => now()]);
        EnterpriseRecords::makeFor($company, $by, 'invented');
        // It is on and works, whatever a row that was made out of the catalogue says.
        $this->turnTheEnterprise(true, $company);
        DB::table('connect_stops')->where('legal_entity_id', $company->id)->update(['lifted_at' => now()->subYear(), 'lifted_by' => $by->id]);

        // An account of a connector that is there, and an order that goes by the number every company has.
        DB::table('connect_accounts')->where('legal_entity_id', $company->id)->update(['provider' => 'stripe', 'manifest_version' => 1]);
        // Of a dataset there is: the oldest row of each table, since some may stand but once for a dataset.
        foreach (['fabric_trust_targets', 'connect_streams', 'connect_imports', 'fabric_conflicts', 'fabric_drifts'] as $table) {
            DB::table($table)->where('legal_entity_id', $company->id)->where('id', self::FROM[$which] + 1)->update(['dataset' => 'orders']);
        }

        DB::table('connect_secrets')->whereIn('connect_account_id', DB::table('connect_accounts')->select('id')->where('legal_entity_id', $company->id))->update(['sealed' => Crypt::encryptString('invented')]);
        DB::table('fabric_orders')->where('legal_entity_id', $company->id)->update(['key' => self::SAME_ORDER]);

        foreach (ApprovalOperation::keys() as $operation) {
            str_starts_with($operation, 'enterprise.') && DB::table('approvals')->insert([
                'operation' => $operation, 'payload' => json_encode(['title' => 'by_hand', 'why' => 'Invented.', 'is_so' => true]), 'payload_digest' => str_repeat('a', 64), 'scope_kind' => 'legal_entity', 'legal_entity_id' => $company->id,
                'subject_type' => (new ConnectSource)->getMorphClass(), 'subject_id' => self::FROM[$which] + 1, 'requested_by' => $this->insider->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // What a guardian saw, by which an alert of the control tower goes.
        $its = ['legal_entity_id' => $company->id, 'guardian' => 'finance'];
        DB::table('strategy_guardians')->insertOrIgnore($its + ['cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('strategy_incidents')->insert($its + [
            'guardian_id' => DB::table('strategy_guardians')->where($its)->value('id'), 'cause' => 'invented', 'key' => str_repeat('a', 64), 'severity' => 'high', 'first_severity' => 'high', 'urgency' => 'soon', 'direction' => 'down', 'state' => 'open',
            'titled' => '{"key":"enterprise_assure.as_told","with":{"what":"Invented"}}', 'told' => '{"key":"enterprise_assure.as_told","with":{"what":"Invented"}}', 'confidence' => '{"level":"high","because":[]}', 'detectors' => '["invented"]', 'digest' => str_repeat('a', 64), 'on_day' => now()->toDateString(), 'needs' => '[]',
            'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // A question of what-if is told whose it is by the companies it is about, and shared with whoever may see them.
        DB::table('what_if_scenarios')->insert([
            'user_id' => ['ours' => $this->insider, 'ownBooks' => $by, 'theirs' => $this->stranger][$which]->id, 'name' => 'Invented', 'definition' => '{}', 'shared' => true, 'model' => 'commerce', 'model_version' => 1, 'companies' => json_encode([(int) $company->id]), 'currency' => 'KWD', 'needs' => '[]',
            'starts_on' => '2027-07-01', 'ends_on' => '2027-07-31', 'ground_from' => '2027-04-01', 'ground_to' => '2027-06-30', 'ground' => '{}', 'assumed' => '{}', 'result' => '{}', 'digest' => str_repeat('a', 64), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<string> */
    private static function numberedTables(): array
    {
        static $tables = null;

        return $tables ??= array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => (preg_match('/^(?:connect|fabric|enterprise|budget)_/', $table) === 1 || in_array($table, ['tasks', 'approvals', 'strategy_incidents', 'legal_documents', 'legal_document_extractions', 'what_if_scenarios', 'report_exports'], true))
                && Schema::hasColumn($table, 'id') && ! in_array(Schema::getColumnType($table, 'id'), ['uuid', 'varchar'], true)
                && DB::scalar('select pg_get_serial_sequence(?, ?)', [$table, 'id']) !== null,
        ));
    }

    /** @return list<array{0: string, 1: string, 2: Route, 3: list<string>}> as `addressesOf()`, of the whole center */
    private static function everyAddress(): array
    {
        return self::addressesOf('', 'enterprise');
    }

    /** @param  array<string, int>  $numbers  an address about one company, whether it names it in its path or beside it */
    private function hereAt(Route $route, array $numbers): string
    {
        return self::at($route, $numbers + ['entity' => (int) $this->ours->id]).(str_starts_with($route->uri(), 'api/v1/enterprise/views') ? '?companies='.$this->ours->id : '');
    }
}
