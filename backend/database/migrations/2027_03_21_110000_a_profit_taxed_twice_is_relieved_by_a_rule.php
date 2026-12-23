<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What relieves a profit that another country has taxed too: the rule that says how, and on the register
 * of credits the country the tax was paid in, the income it was taken from and the paper that proves it.
 *
 * Each of these is empty on a credit recorded before, which counts as it did. An entry that is approved
 * is frozen in every column the ledger does not name as movable, so these are frozen with the rest.
 *
 * The constraint on the kinds is rebuilt from the vocabulary the application understands on the day it
 * runs, as `2027_02_11_091000` does and for its reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->admit(RuleOutcome::KINDS);

        Schema::table('legal_tax_credits', function (Blueprint $table): void {
            $table->foreignId('taxed_in_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            // branch_profit | income_received
            $table->string('taxed_on', 24)->nullable();
            // Before any cost, and in the currency of the credit.
            $table->decimal('income_amount', 20, 6)->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            // The documents of the books the tax was held back on, each by its account and its number in Odoo.
            $table->jsonb('withheld_from')->nullable();
        });

        DB::unprepared(<<<'SQL'
            alter table legal_tax_credits
                add constraint legal_tax_credits_document_foreign
                    foreign key (document_id, legal_entity_id) references legal_documents (id, legal_entity_id),
                add constraint legal_tax_credits_taxed_on_known
                    check (taxed_on in ('branch_profit', 'income_received')),
                add constraint legal_tax_credits_taxed_abroad_says_on_what
                    check ((taxed_in_id is null) = (taxed_on is null)),
                add constraint legal_tax_credits_income_is_from_there
                    check (income_amount is null or (taxed_in_id is not null and income_amount >= 0)),
                add constraint legal_tax_credits_withheld_is_proved
                    check (withheld_from is null or (document_id is not null and taxed_on = 'income_received' and income_amount is not null));

            create index legal_tax_credits_by_document on legal_tax_credits (document_id) where document_id is not null;
            create index legal_tax_credits_withheld_from on legal_tax_credits using gin (withheld_from jsonb_path_ops);
            SQL);
    }

    /**
     * A rule of this kind that is on record stays as it was written, and no more are taken.
     *
     * Refusing to go back while there is one left an installation half way between two releases.
     */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table legal_tax_credits
                drop constraint if exists legal_tax_credits_withheld_is_proved,
                drop constraint if exists legal_tax_credits_income_is_from_there,
                drop constraint if exists legal_tax_credits_taxed_abroad_says_on_what,
                drop constraint if exists legal_tax_credits_taxed_on_known,
                drop constraint if exists legal_tax_credits_document_foreign;
            SQL);

        Schema::table('legal_tax_credits', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('taxed_in_id');
            $table->dropColumn(['taxed_on', 'income_amount', 'document_id', 'withheld_from']);
        });

        $this->admit(array_values(array_diff(RuleOutcome::KINDS, [RuleOutcome::DOUBLE_TAX_RELIEF])), 'not valid');
    }

    /** @param  list<string>  $kinds */
    private function admit(array $kinds, string $forWhatIsThere = ''): void
    {
        $quoted = implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds));

        DB::statement('alter table legal_rules drop constraint legal_rules_kind_known');
        DB::statement("alter table legal_rules add constraint legal_rules_kind_known check (kind in ({$quoted})) {$forWhatIsThere}");
    }
};
