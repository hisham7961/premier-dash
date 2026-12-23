<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An engagement is the grant that lets an outside adviser into one legal entity, said in full.
 *
 * The same row and not a table beside it. A second one could go on saying that somebody is engaged
 * after the grant had been taken back on the page where access is given, and the two would then
 * disagree about who may read what.
 *
 * Each category is a column of its own, so that opening the books never opens the payroll with them.
 */
return new class extends Migration
{
    private const TABLE = 'user_legal_entity_access';

    private const DISCIPLINES = ['accounting', 'tax', 'audit', 'law', 'other'];

    private const AREAS = ['obligations', 'filings', 'tax', 'documents', 'corporate', 'cases', 'rules', 'reports'];

    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->timestamp('starts_at')->nullable();
            $table->string('discipline', 16)->nullable();
            $table->jsonb('areas')->nullable();
            $table->boolean('opens_accounting')->default(false);
            $table->boolean('opens_payroll')->default(false);
            $table->boolean('opens_owners')->default(false);
            $table->boolean('opens_privileged')->default(false);
            $table->boolean('may_take_copies')->default(false);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
        });

        $this->swapTheOverlapRule("case when coalesce(starts_at, created_at) < least(expires_at, revoked_at, 'infinity'::timestamp) "
            ."then tsrange(coalesce(starts_at, created_at), least(expires_at, revoked_at)) else 'empty'::tsrange end");

        $areas = "'".json_encode(self::AREAS)."'::jsonb";

        foreach ([
            'discipline_check' => "check (discipline is null or discipline in ('".implode("', '", self::DISCIPLINES)."'))",
            // Whoever is engaged is from outside, for a stated purpose, between two days.
            'engagement_is_whole_check' => "check (discipline is null or (kind = 'advisor' and purpose is not null and starts_at is not null and areas is not null))",
            'categories_belong_to_an_engagement_check' => 'check (discipline is not null or not (opens_accounting or opens_payroll or opens_owners or opens_privileged or may_take_copies))',
            'areas_check' => "check (areas is null or (jsonb_typeof(areas) = 'array' and areas <@ {$areas}))",
            'begins_before_it_ends_check' => 'check (starts_at is null or expires_at is null or starts_at < expires_at)',
        ] as $name => $rule) {
            DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_{$name} {$rule}");
        }
    }

    public function down(): void
    {
        foreach (['begins_before_it_ends_check', 'areas_check', 'categories_belong_to_an_engagement_check', 'engagement_is_whole_check', 'discipline_check'] as $name) {
            DB::statement('alter table '.self::TABLE.' drop constraint if exists '.self::TABLE."_{$name}");
        }

        // One that has not begun would open at once with the column that holds it back gone. One that ended
        // before it began never opened anything, and has no days the older rule could count.
        DB::table(self::TABLE)->where('starts_at', '>', now())->orWhereRaw('coalesce(starts_at, created_at) >= least(expires_at, revoked_at)')->delete();
        // That rule counts from the day a grant was recorded. The next engagement of an adviser is recorded
        // before the last one is over, so each now says the day it began.
        DB::table(self::TABLE)->whereNotNull('starts_at')->update(['created_at' => DB::raw('starts_at')]);
        $this->swapTheOverlapRule('tsrange(created_at, least(expires_at, revoked_at))');

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approval_id');
            $table->dropColumn(['starts_at', 'discipline', 'areas', 'opens_accounting', 'opens_payroll', 'opens_owners', 'opens_privileged', 'may_take_copies']);
        });
    }

    /** One person is let into one entity once at a time, counted from the day it begins. */
    private function swapTheOverlapRule(string $range): void
    {
        DB::statement('alter table '.self::TABLE.' drop constraint if exists '.self::TABLE.'_one_at_a_time');
        DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_one_at_a_time exclude using gist (user_id with =, legal_entity_id with =, ({$range}) with &&)");
    }
};
