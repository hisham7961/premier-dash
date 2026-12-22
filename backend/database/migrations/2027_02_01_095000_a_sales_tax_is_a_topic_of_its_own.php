<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A pack for a tax on sales charged by a state or a town is not a value added tax pack, and until
 * now that was the only topic it could be filed under.
 */
return new class extends Migration
{
    private const TOPICS = [
        'corporate_tax', 'value_added_tax', 'withholding_tax', 'payroll_and_social',
        'customs_and_trade', 'company_formation', 'licensing', 'accounting_and_audit',
        'governance_and_filings', 'employment', 'sector_specific', 'data_and_privacy', 'penalties',
    ];

    public function up(): void
    {
        $this->allow([...self::TOPICS, 'sales_tax']);
    }

    /** A pack filed under it stays as it is, and no more are taken. */
    public function down(): void
    {
        $this->allow(self::TOPICS, 'not valid');
    }

    /** @param  list<string>  $topics */
    private function allow(array $topics, string $forWhatIsThere = ''): void
    {
        $listed = implode(', ', array_map(static fn (string $topic): string => "'{$topic}'", $topics));

        DB::statement("alter table country_packs drop constraint country_packs_topic_known, add constraint country_packs_topic_known check (topic in ({$listed})) {$forWhatIsThere}");
    }
};
