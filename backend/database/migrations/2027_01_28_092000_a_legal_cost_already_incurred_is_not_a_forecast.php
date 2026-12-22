<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recorded legal and compliance spend — V4 §4 (R4.18) and §24 (R24.25).
 *
 * ## One column decides the whole requirement
 *
 * R4.18 asks for the legal cost forecast *"returned separately from committed or already-incurred
 * legal costs, so the forecast and the commitment are never a single number"*, and its acceptance
 * is explicit that a single blended figure fails the row even when the arithmetic is right.
 *
 * `state` is where that separation starts. `incurred` is money already spent — an advisor's
 * invoice, a filing fee paid. `committed` is money contracted or scheduled and not yet spent — a
 * renewal falling due, an engagement letter signed. Neither is a forecast, and nothing in this
 * table is: a projection is derived at read time from these rows and published under its own key
 * with its own state and basis, never written back here.
 *
 * That is also why there is no `forecast` state and no `projected_amount` column. A table that
 * could hold a projection beside a payment is a table from which somebody eventually writes
 * `SUM(amount)`, and that sum is the single number the requirement forbids.
 *
 * ## Scoped by legal entity, read per company through the link
 *
 * R24.25 says "per company and period", and this table is scoped on `legal_entity_id` like every
 * other private legal record. That is not a contradiction: a company is reached from an entity
 * through `legal_entity_companies`, and scoping the cost on the entity is what keeps one rule for
 * one kind of record. A nullable `company_id` here would be a second scope column on a legal table,
 * which `LegalEntityScope`'s own docblock explains is the shape of every cross-tenant leak V3 spent
 * a release closing.
 *
 * ## Exact decimals in a named currency, and a currency is never optional
 *
 * `decimal(20,6)`, matching every other money column in this module, and a NOT NULL currency
 * beside it. Group roll-ups convert through the shared converter and report unavailable when a
 * rate is missing; nothing here adds two currencies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_costs', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // What kind of legal spend this is. A closed vocabulary: the forecast reports its
            // composition by category, and a free-text category makes that report unreadable.
            $table->string('category', 24);

            /*
             * Incurred or committed — never forecast. See this migration's docblock.
             */
            $table->string('state', 16);

            $table->decimal('amount', 20, 6);
            $table->string('currency', 3);

            /*
             * The period this cost belongs to. The forecast buckets on this rather than on the
             * payment date, because an annual retainer paid in January is a cost of the year, and
             * bucketing it where the cash moved would put twelve months of spend in one month and
             * make every projection read as a spike.
             */
            $table->date('period_start');
            $table->date('period_end');

            // When it was actually spent, for an incurred cost; when it falls due, for a committed
            // one. The CHECKs below require whichever one the state implies.
            $table->date('incurred_on')->nullable();
            $table->date('due_on')->nullable();

            /*
             * What it was for. Each optional and each restricted on delete: a cost that cited an
             * obligation must keep citing it, and a cost whose subject was deleted would otherwise
             * read as general overhead.
             */
            $table->foreignId('legal_obligation_id')->nullable()
                ->constrained('legal_obligations')->restrictOnDelete();
            $table->foreignId('legal_case_id')->nullable()
                ->constrained('legal_cases')->restrictOnDelete();
            $table->foreignId('legal_entity_registration_id')->nullable()
                ->constrained('legal_entity_registrations')->restrictOnDelete();

            // The advisor's reference, the receipt number, the engagement letter. A string, because
            // it points at something outside this platform.
            $table->string('reference', 160)->nullable();
            $table->text('description')->nullable();
            $table->text('description_ar')->nullable();

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'state', 'period_start'], 'legal_costs_series_index');
            $table->index(['legal_entity_id', 'due_on']);
        });

        $this->check('legal_costs', 'legal_costs_state_known', sprintf(
            'state IN (%s)',
            self::quoted(LegalCostVocabulary::STATES),
        ));

        $this->check('legal_costs', 'legal_costs_category_known', sprintf(
            'category IN (%s)',
            self::quoted(LegalCostVocabulary::CATEGORIES),
        ));

        /*
         * A legal cost of nothing is not a legal cost. Zero would land in the forecast's history
         * as a measured bucket of no spend, which is a different claim from "nothing was recorded"
         * — and the one the engine must not be fed, since it would pull every projection down.
         */
        $this->check('legal_costs', 'legal_costs_amount_is_positive', <<<'SQL'
            amount > 0
        SQL);

        $this->check('legal_costs', 'legal_costs_period_is_ordered', <<<'SQL'
            period_end >= period_start
        SQL);

        // An incurred cost was spent on a date. Without it the figure is a commitment wearing the
        // wrong word, and it would be summed into the incurred total.
        $this->check('legal_costs', 'legal_costs_an_incurred_cost_has_a_date', <<<'SQL'
            state <> 'incurred' OR incurred_on IS NOT NULL
        SQL);

        // And a committed one falls due on a date, which is what makes it schedulable at all.
        $this->check('legal_costs', 'legal_costs_a_committed_cost_falls_due', <<<'SQL'
            state <> 'committed' OR due_on IS NOT NULL
        SQL);

        // The two dates are exclusive. A row carrying both is a row two readers would bucket
        // differently, and whichever one they believed would be wrong half the time.
        $this->check('legal_costs', 'legal_costs_one_date_or_the_other', <<<'SQL'
            NOT (incurred_on IS NOT NULL AND due_on IS NOT NULL)
        SQL);

        $this->check('legal_costs', 'legal_costs_currency_is_an_iso_code', <<<'SQL'
            currency ~ '^[A-Z]{3}$'
        SQL);

        // A description, like every other bilingual field in this module, is all-or-nothing.
        $this->check('legal_costs', 'legal_costs_a_description_is_bilingual', <<<'SQL'
            (description IS NULL) = (description_ar IS NULL)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_costs');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
