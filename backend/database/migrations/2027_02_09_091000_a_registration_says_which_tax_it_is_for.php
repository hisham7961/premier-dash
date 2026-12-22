<?php

declare(strict_types=1);

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Tax\TaxDomain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which tax a registration is for, and three more questions a qualified person answers.
 *
 * A registration's kind is free text, because an authority may ask for one nobody has met. Which tax
 * it is for has to be one of a closed list, or nothing can say whether the business is registered
 * for a tax in a country on a day. It is empty for a licence, which is no tax.
 *
 * One entity holds one registration for one tax in one place on any day. A tax group that files
 * under one number is several entities, and each has its own row.
 *
 * Where an entity is resident, whether its dealings with a place make it answerable there, and
 * whether a supplier is entitled to a treaty's rate are asked and kept with the questions that were
 * already asked about a border.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_entity_registrations', function (Blueprint $table): void {
            $table->string('tax_domain', 32)->nullable();
            $table->index(['legal_entity_id', 'tax_domain']);
        });

        foreach (DB::table('legal_entity_registrations')->distinct()->pluck('kind') as $kind) {
            DB::table('legal_entity_registrations')->where('kind', $kind)->update(['tax_domain' => TaxDomain::ofRegistration((string) $kind)]);
        }

        $this->known('legal_entity_registrations', 'tax_domain', TaxDomain::REGISTRABLE);

        DB::statement('create extension if not exists btree_gist');
        DB::statement(<<<'SQL'
            alter table legal_entity_registrations
            add constraint legal_entity_registrations_one_per_tax_and_day exclude using gist (
                legal_entity_id with =,
                jurisdiction_id with =,
                tax_domain with =,
                daterange(coalesce(effective_from, registered_on), effective_to, '[]') with &&
            ) where (tax_domain is not null and jurisdiction_id is not null and status in ('active', 'suspended'))
        SQL);

        $this->known('cross_border_determinations', 'question', CrossBorderVocabulary::DETERMINED_QUESTIONS);
        $this->known('cross_border_determinations', 'subject_type', CrossBorderVocabulary::DETERMINED_SUBJECTS);
    }

    public function down(): void
    {
        DB::statement('alter table legal_entity_registrations drop constraint if exists legal_entity_registrations_one_per_tax_and_day');
        DB::statement('alter table legal_entity_registrations drop constraint if exists legal_entity_registrations_tax_domain_known');

        Schema::table('legal_entity_registrations', function (Blueprint $table): void {
            $table->dropIndex(['legal_entity_id', 'tax_domain']);
            $table->dropColumn('tax_domain');
        });
    }

    /** @param  list<string>  $values */
    private function known(string $table, string $column, array $values): void
    {
        $quoted = implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));

        DB::statement("alter table {$table} drop constraint if exists {$table}_{$column}_known");
        DB::statement("alter table {$table} add constraint {$table}_{$column}_known check ({$column} in ({$quoted}))");
    }
};
