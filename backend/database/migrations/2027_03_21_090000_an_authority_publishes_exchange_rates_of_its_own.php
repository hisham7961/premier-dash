<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The exchange rates an authority publishes, kept apart from those mirrored out of Odoo.
 *
 * One paper is one list, and the yes is given to the list, because an authority publishes a page of
 * currencies and days at once. A rate is kept the way it was printed, so many of one currency for so
 * many of another, with the days it holds for. On any day one place has one standing rate for a pair,
 * whichever way round it was printed. The database holds that, so that no working can meet two.
 *
 * Public knowledge and nobody's business record, like a treaty or a holiday.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('legal_exchange_rate_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('legal_source_version_id')->constrained('legal_source_versions')->restrictOnDelete();
            // Where in the text: a page, a table, a line.
            $table->string('source_locator', 255)->nullable();
            $table->string('state', 16)->default('proposed');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->string('withdrawn_because', 1000)->nullable();
            $table->timestamps();

            $table->index(['jurisdiction_id', 'state', 'id'], 'legal_exchange_rate_lists_of_a_place');
            $table->index('legal_source_version_id');
        });

        foreach ([
            'state_known' => "state IN ('proposed', 'approved', 'refused', 'withdrawn')",
            'a_yes_was_given' => "state NOT IN ('approved', 'withdrawn') OR (approval_id IS NOT NULL AND decided_at IS NOT NULL)",
            'a_no_says_why' => "state <> 'refused' OR (decided_at IS NOT NULL AND btrim(COALESCE(decision_note, '')) <> '')",
            'taking_back_says_why' => "(state = 'withdrawn') = (withdrawn_at IS NOT NULL) AND (withdrawn_at IS NULL) = (btrim(COALESCE(withdrawn_because, '')) = '')",
        ] as $name => $rule) {
            DB::statement("ALTER TABLE legal_exchange_rate_lists ADD CONSTRAINT legal_exchange_rate_lists_{$name} CHECK ({$rule})");
        }

        Schema::create('legal_exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_exchange_rate_list_id')->constrained('legal_exchange_rate_lists')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            // So many of one for so many of the other, as printed: 100 of this are 0.2050 of that.
            $table->decimal('of_amount', 20, 10);
            $table->char('of_currency', 3);
            $table->decimal('in_amount', 20, 10);
            $table->char('in_currency', 3);
            $table->date('holds_from');
            $table->date('holds_to');
            // Whether a figure may rest on it: from the yes to its list until the list is taken back.
            $table->boolean('stands')->default(false);
            $table->timestamps();

            $table->index('legal_exchange_rate_list_id');
        });

        foreach ([
            'amounts_are_more_than_nothing' => 'of_amount > 0 AND in_amount > 0',
            'currencies_are_codes' => "of_currency ~ '^[A-Z]{3}$' AND in_currency ~ '^[A-Z]{3}$'",
            'of_two_currencies' => 'of_currency <> in_currency',
            'days_are_ordered' => 'holds_to >= holds_from',
        ] as $name => $rule) {
            DB::statement("ALTER TABLE legal_exchange_rates ADD CONSTRAINT legal_exchange_rates_{$name} CHECK ({$rule})");
        }

        DB::statement(<<<'SQL'
            ALTER TABLE legal_exchange_rates ADD CONSTRAINT legal_exchange_rates_one_a_day EXCLUDE USING gist (
                jurisdiction_id WITH =,
                (LEAST(of_currency, in_currency)::text) WITH =,
                (GREATEST(of_currency, in_currency)::text) WITH =,
                daterange(holds_from, holds_to, '[]') WITH &&
            ) WHERE (stands)
        SQL);

        // What was said yes to is what stands. A wrong list is taken back and the right one put beside it.
        DB::unprepared(<<<'SQL'
            create or replace function premier_a_decided_exchange_rate_is_kept() returns trigger as $$
            declare
                list_state text;
            begin
                select state into list_state from legal_exchange_rate_lists
                    where id = coalesce(new.legal_exchange_rate_list_id, old.legal_exchange_rate_list_id);

                if list_state is null or list_state = 'proposed' then
                    return coalesce(new, old);
                end if;

                if tg_op = 'UPDATE' and (to_jsonb(new) - 'stands' - 'updated_at') = (to_jsonb(old) - 'stands' - 'updated_at') then
                    return new;
                end if;

                raise exception 'The exchange rates of list % were decided on and are kept as they were. Take the list back and record another.',
                    coalesce(new.legal_exchange_rate_list_id, old.legal_exchange_rate_list_id);
            end;
            $$ language plpgsql;
        SQL);
        DB::statement(<<<'SQL'
            create trigger legal_exchange_rates_are_kept
                before insert or update or delete on legal_exchange_rates
                for each row execute function premier_a_decided_exchange_rate_is_kept()
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_exchange_rates');
        Schema::dropIfExists('legal_exchange_rate_lists');
        DB::statement('DROP FUNCTION IF EXISTS premier_a_decided_exchange_rate_is_kept()');
    }
};
