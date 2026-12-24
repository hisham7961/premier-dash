<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

/**
 * The companies behind what an address names, for {@see AuthorityInView}.
 *
 * It looks a record up without asking who reads it, because it answers nobody: a number that is not
 * there and one of a company the reader never had both come to no company, and are refused alike.
 */
final class AddressedCompanies
{
    /** The parts of an address that are a legal entity or a company themselves. */
    private const ENTITY = ['entity', 'legalEntity'];

    private const COMPANY = 'company';

    /**
     * Records that stand at an address of their own, by the path that leads to them, and the table
     * that says whose they are.
     */
    private const RECORDS = [
        'legal/approvals' => 'approvals',
        'legal/closing/periods' => 'legal_closing_periods',
        'legal/closing/packages' => 'legal_closing_packages',
        'legal/closing/documents' => 'legal_closing_documents',
        'legal/closing/missing-data' => 'legal_closing_blockers',
        'legal/filings' => 'legal_filings',
        'legal/filings/documents' => 'legal_filing_artifacts',
        'legal/filings/submissions' => 'legal_filing_submissions',
        'legal/tax-adjustments' => 'legal_tax_adjustments',
        'legal/tax-book-entries' => 'legal_tax_book_entries',
        'legal/tax-credits' => 'legal_tax_credits',
        'legal/tax-liability-events' => 'legal_tax_liability_events',
        'legal/tax-payments' => 'legal_tax_payments',
        'legal/tax-period-results' => 'legal_tax_period_results',
        'legal/tax-place-figures' => 'legal_tax_place_figures',
        'legal/tax-provisions' => 'legal_tax_provisions',
        'legal/tax-refund-claims' => 'legal_tax_refund_claims',
        'legal/tax-workings' => 'calculation_artifacts',
        'tax/changes' => 'approvals',
        'tax/taxes' => 'taxes',
    ];

    /** A group of companies is about every one of them, whichever of them its reader has chosen. */
    private const GROUP = 'group';

    /** @return list<int>|null null where the address names nothing that belongs to a company */
    public static function of(?Route $route): ?array
    {
        $parameters = $route?->parameters() ?? [];

        foreach (self::ENTITY as $name) {
            if (isset($parameters[$name])) {
                return CompanyAuthority::companiesBehind(self::number($parameters[$name]));
            }
        }

        if (isset($parameters[self::GROUP])) {
            return DB::table('consolidation_group_companies')
                ->where('consolidation_group_id', self::number($parameters[self::GROUP]))
                ->orderBy('company_id')->pluck('company_id')->map(intval(...))->all();
        }

        if (isset($parameters[self::COMPANY])) {
            return [self::number($parameters[self::COMPANY])];
        }

        return $parameters === [] ? null : self::behindTheRecord((string) $route?->uri(), self::number(reset($parameters)));
    }

    /** @return list<string> every table named here, for whatever checks that it still says whose its rows are */
    public static function tables(): array
    {
        return array_values(self::RECORDS);
    }

    /** @return list<int>|null */
    private static function behindTheRecord(string $uri, int $id): ?array
    {
        $path = trim((string) preg_replace('#^api/v\d+/#', '', strstr($uri, '{', true) ?: ''), '/');
        $table = self::RECORDS[$path] ?? null;

        if ($table === null) {
            return null;
        }

        $row = (array) DB::table($table)->where('id', $id)->first();

        return match (true) {
            isset($row['legal_entity_id']) => CompanyAuthority::companiesBehind((int) $row['legal_entity_id']),
            isset($row['company_id']) => [(int) $row['company_id']],
            default => [],
        };
    }

    private static function number(mixed $named): int
    {
        return (int) ($named instanceof Model ? $named->getKey() : $named);
    }
}
