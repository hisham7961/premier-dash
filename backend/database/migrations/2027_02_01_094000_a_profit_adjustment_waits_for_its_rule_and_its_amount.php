<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What has to be put back onto the accounting profit, or left out of it, before a tax on profit is
 * worked out.
 *
 * Neither the amount nor the rule can be read from the books: which costs were fines is something a
 * person knows. A row may be written with either of them missing, because knowing that an
 * adjustment is wanted is worth recording before anybody knows how much. The computation then says
 * that the adjustment is unknown and gives no final figure.
 *
 * The share a rule states is never copied here. It is read from the approved version that governed
 * the period, each time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_tax_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('tax_type', 64);
            $table->date('period_from');
            $table->date('period_to');

            // added_back | left_out
            $table->string('direction', 16);
            $table->string('name', 200);
            // The approved rule it is made under, by key. Which version is the period's to say.
            $table->string('rule_key', 160)->nullable();

            // The cost or the income the rule is about, not the adjustment itself. Null is "nobody
            // knows yet" and is never read as nought.
            $table->decimal('amount', 20, 6)->nullable();
            $table->char('currency_code', 3);
            $table->text('basis');

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->text('removal_reason')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'company_id', 'tax_type', 'period_from'], 'legal_tax_adjustments_period_idx');
        });

        DB::statement(<<<'SQL'
            alter table legal_tax_adjustments
                add constraint legal_tax_adjustments_direction_known
                    check (direction in ('added_back', 'left_out')),
                add constraint legal_tax_adjustments_period_runs_forwards
                    check (period_to >= period_from),
                add constraint legal_tax_adjustments_amount_is_not_negative
                    check (amount is null or amount >= 0),
                add constraint legal_tax_adjustments_removal_says_why
                    check ((removed_at is null) = (removal_reason is null))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_adjustments');
    }
};
