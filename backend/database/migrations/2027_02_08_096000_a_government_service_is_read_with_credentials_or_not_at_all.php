<?php

declare(strict_types=1);

use App\Domain\Legal\Fetch\FetchOutcome;
use App\Models\LegalSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The ninth kind of source, and what a government's own data service needs before anybody reads it.
 *
 * An official text is sometimes published somewhere that is none of the first eight, and calling it
 * an official website of an authority would say more about it than anybody knows.
 *
 * A data service answers whoever holds its credentials. This platform holds none, so permission to
 * read one over the network is refused by the database until something can carry them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->check('legal_sources', 'legal_sources_kind_known', sprintf('kind IN (%s)', self::listed(LegalSource::KINDS)));
        $this->check('legal_source_checks', 'legal_source_checks_outcome_known', sprintf('outcome IN (%s)', self::listed(['fetched', ...FetchOutcome::REASONS])));

        DB::statement("UPDATE legal_sources SET fetch_allowed = false WHERE kind = 'government_api' AND fetch_allowed");
        $this->check('legal_sources', 'legal_sources_service_needs_credentials', "kind <> 'government_api' OR fetch_allowed = false");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_sources DROP CONSTRAINT IF EXISTS legal_sources_service_needs_credentials');

        // Not valid for what is already there: a row of the ninth kind stays readable.
        $this->check('legal_sources', 'legal_sources_kind_known', sprintf('kind IN (%s)', self::listed(array_diff(LegalSource::KINDS, ['other_official']))), 'NOT VALID');
        $this->check('legal_source_checks', 'legal_source_checks_outcome_known', sprintf('outcome IN (%s)', self::listed(array_diff(['fetched', ...FetchOutcome::REASONS], ['needs_credentials']))), 'NOT VALID');
    }

    private function check(string $table, string $name, string $condition, string $how = ''): void
    {
        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition}) {$how}");
    }

    /** @param  array<array-key, string>  $words */
    private static function listed(array $words): string
    {
        return implode(', ', array_map(static fn (string $word): string => "'{$word}'", array_values($words)));
    }
};
