<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Support\ProvenanceLine;
use App\Models\Company;
use Carbon\CarbonImmutable;

/**
 * The provenance block every export carries: period, companies, currency, when it was made
 * and when the data behind it last arrived from Odoo.
 *
 * It is built from the export's own stored filters rather than from the request, because a
 * queued export is written by a worker that has no request — and because a file and the row
 * that describes it disagreeing about which companies it covered would make the audit trail
 * worthless. One builder, both callers.
 */
final class ReportMeta
{
    /**
     * `$about` adds what only some documents have: the legal `entity` they are for, the `rules` they
     * were worked out from, the `taxonomy` they are written in and what they were `scheduled` as, each
     * already in words.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{entity?: ?string, rules?: ?string, taxonomy?: ?string, scheduled?: string}  $about
     * @return array<string, mixed>
     */
    public static function build(array $filters, string $locale, array $about = []): array
    {
        /** @var list<int> $companyIds */
        $companyIds = is_array($filters['companies'] ?? null) ? array_values($filters['companies']) : [];

        $from = isset($filters['from']) ? (string) $filters['from'] : null;
        $to = isset($filters['to']) ? (string) $filters['to'] : null;

        return [
            'locale' => $locale,
            'period' => self::period($from, $to, $locale),
            'companies' => Company::query()
                ->whereIn('id', $companyIds)
                ->get()
                ->map(fn (Company $company): string => $company->displayName())
                ->implode(', '),
            'currency' => isset($filters['currency']) ? (string) $filters['currency'] : null,
            'generated' => CarbonImmutable::now()
                ->timezone((string) config('premier.business_timezone', 'Asia/Kuwait'))
                ->format('Y-m-d H:i'),
            'synced' => self::syncedAt($companyIds),
            ...$about,
        ];
    }

    /** A span of days in words, or null where neither end is known. */
    public static function period(?string $from, ?string $to, string $locale): ?string
    {
        $arabic = $locale === 'ar';

        return match (true) {
            $from !== null && $from === $to => $from,
            $from !== null && $to !== null => $arabic ? "من {$from} إلى {$to}" : "{$from} to {$to}",
            $from !== null => $arabic ? "من {$from}" : "from {$from}",
            $to !== null => $arabic ? "حتى {$to}" : "up to {$to}",
            default => null,
        };
    }

    /**
     * When the data behind an export was last pulled from Odoo, in business time.
     *
     * Scoped to the accounts the export's own companies belong to, and the OLDEST successful step
     * of each — {@see ProvenanceLine}, which is where that rule is implemented once. This used to
     * read the newest step of every account, so a file holding one account's figures claimed the
     * freshness of another's.
     *
     * Null when nothing in scope has synced yet, which the provenance block then omits rather than
     * printing a date that would be a guess.
     *
     * @param  list<int>  $companyIds
     */
    private static function syncedAt(array $companyIds): ?string
    {
        return app(ProvenanceLine::class)->statedAt($companyIds);
    }
}
