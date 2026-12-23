<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How much of a profit each place may tax: the rule that says how it is divided, and the figures of a
 * place that such a rule asks for.
 *
 * A row says what one thing came to in one place over one period: the profit earned there, or how much
 * of the sales, the wages, the property or the people was there out of the whole. Nought is an answer
 * and is written down as one. A figure nobody recorded has no row.
 *
 * The constraint on the kinds is rebuilt from the vocabulary the application understands on the day it
 * runs, as `2027_02_11_091000` does and for its reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->admit(RuleOutcome::KINDS);

        Schema::create('legal_tax_place_figures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            // Empty for the own books of an entity that is not on Odoo.
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->date('period_from');
            $table->date('period_to');

            // profit | sales | wages | property | people
            $table->string('measure', 16);
            $table->decimal('here', 20, 6);
            // The same for every place together. Empty for a profit, whose whole is in the books.
            $table->decimal('everywhere', 20, 6)->nullable();
            // The currency of the books. Empty for people, who are counted.
            $table->char('currency_code', 3)->nullable();
            $table->text('basis');

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->text('removal_reason')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'company_id', 'period_from', 'period_to'], 'legal_tax_place_figures_period_idx');
        });

        DB::unprepared(<<<'SQL'
            alter table legal_tax_place_figures
                add constraint legal_tax_place_figures_measure_known
                    check (measure in ('profit', 'sales', 'wages', 'property', 'people')),
                add constraint legal_tax_place_figures_period_runs_forwards
                    check (period_to >= period_from),
                add constraint legal_tax_place_figures_whole_beside_a_part
                    check ((measure = 'profit') = (everywhere is null)),
                add constraint legal_tax_place_figures_part_is_within_its_whole
                    check (measure = 'profit' or (here >= 0 and here <= everywhere)),
                add constraint legal_tax_place_figures_people_are_counted
                    check ((measure = 'people') = (currency_code is null)),
                add constraint legal_tax_place_figures_removal_says_why
                    check ((removed_at is null) = (removal_reason is null));

            -- One answer stands at a time. Two would let a profit be divided by whichever was read first.
            create unique index legal_tax_place_figures_one_stands on legal_tax_place_figures
                (legal_entity_id, company_id, jurisdiction_id, period_from, period_to, measure) nulls not distinct
                where removed_at is null;
            SQL);
    }

    /**
     * A rule of this kind that is on record stays as it was written, and no more are taken.
     *
     * Refusing to go back while there is one left an installation half way between two releases.
     */
    public function down(): void
    {
        Schema::dropIfExists('legal_tax_place_figures');
        $this->admit(array_values(array_diff(RuleOutcome::KINDS, [RuleOutcome::PROFIT_DIVISION])), 'not valid');
    }

    /** @param  list<string>  $kinds */
    private function admit(array $kinds, string $forWhatIsThere = ''): void
    {
        $quoted = implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds));

        DB::statement('alter table legal_rules drop constraint legal_rules_kind_known');
        DB::statement("alter table legal_rules add constraint legal_rules_kind_known check (kind in ({$quoted})) {$forWhatIsThere}");
    }
};
