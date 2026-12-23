<?php

declare(strict_types=1);

use App\Domain\Approvals\ApprovalDigest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Money somebody plans and what somebody decides to buy are decided where every other approval is.
 *
 * Both were decided on their own row alone. They keep that row, and it now names the approval behind it:
 * who asked, for exactly what, and who answered. What was decided before has none and stands as it did.
 *
 * A plan that nobody has answered yet waits, so its request is raised here with what was entered, by
 * whoever entered it and at the time they did.
 */
return new class extends Migration
{
    private const TABLES = ['cash_flow_assumptions', 'reorder_decisions'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} add column approval_id bigint references approvals (id) on delete set null");
        }

        // A plan is asked about by one request, and one answer about a product is written down once.
        DB::statement('create unique index cash_flow_assumptions_approval_id_unique on cash_flow_assumptions (approval_id) where approval_id is not null');
        DB::statement('create unique index reorder_decisions_approval_id_status_unique on reorder_decisions (approval_id, status) where approval_id is not null');

        DB::table('cash_flow_assumptions')->where('status', 'proposed')->orderBy('id')->each(static function (object $plan): void {
            $asked = [
                'plan_id' => (int) $plan->id,
                'company_id' => (int) $plan->company_id,
                'direction' => (string) $plan->direction,
                'label' => (string) $plan->label,
                'amount' => (string) $plan->amount,
                'currency' => (string) $plan->currency,
                'expected_on' => substr((string) $plan->expected_on, 0, 10),
                'pays_for' => $plan->pays_for ?? null,
                'note' => $plan->note,
            ];
            $digest = ApprovalDigest::of($asked);
            $at = $plan->created_at ?? now();

            $request = DB::table('approvals')->insertGetId([
                'operation' => 'finance.planned_cash.approve',
                'subject_type' => 'App\Models\CashFlowAssumption',
                'subject_id' => $plan->id,
                'scope_kind' => 'company',
                'company_id' => $plan->company_id,
                'payload' => json_encode($asked, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'payload_digest' => $digest,
                'status' => 'pending',
                'requested_by' => $plan->created_by,
                'requested_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            DB::table('approval_events')->insert([
                'approval_id' => $request, 'action' => 'requested', 'to_status' => 'pending',
                'payload_digest' => $digest, 'actor_id' => $plan->created_by, 'occurred_at' => $at,
            ]);
            DB::table('cash_flow_assumptions')->where('id', $plan->id)->update(['approval_id' => $request]);
        });
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} drop column if exists approval_id");
        }

        // A plan that waits is asked about again on the way forward. What was answered stays on record, and so
        // does a purchase somebody asked about, because nothing would ask about it again.
        DB::table('approvals')->where('operation', 'finance.planned_cash.approve')->where('status', 'pending')->delete();
    }
};
