<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a company's tax settings said before somebody changed them.
 *
 * The settings are one row that is written over. Whoever says that a company is not registered any more
 * wrote over the days and the number it was registered under, and those are what its earlier returns
 * were filed under. The database keeps the row as it was, whichever part of the platform changes it.
 */
return new class extends Migration
{
    private const KEPT = 'registration_state, registered_from, registered_until, registration_number, enabled_categories, reports_visible, note';

    public function up(): void
    {
        Schema::create('company_tax_setting_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('registration_state', 16);
            $table->date('registered_from')->nullable();
            $table->date('registered_until')->nullable();
            $table->string('registration_number', 64)->nullable();
            $table->json('enabled_categories')->nullable();
            $table->boolean('reports_visible')->default(true);
            $table->text('note')->nullable();
            $table->foreignId('stated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('stated_at')->nullable();
            $table->timestampTz('replaced_at');
            $table->index(['company_id', 'id']);
        });

        $kept = self::KEPT;
        $old = implode(', ', array_map(static fn (string $column): string => 'old.'.trim($column), explode(',', $kept)));

        // A change to anything else in the row says nothing new about tax.
        DB::unprepared(<<<SQL
            create or replace function premier_company_tax_is_remembered() returns trigger as \$\$
            begin
                if to_jsonb(new) - array['id', 'updated_by_user_id', 'created_at', 'updated_at']
                    is distinct from to_jsonb(old) - array['id', 'updated_by_user_id', 'created_at', 'updated_at'] then
                    insert into company_tax_setting_versions (company_id, {$kept}, stated_by, stated_at, replaced_at)
                    values (old.company_id, {$old}, old.updated_by_user_id, old.updated_at, now());
                end if;

                return new;
            end;
            \$\$ language plpgsql
        SQL);
        DB::unprepared('create trigger company_tax_settings_are_remembered before update on company_tax_settings
            for each row execute function premier_company_tax_is_remembered()');

        // The person may go, and the row then says that somebody stated it. Nothing else in it moves.
        DB::unprepared(<<<'SQL'
            create or replace function premier_company_tax_version_is_kept() returns trigger as $$
            begin
                if to_jsonb(new) - 'stated_by' is distinct from to_jsonb(old) - 'stated_by' then
                    raise exception 'what a company said about its tax is kept as it was said (row %)', old.id
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared('create trigger company_tax_setting_versions_are_kept before update on company_tax_setting_versions
            for each row execute function premier_company_tax_version_is_kept()');
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists company_tax_settings_are_remembered on company_tax_settings');
        DB::unprepared('drop function if exists premier_company_tax_is_remembered()');
        Schema::dropIfExists('company_tax_setting_versions');
        DB::unprepared('drop function if exists premier_company_tax_version_is_kept()');
    }
};
