<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Analytics\Support\Recurrence;
use App\Models\AppSetting;

/**
 * What is looked at without anybody asking, and how often.
 *
 * What ships is a default and what the settings say wins, one subject at a time, read again on
 * every pass. This is the organisation's rhythm of looking; what a person is interrupted by is
 * theirs, and stays with their notice rules.
 */
final class MonitoringSubjects
{
    public const REGULATORY_CHANGES = 'regulatory_changes';

    public const SALES = 'sales';

    public const TAX_THRESHOLDS = 'tax_thresholds';

    public const CRITICAL_RISKS = 'critical_risks';

    public const TRANSACTIONS = 'transactions';

    public const MISSING_INVOICES = 'missing_invoices';

    public const MISSING_DOCUMENTS = 'missing_documents';

    public const RECONCILIATIONS = 'reconciliations';

    public const OBLIGATIONS = 'obligations';

    public const FINANCIAL_READINESS = 'financial_readiness';

    public const RISK = 'risk';

    public const TAX = 'tax';

    public const INTERNATIONAL_TRANSACTIONS = 'international_transactions';

    public const FILINGS = 'filings';

    public const RENEWALS = 'renewals';

    public const ANNUAL_AUDIT = 'annual_audit';

    /** @var array<string, string> */
    public const DEFAULTS = [
        self::REGULATORY_CHANGES => Recurrence::DAILY,
        self::SALES => Recurrence::DAILY,
        self::TAX_THRESHOLDS => Recurrence::DAILY,
        self::CRITICAL_RISKS => Recurrence::DAILY,
        self::TRANSACTIONS => Recurrence::WEEKLY,
        self::MISSING_INVOICES => Recurrence::WEEKLY,
        self::MISSING_DOCUMENTS => Recurrence::WEEKLY,
        self::RECONCILIATIONS => Recurrence::MONTHLY,
        self::OBLIGATIONS => Recurrence::MONTHLY,
        self::FINANCIAL_READINESS => Recurrence::MONTHLY,
        self::RISK => Recurrence::QUARTERLY,
        self::TAX => Recurrence::QUARTERLY,
        self::INTERNATIONAL_TRANSACTIONS => Recurrence::QUARTERLY,
        self::FILINGS => Recurrence::ANNUAL,
        self::RENEWALS => Recurrence::ANNUAL,
        self::ANNUAL_AUDIT => Recurrence::ANNUAL,
    ];

    private const SETTING = 'legal.monitoring.cadence.';

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::DEFAULTS);
    }

    public static function exists(string $subject): bool
    {
        return isset(self::DEFAULTS[$subject]);
    }

    /** What the settings say, or the default where they say nothing this platform knows. */
    public static function cadenceOf(string $subject): string
    {
        $chosen = AppSetting::get(self::SETTING.$subject);

        return is_string($chosen) && Recurrence::exists($chosen) ? $chosen : self::DEFAULTS[$subject];
    }

    /** @return list<string> the subjects whose turn comes at this rhythm */
    public static function on(string $cadence): array
    {
        return array_values(array_filter(self::all(), static fn (string $subject): bool => self::cadenceOf($subject) === $cadence));
    }

    public static function change(string $subject, string $cadence, ?int $by): void
    {
        AppSetting::set(self::SETTING.$subject, $cadence, 'legal', false, $by);
    }
}
