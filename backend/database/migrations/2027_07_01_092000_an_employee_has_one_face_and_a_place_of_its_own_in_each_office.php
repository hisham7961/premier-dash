<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who works in an office: its departments, its people of flesh and blood, and its employees.
 *
 * Name, face and title belong to the employee. Work, budget, rights, manager and state belong to the deployment,
 * which is that employee in one office. What it may do stands in versions, and a version that left the draft is
 * not changed any more.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_departments', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('key', 48);
            $table->string('name_en', 120);
            $table->string('name_ar', 120);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('lead_deployment_id')->nullable();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'key']);
            $table->index('parent_id');
            $table->index('lead_deployment_id');
            $table->index('manager_user_id');
            $table->foreign(['parent_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE workforce_departments ADD CONSTRAINT workforce_departments_not_under_itself CHECK (parent_id <> id)');

        Schema::create('workforce_people', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('part', 12)->default('member');
            $table->string('title_en', 120)->nullable();
            $table->string('title_ar', 120)->nullable();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->restrictOnDelete();
            // Set by nobody but themselves.
            $table->string('standing', 12)->default('available');
            $table->timestampTz('standing_until')->nullable();
            $table->jsonb('look')->default('{}');
            $table->date('from_on')->nullable();
            $table->date('until_on')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'user_id']);
            $table->index('user_id');
            $table->index('department_id');
            $table->index('manager_user_id');
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_people
            ADD CONSTRAINT workforce_people_part_known CHECK (part IN ('manager', 'reviewer', 'member', 'expert')),
            ADD CONSTRAINT workforce_people_standing_known CHECK (standing IN ('available', 'busy', 'away', 'off')),
            ADD CONSTRAINT workforce_people_not_their_own_manager CHECK (manager_user_id <> user_id),
            ADD CONSTRAINT workforce_people_days_in_order CHECK (until_on >= from_on)");

        Schema::create('workforce_employees', static function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 12);
            // Whose employee it is. A shared one is of the organisation, and seen in an office only by being deployed there.
            $table->foreignId('home_office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->string('template_key', 64)->nullable();
            $table->unsignedInteger('template_version')->nullable();
            $table->string('specialist', 64)->nullable();
            $table->string('officer', 12)->nullable();
            $table->string('name_en', 120);
            $table->string('name_ar', 120);
            $table->string('title_en', 160);
            $table->string('title_ar', 160);
            $table->text('about_en')->nullable();
            $table->text('about_ar')->nullable();
            $table->jsonb('look')->default('{}');
            $table->foreignId('for_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
            foreach (['home_office_id', 'for_user_id', 'created_by'] as $points) {
                $table->index($points);
            }
        });
        DB::statement("ALTER TABLE workforce_employees
            ADD CONSTRAINT workforce_employees_kind_known CHECK (kind IN ('dedicated', 'shared', 'group', 'personal')),
            ADD CONSTRAINT workforce_employees_only_a_shared_one_has_no_home CHECK ((kind = 'shared') = (home_office_id IS NULL)),
            ADD CONSTRAINT workforce_employees_a_personal_one_is_somebodys CHECK ((kind = 'personal') = (for_user_id IS NOT NULL)),
            ADD CONSTRAINT workforce_employees_officer_known CHECK (officer IN ('legal', 'strategy')),
            ADD CONSTRAINT workforce_employees_template_is_whole CHECK ((template_key IS NULL) = (template_version IS NULL))");

        Schema::create('workforce_deployments', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('workforce_employees')->restrictOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('manager_deployment_id')->nullable();
            // Who answers for it, always a person.
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('reviewer_deployment_id')->nullable();
            $table->unsignedSmallInteger('level')->default(1);
            $table->string('state', 12)->default('draft');
            $table->string('state_reason', 1000)->nullable();
            $table->timestampTz('state_at')->nullable();
            $table->unsignedBigInteger('version_id')->nullable();
            $table->unsignedSmallInteger('at_once')->default(1);
            $table->date('from_on')->nullable();
            $table->date('until_on')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state']);
            foreach (['employee_id', 'department_id', 'manager_user_id', 'manager_deployment_id', 'responsible_user_id', 'reviewer_user_id', 'reviewer_deployment_id', 'version_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['manager_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['reviewer_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_deployments
            ADD CONSTRAINT workforce_deployments_state_known CHECK (state IN ('draft', 'testing', 'in_review', 'approved', 'active', 'limited', 'suspended', 'retired')),
            ADD CONSTRAINT workforce_deployments_level_known CHECK (level BETWEEN 1 AND 4),
            ADD CONSTRAINT workforce_deployments_at_least_one CHECK (at_once > 0),
            ADD CONSTRAINT workforce_deployments_days_in_order CHECK (until_on >= from_on),
            ADD CONSTRAINT workforce_deployments_one_manager CHECK (num_nonnulls(manager_user_id, manager_deployment_id) <= 1),
            ADD CONSTRAINT workforce_deployments_one_reviewer CHECK (num_nonnulls(reviewer_user_id, reviewer_deployment_id) <= 1),
            ADD CONSTRAINT workforce_deployments_nobody_over_themselves CHECK (manager_deployment_id <> id AND reviewer_deployment_id <> id),
            ADD CONSTRAINT workforce_deployments_reviewer_is_not_the_manager CHECK (reviewer_user_id <> manager_user_id AND reviewer_deployment_id <> manager_deployment_id),
            ADD CONSTRAINT workforce_deployments_somebody_answers_for_it CHECK (state IN ('draft', 'retired') OR responsible_user_id IS NOT NULL),
            ADD CONSTRAINT workforce_deployments_work_by_a_version CHECK (state NOT IN ('approved', 'active', 'limited', 'suspended') OR version_id IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX workforce_deployments_once_in_an_office ON workforce_deployments (office_id, employee_id) WHERE state <> 'retired'");
        Schema::table('workforce_departments', static fn (Blueprint $table) => $table->foreign(['lead_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete());

        Schema::create('workforce_deployment_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id');
            $table->unsignedInteger('number');
            $table->string('state', 12)->default('draft');
            $table->jsonb('terms')->default('{}');
            $table->char('digest', 64)->nullable();
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->unique(['id', 'deployment_id']);
            $table->unique(['deployment_id', 'number']);
            foreach (['office_id', 'made_by', 'approval_id', 'approved_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_deployment_versions
            ADD CONSTRAINT workforce_deployment_versions_state_known CHECK (state IN ('draft', 'testing', 'in_review', 'approved', 'refused', 'replaced')),
            ADD CONSTRAINT workforce_deployment_versions_counted CHECK (number > 0),
            ADD CONSTRAINT workforce_deployment_versions_handed_in_with_a_digest CHECK (state = 'draft' OR digest IS NOT NULL),
            ADD CONSTRAINT workforce_deployment_versions_approved_by_somebody CHECK (state NOT IN ('approved', 'replaced') OR (approved_by IS NOT NULL AND approved_at IS NOT NULL)),
            ADD CONSTRAINT workforce_deployment_versions_holds_once_approved CHECK (effective_at IS NULL OR approved_at IS NOT NULL)");
        Schema::table('workforce_deployments', static fn (Blueprint $table) => $table->foreign(['version_id', 'id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete());

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_workforce_version_is_kept() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.state = 'draft' THEN RETURN OLD; END IF;
                    RAISE EXCEPTION 'a version that left the draft is kept' USING ERRCODE = 'check_violation';
                END IF;
                IF (NEW.office_id, NEW.deployment_id, NEW.number, NEW.made_by) IS DISTINCT FROM (OLD.office_id, OLD.deployment_id, OLD.number, OLD.made_by) THEN
                    RAISE EXCEPTION 'a version stays whose it is' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.state <> 'draft' AND (NEW.state = 'draft' OR (NEW.terms, NEW.digest) IS DISTINCT FROM (OLD.terms, OLD.digest)) THEN
                    RAISE EXCEPTION 'a version that left the draft is not changed: write a new one' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.approved_at IS NOT NULL AND (NEW.approved_by, NEW.approved_at, NEW.approval_id) IS DISTINCT FROM (OLD.approved_by, OLD.approved_at, OLD.approval_id) THEN
                    RAISE EXCEPTION 'who approved a version is kept' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION premier_workforce_deployment_is_at_home() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM workforce_employees WHERE id = NEW.employee_id AND home_office_id <> NEW.office_id) THEN
                    RAISE EXCEPTION 'only a shared employee works in several offices' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND (NEW.office_id, NEW.employee_id) IS DISTINCT FROM (OLD.office_id, OLD.employee_id) THEN
                    RAISE EXCEPTION 'a deployment stays of its office and its employee' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION premier_workforce_employee_stays_at_home() RETURNS trigger AS $$
            BEGIN
                IF (NEW.kind, NEW.home_office_id, NEW.for_user_id) IS DISTINCT FROM (OLD.kind, OLD.home_office_id, OLD.for_user_id) THEN
                    RAISE EXCEPTION 'an employee stays whose it was made for' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER workforce_deployment_versions_are_kept BEFORE UPDATE OR DELETE ON workforce_deployment_versions
                FOR EACH ROW EXECUTE FUNCTION premier_workforce_version_is_kept();
            CREATE TRIGGER workforce_deployments_are_at_home BEFORE INSERT OR UPDATE ON workforce_deployments
                FOR EACH ROW EXECUTE FUNCTION premier_workforce_deployment_is_at_home();
            CREATE TRIGGER workforce_employees_stay_at_home BEFORE UPDATE ON workforce_employees
                FOR EACH ROW EXECUTE FUNCTION premier_workforce_employee_stays_at_home();
        SQL);
    }

    public function down(): void
    {
        Schema::table('workforce_deployments', static fn (Blueprint $table) => $table->dropForeign(['version_id', 'id']));
        Schema::table('workforce_departments', static fn (Blueprint $table) => $table->dropForeign(['lead_deployment_id', 'office_id']));

        foreach (['workforce_deployment_versions', 'workforce_deployments', 'workforce_employees', 'workforce_people', 'workforce_departments'] as $table) {
            Schema::dropIfExists($table);
        }

        foreach (['premier_workforce_version_is_kept', 'premier_workforce_deployment_is_at_home', 'premier_workforce_employee_stays_at_home'] as $function) {
            DB::unprepared("DROP FUNCTION IF EXISTS {$function}()");
        }
    }
};
