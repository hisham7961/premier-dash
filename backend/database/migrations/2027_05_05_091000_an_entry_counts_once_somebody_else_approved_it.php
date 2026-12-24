<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What is brought into books kept here is prepared, reviewed and approved before it counts.
 *
 * The same record goes through all of it, and every figure goes on asking for the one state `accepted`,
 * so nothing on its way can be in a figure. What was taken in before stays as it is. It says that it is
 * from before the rule, and names nobody as having approved it.
 */
return new class extends Migration
{
    private const TABLE = 'legal_accounting_imports';

    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('worked_on_by')->default('[]');
            $table->timestamp('handed_in_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('sent_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_back_at')->nullable();
            $table->text('sent_back_reason')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->char('lines_digest', 64)->nullable();
            $table->boolean('before_the_rule')->default(false);
        });

        DB::table(self::TABLE)->update(['before_the_rule' => DB::raw("state in ('accepted', 'withdrawn')"), 'prepared_by' => DB::raw('read_by')]);

        foreach (['state_known', 'typed_stays'] as $rule) {
            DB::statement('alter table '.self::TABLE.' drop constraint '.self::TABLE.'_'.$rule);
        }

        foreach ([
            'state_known' => "state in ('draft', 'read', 'handed_in', 'reviewed', 'sent_back', 'accepted', 'discarded', 'withdrawn')",
            // One that was never handed in is thrown away. One that counted is undone by a second.
            'typed_stays' => "kind <> 'typed' or state in ('draft', 'handed_in', 'reviewed', 'sent_back', 'accepted')",
            'counts_once_approved' => "state <> 'accepted' or before_the_rule or (approval_id is not null and lines_digest is not null)",
            'preparer_never_approves' => 'before_the_rule or accepted_by is null or prepared_by is null or accepted_by <> prepared_by',
            'preparer_never_reviews' => 'reviewed_by is null or prepared_by is null or reviewed_by <> prepared_by',
            'sent_back_says_why' => "state <> 'sent_back' or btrim(coalesce(sent_back_reason, '')) <> ''",
        ] as $name => $holds) {
            DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_{$name} check ({$holds})");
        }

        $this->linesStayIn("'handed_in', 'reviewed', 'accepted', 'withdrawn'");

        // Whether one person may do both of the last two steps for this company, each time somebody said so.
        Schema::create('legal_book_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->boolean('one_person_reviews_and_approves');
            $table->text('because');
            $table->foreignId('said_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('said_at');
            $table->index(['legal_entity_id', 'id']);
        });
        DB::statement("alter table legal_book_rules add constraint legal_book_rules_says_why check (btrim(because) <> '')");

        // The accounts of these books that not everybody who reads them may see.
        Schema::create('legal_book_sensitive_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // As the books tell accounts apart: by the code, or by the name in small letters where there is none.
            $table->string('account', 255);
            $table->boolean('by_code');
            $table->string('name', 255);
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marked_at');
            $table->foreignId('unmarked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('unmarked_at')->nullable();
        });
        DB::statement('create unique index legal_book_sensitive_accounts_once on legal_book_sensitive_accounts (legal_entity_id, account, by_code) where unmarked_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_book_sensitive_accounts');
        Schema::dropIfExists('legal_book_rules');

        // What is still on its way has no place in the table as it was. A file goes back to being read, and
        // what was typed and never counted goes.
        DB::table(self::TABLE)->where('kind', 'file')->whereIn('state', ['draft', 'handed_in', 'reviewed', 'sent_back'])->update(['state' => 'read']);

        foreach (['state_known', 'typed_stays', 'counts_once_approved', 'preparer_never_approves', 'preparer_never_reviews', 'sent_back_says_why'] as $rule) {
            DB::statement('alter table '.self::TABLE.' drop constraint if exists '.self::TABLE.'_'.$rule);
        }

        $this->linesStayIn("'accepted', 'withdrawn'");
        DB::table(self::TABLE)->where('kind', '<>', 'file')->whereIn('state', ['draft', 'handed_in', 'reviewed', 'sent_back'])->whereNotNull('reverses_id')->delete();
        DB::table(self::TABLE)->where('kind', '<>', 'file')->whereIn('state', ['draft', 'handed_in', 'reviewed', 'sent_back'])->delete();

        DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_state_known check (state in ('read', 'accepted', 'discarded', 'withdrawn'))");
        DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_typed_stays check (kind <> 'typed' or state = 'accepted')");

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropConstrainedForeignId('prepared_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('sent_back_by');
            $table->dropConstrainedForeignId('approval_id');
            $table->dropColumn(['worked_on_by', 'handed_in_at', 'reviewed_at', 'sent_back_at', 'sent_back_reason', 'lines_digest', 'before_the_rule']);
        });
    }

    /** From being handed in, a line is what somebody else reads and answers for. */
    private function linesStayIn(string $states): void
    {
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION legal_accounting_entries_stay_as_booked() RETURNS trigger AS \$\$
            BEGIN
                IF TG_OP = 'UPDATE' OR EXISTS (
                    SELECT 1 FROM legal_accounting_imports i
                    WHERE i.id = OLD.legal_accounting_import_id AND i.state IN ({$states})
                ) THEN
                    RAISE EXCEPTION 'a line of a company''s books stays as it was booked; a mistake is reversed by a second entry'
                        USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN OLD;
            END;
            \$\$ LANGUAGE plpgsql;
        SQL);
    }
};
