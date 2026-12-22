<?php

declare(strict_types=1);

use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\BooksAuditSweep;
use App\Models\BooksAuditUnit;
use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the checks on the books found the last time, so that the next time can say what is new.
 *
 * | Table | One row is |
 * |---|---|
 * | `books_audit_sweeps` | one run of every check over one company |
 * | `books_audit_units` | one check over one stretch of that run, written before it is examined |
 * | `books_audit_methods` | how a check worked when it found something, in both languages |
 * | `books_audit_findings` | one record that met one condition, however many runs have seen it |
 *
 * The units are written as `not_attempted` when a run opens. A run that stops half-way then says
 * which stretches it never reached, and they are not taken for clean ones.
 *
 * A finding belongs to the company and not to a run: it is recognised by what Odoo calls the
 * record, so tomorrow's run finds the same row again and only a row nobody had seen is new. A run
 * can be deleted once it is old and the finding stays.
 *
 * Nothing here is a copy of an Odoo record or an instruction about one. There is nowhere to write
 * a correction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books_audit_sweeps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('span', 16);
            $table->date('covers_from');
            $table->date('covers_to');

            // Why it begins where it does, and the first record held then. Both are pinned: an
            // answer about 2023 must not change its meaning because older records arrived later.
            $table->string('starts_at', 24);
            $table->date('earliest_record')->nullable();

            // Companies whose records were read as the other side of a sale between the two. What
            // was found there is shown only to somebody who may open both.
            $table->jsonb('beside_company_ids')->default(DB::raw("'[]'::jsonb"));

            $table->string('state', 16)->default(BooksAuditSweep::OPEN);
            $table->unsignedInteger('units_total')->default(0);

            // Null for the daily run, which nobody asked for.
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at');
            $table->timestampTz('last_advanced_at')->nullable();
            $table->timestampTz('finished_at')->nullable();

            // When the run before this one finished. A finding first seen after it is new.
            $table->timestampTz('new_since')->nullable();
            $table->timestamps();

            $table->unique(['id', 'company_id'], 'books_audit_sweeps_id_company_unique');
            $table->index(['company_id', 'span', 'state', 'finished_at'], 'books_audit_sweeps_latest_index');
        });

        $this->check('books_audit_sweeps', 'books_audit_sweeps_span_known', 'span IN ('.self::quoted(BooksAuditSweep::SPANS).')');
        $this->check('books_audit_sweeps', 'books_audit_sweeps_state_known', 'state IN ('.self::quoted(BooksAuditSweep::STATES).')');
        $this->check('books_audit_sweeps', 'books_audit_sweeps_start_known', 'starts_at IN ('.self::quoted(BooksAuditSweep::STARTS).')');
        $this->check('books_audit_sweeps', 'books_audit_sweeps_window_is_ordered', 'covers_from <= covers_to');
        $this->check('books_audit_sweeps', 'books_audit_sweeps_finished_when_not_open', "(state = 'open') = (finished_at IS NULL)");

        // Two runs over the same stretch at once would each announce what the other found.
        DB::statement("CREATE UNIQUE INDEX books_audit_sweeps_one_open ON books_audit_sweeps (company_id, span) WHERE state = 'open'");

        Schema::create('books_audit_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('check_key', 64);
            $table->char('digest', 64);
            $table->text('title');
            $table->text('title_ar');
            $table->text('method');
            $table->text('method_ar');
            $table->text('remediation');
            $table->text('remediation_ar');
            $table->string('severity', 16);
            $table->string('confidence', 16);
            $table->timestamps();

            $table->unique(['check_key', 'digest']);
        });

        $this->check('books_audit_methods', 'books_audit_methods_severity_known', 'severity IN ('.self::quoted([
            Insight::URGENT, Insight::NOTABLE, Insight::INFORMATIONAL,
        ]).')');
        $this->check('books_audit_methods', 'books_audit_methods_confidence_known', 'confidence IN ('.self::quoted([
            Finding::CONFIRMED, Finding::WARNING,
        ]).')');

        Schema::create('books_audit_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('books_audit_sweep_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('books_audit_method_id')->nullable()->constrained('books_audit_methods')->restrictOnDelete();

            $table->string('check_key', 64);
            $table->unsignedSmallInteger('position');
            $table->date('starts_on');
            $table->date('ends_on');

            $table->string('state', 16)->default(BooksAuditUnit::NOT_ATTEMPTED);

            // How often it was begun. Written before the check and apart from what it finds, so a
            // check that takes its worker down with it is known the next time.
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('code', 32)->nullable();
            $table->text('reason')->nullable();
            $table->text('reason_ar')->nullable();

            $table->unsignedInteger('examined')->default(0);
            $table->unsignedInteger('affected')->default(0);
            $table->boolean('evidence_capped')->default(false);
            $table->jsonb('conditions')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('unjudged')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('affected_periods')->default(DB::raw("'[]'::jsonb"));
            $table->timestampTz('settled_at')->nullable();
            $table->timestamps();

            $table->foreign(['books_audit_sweep_id', 'company_id'], 'books_audit_units_sweep_company_foreign')
                ->references(['id', 'company_id'])->on('books_audit_sweeps')->cascadeOnDelete();
            $table->unique(['books_audit_sweep_id', 'check_key', 'starts_on'], 'books_audit_units_once_per_stretch');
        });

        $this->check('books_audit_units', 'books_audit_units_state_known', 'state IN ('.self::quoted(BooksAuditUnit::STATES).')');
        $this->check('books_audit_units', 'books_audit_units_stretch_is_ordered', 'starts_on <= ends_on');
        $this->check('books_audit_units', 'books_audit_units_settled_when_attempted', "(state = 'not_attempted') = (settled_at IS NULL)");
        $this->check('books_audit_units', 'books_audit_units_code_known', 'code IS NULL OR code IN ('.self::quoted(CheckResult::REASONS).')');
        // A check that could not look says why, in both languages, or it reads as one that found nothing.
        $this->check('books_audit_units', 'books_audit_units_not_checked_says_why', <<<'SQL'
            state <> 'not_checked' OR (code IS NOT NULL AND btrim(coalesce(reason, '')) <> '' AND btrim(coalesce(reason_ar, '')) <> '')
        SQL);
        $this->check('books_audit_units', 'books_audit_units_found_counts_something', "(state = 'found') = (affected > 0)");

        Schema::create('books_audit_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('other_company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('books_audit_method_id')->constrained('books_audit_methods')->restrictOnDelete();

            $table->string('check_key', 64);
            $table->string('condition', 64)->nullable();
            $table->char('fingerprint', 64);

            $table->string('kind', 32);
            $table->text('reference');
            $table->date('on_date')->nullable();
            $table->jsonb('affected_periods')->default(DB::raw("'[]'::jsonb"));

            // The stretch a run has to look at again before it may say this is no longer there:
            // the months above, as far as the run that saw it could see.
            $table->date('starts_on');
            $table->date('ends_on');

            $table->decimal('amount', 20, 6)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->bigInteger('party_odoo_id')->nullable();

            // The row as the check wrote it, each value beside the permission it needs. What one
            // reader may see of it is decided when they ask.
            $table->jsonb('evidence');

            $table->foreignId('first_sweep_id')->nullable()->constrained('books_audit_sweeps')->nullOnDelete();
            $table->foreignId('last_sweep_id')->nullable()->constrained('books_audit_sweeps')->nullOnDelete();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('gone_at')->nullable();
            $table->timestampTz('reopened_at')->nullable();

            // Why it is as it should be, in somebody's own words, and the amount they were looking
            // at. Another amount is another question, and the explanation no longer answers it.
            $table->text('explanation')->nullable();
            $table->foreignId('explained_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('explained_at')->nullable();
            $table->decimal('explained_amount', 20, 6)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'fingerprint'], 'books_audit_findings_once_per_company');
            $table->index(['company_id', 'check_key', 'gone_at'], 'books_audit_findings_open_index');
            $table->index(['last_sweep_id', 'check_key']);
        });

        $this->check('books_audit_findings', 'books_audit_findings_is_about_two_companies', 'other_company_id IS NULL OR other_company_id <> company_id');
        $this->check('books_audit_findings', 'books_audit_findings_stretch_is_ordered', 'starts_on <= ends_on');
        $this->check('books_audit_findings', 'books_audit_findings_seen_in_order', 'first_seen_at <= last_seen_at AND (gone_at IS NULL OR gone_at >= last_seen_at)');
        $this->check('books_audit_findings', 'books_audit_findings_money_names_its_currency', 'amount IS NULL OR currency_code IS NOT NULL');
        $this->check('books_audit_findings', 'books_audit_findings_explanation_is_whole', <<<'SQL'
            (explained_at IS NULL) = (explanation IS NULL) AND (explanation IS NULL OR btrim(explanation) <> '')
            AND (explained_at IS NOT NULL OR explained_amount IS NULL)
        SQL);

        /*
         * A request to put something right names one finding: one from the checks on the books, or
         * one from the audit of a past period against its own law. Two columns, so that each is a
         * real foreign key.
         */
        Schema::table('legal_audit_remediation_requests', function (Blueprint $table): void {
            $table->foreignId('legal_audit_finding_id')->nullable()->change();
            $table->foreignId('books_audit_finding_id')->nullable()->after('legal_audit_finding_id')
                ->constrained('books_audit_findings')->cascadeOnDelete();
            $table->index(['books_audit_finding_id', 'requested_at'], 'legal_audit_remediation_requests_books_index');
        });

        $this->check(
            'legal_audit_remediation_requests',
            'legal_audit_remediation_requests_names_one_finding',
            'num_nonnulls(legal_audit_finding_id, books_audit_finding_id) = 1',
        );

        $this->allowTaskKinds(Task::KINDS);
    }

    public function down(): void
    {
        $added = [Task::AUDIT_REMEDIATION, Task::AUDIT_REVIEW];
        DB::table('tasks')->whereIn('kind', $added)->delete();
        $this->allowTaskKinds(array_values(array_diff(Task::KINDS, $added)));

        DB::table('legal_audit_remediation_requests')->whereNotNull('books_audit_finding_id')->delete();
        DB::statement('ALTER TABLE legal_audit_remediation_requests DROP CONSTRAINT IF EXISTS legal_audit_remediation_requests_names_one_finding');

        Schema::table('legal_audit_remediation_requests', function (Blueprint $table): void {
            $table->dropIndex('legal_audit_remediation_requests_books_index');
            $table->dropConstrainedForeignId('books_audit_finding_id');
            $table->foreignId('legal_audit_finding_id')->nullable(false)->change();
        });

        Schema::dropIfExists('books_audit_findings');
        Schema::dropIfExists('books_audit_units');
        Schema::dropIfExists('books_audit_methods');
        Schema::dropIfExists('books_audit_sweeps');
    }

    /** @param  list<string>  $kinds */
    private function allowTaskKinds(array $kinds): void
    {
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_kind_known');
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN ('.self::quoted($kinds).'))');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)', $table, $name, trim($expression)));
    }
};
