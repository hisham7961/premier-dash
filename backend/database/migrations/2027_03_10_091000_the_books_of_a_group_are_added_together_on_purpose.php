<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A group of companies whose books may be added together, and everything that has to be decided
 * before they are.
 *
 * Three documents govern a consolidation: who belongs to the group and how, the policy, and the
 * group's own accounts with where each company's accounts go. Each is kept in versions. A version is
 * drafted by one person, approved by another through the shared approval gate, and never edited after
 * that, so a report that names its versions can be read back years later.
 *
 * The group's list of companies is the one key here that restricts. It is what stops the removal of
 * an Odoo account whose books a consolidation rests on, so the other keys to a company can follow it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consolidation_groups', function (Blueprint $table): void {
            $table->id();
            // The company at the head of it, which the group is reported for.
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('name_ar', 160)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('create unique index consolidation_groups_one_for_a_head on consolidation_groups (company_id) where archived_at is null');

        Schema::create('consolidation_group_companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['consolidation_group_id', 'company_id'], 'consolidation_group_companies_once');
            $table->index('company_id');
        });

        $this->document('consolidation_structures');

        Schema::create('consolidation_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            // The share of it that belongs to the group in the end, whoever stands in between.
            $table->decimal('ownership', 9, 6);
            $table->string('control', 16);
            $table->string('method', 16);
            // The days its results belong to the group, where that is not the whole of the books.
            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();
            // Whether another company of the group carries what was paid for this one. Null until somebody says.
            $table->string('investment', 16)->nullable();
            $table->text('basis')->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_structure_id', 'company_id'], 'consolidation_members_once');
            $table->index('company_id');
        });
        $this->check('consolidation_members', 'share', 'ownership >= 0 and ownership <= 100');
        $this->check('consolidation_members', 'control_known', "control in ('head', 'controlled', 'joint', 'influence', 'none')");
        $this->check('consolidation_members', 'method_known', "method in ('full', 'proportionate', 'equity', 'excluded')");
        // What somebody controls is taken whole, what is shared is taken by the share, and what is
        // only influenced is one line. Leaving a company out is always possible and always said.
        $this->check('consolidation_members', 'method_follows_control', <<<'SQL'
            method = 'excluded' and control <> 'head'
            or method = 'full' and control in ('head', 'controlled')
            or method = 'proportionate' and control = 'joint'
            or method = 'equity' and control in ('joint', 'influence')
        SQL);
        $this->check('consolidation_members', 'head_is_whole', "control <> 'head' or ownership = 100");
        $this->check('consolidation_members', 'investment_known', "investment is null or investment in ('carried', 'not_carried')");
        $this->check('consolidation_members', 'days_in_order', 'left_on is null or joined_on is null or left_on >= joined_on');

        // Two mirrored companies that look like one business: which of them counts, or that they are two.
        Schema::create('consolidation_pair_rulings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_structure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('other_company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('verdict', 16);
            $table->foreignId('counts_company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->text('basis')->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_structure_id', 'company_id', 'other_company_id'], 'consolidation_pair_rulings_once');
        });
        $this->check('consolidation_pair_rulings', 'in_order', 'company_id < other_company_id');
        $this->check('consolidation_pair_rulings', 'verdict_known', "verdict in ('same', 'different')");
        $this->check('consolidation_pair_rulings', 'one_counts', <<<'SQL'
            verdict = 'different' and counts_company_id is null
            or verdict = 'same' and counts_company_id is not null and counts_company_id in (company_id, other_company_id)
        SQL);

        $this->document('consolidation_policies', function (Blueprint $table): void {
            $table->char('currency_code', 3);
            // What is owned and owed takes the rate of the closing day. There is no other choice, and
            // the policy says so because a report names what it was worked out by.
            $table->string('balances_rate', 20)->default('closing');
            $table->string('flows_rate', 20);
            $table->string('equity_rate', 20);
            // Whose table of rates: each company's own account, or one named company's for all of them.
            $table->string('rate_source', 16);
            $table->foreignId('rate_company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('period_alignment', 20);
            // Null until the group says how the share of outside owners is measured.
            $table->string('minority_method', 24)->nullable();
        });
        $this->check('consolidation_policies', 'currency_is_a_code', "currency_code ~ '^[A-Z]{3}$'");
        $this->check('consolidation_policies', 'balances_at_closing', "balances_rate = 'closing'");
        $this->check('consolidation_policies', 'flows_known', "flows_rate in ('monthly_average', 'transaction_date')");
        $this->check('consolidation_policies', 'equity_known', "equity_rate in ('transaction_date', 'closing')");
        $this->check('consolidation_policies', 'source_known', "rate_source in ('own', 'company')");
        $this->check('consolidation_policies', 'source_named', "(rate_source = 'company') = (rate_company_id is not null)");
        $this->check('consolidation_policies', 'alignment_known', "period_alignment in ('same_dates', 'same_year_end')");
        $this->check('consolidation_policies', 'minority_known', "minority_method is null or minority_method = 'share_of_net_assets'");

        $this->document('consolidation_charts');

        Schema::create('consolidation_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_chart_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('name_ar', 160);
            $table->string('class', 16);
            $table->unsignedInteger('position')->default(0);
            $table->timestampsTz();
            $table->unique(['consolidation_chart_id', 'code'], 'consolidation_accounts_code_once');
        });
        $this->check('consolidation_accounts', 'class_known', "class in ('asset', 'liability', 'equity', 'income', 'cost_of_sales', 'expense')");

        Schema::create('consolidation_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_chart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consolidation_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('account_odoo_id');
            // As it read when somebody placed it. The placing is what was approved.
            $table->string('account_code', 32)->nullable();
            $table->string('account_name', 255)->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_chart_id', 'company_id', 'account_odoo_id'], 'consolidation_mappings_once');
            $table->index('consolidation_account_id');
        });

        Schema::create('consolidation_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('buyer_company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('seller_invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('buyer_invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('basis', 32);
            // What the finding noticed about the pair, as codes.
            $table->jsonb('remarks')->default('[]');
            $table->string('state', 16)->default('candidate');
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            // Of both documents as they stood when somebody verified them. Either changing ends it.
            $table->char('documents_digest', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_group_id', 'seller_invoice_id', 'buyer_invoice_id'], 'consolidation_matches_pair_once');
            $table->index(['consolidation_group_id', 'state']);
            $table->index('seller_company_id');
            $table->index('buyer_company_id');
            $table->index('buyer_invoice_id');
        });
        $this->check('consolidation_matches', 'two_companies', 'seller_company_id <> buyer_company_id');
        $this->check('consolidation_matches', 'basis_known', "basis in ('linked_by_a_person', 'same_reference', 'same_amount_and_near_date', 'chosen_by_a_person')");
        $this->check('consolidation_matches', 'state_known', "state in ('candidate', 'verified', 'refused')");
        $this->check('consolidation_matches', 'decision_is_attributed', "state = 'candidate' or decided_at is not null");
        $this->check('consolidation_matches', 'verified_as_it_stood', "state <> 'verified' or documents_digest is not null");
        DB::statement("create unique index consolidation_matches_seller_verified_once on consolidation_matches (consolidation_group_id, seller_invoice_id) where state = 'verified'");
        DB::statement("create unique index consolidation_matches_buyer_verified_once on consolidation_matches (consolidation_group_id, buyer_invoice_id) where state = 'verified'");

        Schema::create('consolidation_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 16)->default('draft');
            $table->string('kind', 24);
            $table->date('effective_on');
            $table->char('currency_code', 3);
            $table->text('reason');
            $table->text('evidence');
            $table->foreignId('reverses_id')->nullable()->constrained('consolidation_adjustments')->cascadeOnDelete();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->char('digest', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_group_id', 'number'], 'consolidation_adjustments_number_once');
            $table->index(['consolidation_group_id', 'status']);
        });
        $this->check('consolidation_adjustments', 'status_known', "status in ('draft', 'waiting', 'approved', 'refused', 'discarded')");
        $this->check('consolidation_adjustments', 'approved_is_attributed', "status <> 'approved' or (decided_at is not null and digest is not null)");
        $this->check('consolidation_adjustments', 'kind_known', "kind in ('investment_elimination', 'unrealised_profit', 'fair_value', 'reclassification', 'other')");
        $this->check('consolidation_adjustments', 'currency_is_a_code', "currency_code ~ '^[A-Z]{3}$'");
        DB::statement("create unique index consolidation_adjustments_reversed_once on consolidation_adjustments (reverses_id) where reverses_id is not null and status not in ('refused', 'discarded')");

        Schema::create('consolidation_adjustment_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_adjustment_id')->constrained()->cascadeOnDelete();
            // By its code, because the group's accounts are kept in versions and this outlives one.
            $table->string('account_code', 32);
            $table->string('account_class', 16);
            // Whose figures it corrects, where it is one company's. The outside owners share in it.
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->decimal('debit', 20, 6)->default(0);
            $table->decimal('credit', 20, 6)->default(0);
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestampsTz();
        });
        $this->check('consolidation_adjustment_lines', 'one_side', 'debit >= 0 and credit >= 0 and (debit = 0) <> (credit = 0)');
        $this->check('consolidation_adjustment_lines', 'class_known', "account_class in ('asset', 'liability', 'equity', 'income', 'cost_of_sales', 'expense')");
    }

    public function down(): void
    {
        foreach ([
            'consolidation_adjustment_lines', 'consolidation_adjustments', 'consolidation_matches', 'consolidation_mappings',
            'consolidation_accounts', 'consolidation_charts', 'consolidation_policies', 'consolidation_pair_rulings',
            'consolidation_members', 'consolidation_structures', 'consolidation_group_companies', 'consolidation_groups',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** What the three governing documents have in common: a version, a day it governs from, and who said so. */
    private function document(string $name, ?Closure $own = null): void
    {
        Schema::create($name, function (Blueprint $table) use ($name, $own): void {
            $table->id();
            $table->foreignId('consolidation_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 16)->default('draft');
            $table->date('effective_from');
            $table->text('note')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->char('digest', 64)->nullable();

            if ($own !== null) {
                $own($table);
            }

            $table->timestampsTz();
            $table->unique(['consolidation_group_id', 'version'], $name.'_version_once');
        });

        $this->check($name, 'status_known', "status in ('draft', 'waiting', 'approved', 'refused', 'discarded')");
        $this->check($name, 'approved_is_attributed', "status <> 'approved' or (decided_at is not null and digest is not null)");
        // One at a time, so nobody approves a version somebody else is still changing beside it.
        DB::statement("create unique index {$name}_one_open on {$name} (consolidation_group_id) where status in ('draft', 'waiting')");
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement("alter table {$table} add constraint {$table}_{$name} check ({$expression})");
    }
};
