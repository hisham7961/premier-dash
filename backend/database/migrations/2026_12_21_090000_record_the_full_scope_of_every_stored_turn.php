<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V3 §42: *"Every conversation and stored message must retain: workspace scope; user identity;
 * authorized connection scope; company scope; relevant entity scope; data classification; tool
 * evidence scope."*
 *
 * Four of those seven were already on the row: the user (`user_id`), the company scope
 * (`company_ids`, on the conversation and repeated on every turn), the entity scope
 * (`asked_about`) and the tool evidence (`evidence`). Three were not, and each is missing for a
 * different reason worth stating.
 *
 * **The connection scope.** V3 runs several independent Odoo connections, and a company id
 * implies its connection only while that company row exists. When a connection is removed its
 * companies go with it, and a stored turn is then a set of integers nothing resolves — correct
 * by accident, since the reader's current scope cannot contain them either, but unreadable as
 * an audit record. Writing the connections down says which mirror an answer was read from, and
 * lets a read refuse a turn whose connection is now disabled even while its companies remain.
 *
 * **The classification.** The outbound policy decides, per answer, how far the data in it may
 * travel. That decision was recorded per tool inside `evidence` and nowhere as a property of
 * the turn, so nothing could ask the plain question *how sensitive is this stored answer* —
 * which is the question any later export, retention rule or privacy review starts from.
 *
 * **The permissions the answer rested on.** Re-authorisation checked companies only. A reader
 * who keeps every company but loses `finance.view_profit` could still read an old answer
 * stating a margin, because the only thing between them and it was a company check that still
 * passed. §42 asks for *"Revalidate current permissions when retrieving historical content"*,
 * and permissions cannot be recovered from the prose afterwards: they have to be written down
 * when the tools run. Stored as the permissions the tools that actually ran required — not as
 * the reader's permissions at the time, which would record what they could have asked rather
 * than what the answer needed.
 *
 * All three are nullable and backfilled where the backfill is honest. The connection scope can
 * be recovered from the companies, so it is. A classification and a permission list cannot be
 * recovered from anything, so old turns keep null, and the read path treats null as *not
 * recorded* rather than as *nothing required*.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->json('connection_ids')->nullable()->after('company_ids');
        });

        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->json('connection_ids')->nullable()->after('company_ids');
            // The outbound classification the answer was handled under: public, internal or
            // confidential. Null on a question (a question is classified when it is answered)
            // and on turns written before this column existed.
            $table->string('classification', 16)->nullable()->after('state');
            // The permissions the tools behind this answer required, sorted and unique. An
            // empty array is a real value — an answer that called no tool required none.
            $table->json('required_permissions')->nullable()->after('evidence');
        });

        // Postgres and SQLite both take a correlated scalar subquery here, and the set is
        // small enough that one statement per table is cheaper than iterating.
        DB::table('ai_conversations')->update([
            'connection_ids' => DB::raw($this->connectionsFrom('ai_conversations')),
        ]);

        DB::table('ai_messages')->update([
            'connection_ids' => DB::raw($this->connectionsFrom('ai_messages')),
        ]);
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->dropColumn(['connection_ids', 'classification', 'required_permissions']);
        });

        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropColumn('connection_ids');
        });
    }

    /**
     * The distinct connections behind a row's companies, as a JSON array, computed in the
     * database so the backfill is one statement rather than a read-modify-write per row.
     */
    private function connectionsFrom(string $table): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return <<<SQL
                (
                    select coalesce(jsonb_agg(distinct c.odoo_connection_id order by c.odoo_connection_id), '[]'::jsonb)
                    from companies c
                    where c.id in (
                        select (value #>> '{}')::bigint
                        from jsonb_array_elements({$table}.company_ids::jsonb) as value
                    )
                )
            SQL;
        }

        // SQLite, used by the test suite. `json_each` is available from 3.38.
        return <<<SQL
            (
                select coalesce(json_group_array(distinct c.odoo_connection_id), json('[]'))
                from companies c
                where c.id in (select value from json_each({$table}.company_ids))
            )
        SQL;
    }
};
