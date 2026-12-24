<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\Permissions;
use App\Models\User;

/**
 * The exports that are not one table: packages of several, and filings.
 *
 * A report names what a reader needs in order to have it, and a download is checked against that a
 * second time. These are put together outside this module, from parts of it and parts of others, so
 * what each one takes is declared here. A key that is not here cannot be exported at all.
 */
final class ReportPackages
{
    /** Everything behind a close: the statements, the checks, the tax, the rules, who signed. */
    public const AUDIT = 'audit_package';

    /** A year's statements with the facts about the entity they belong to. */
    public const ANNUAL = 'annual_report';

    /** One rendering of one version of a filing. */
    public const FILING = 'filing_document';

    /** One kept tax working, with every step, rule and record behind its figures. */
    public const TAX_WORKPAPER = 'tax_workpaper';

    /** What the compliance registers of one legal person rest on, who judged it and who opened it. */
    public const EVIDENCE = 'evidence_package';

    /** What an outside accountant or lawyer needs to start on one legal person, over a period. */
    public const ADVISOR = 'advisor_pack';

    /** A version of a feasibility paper of the strategic center. Whoever may not read the law reads the rest. */
    public const FEASIBILITY = 'feasibility_paper';

    /**
     * What one file of a kind can hold and another need not, beside the reports it carries. Named among
     * those, so that whoever may not have it is refused that file and not every one of its kind.
     */
    public const TAX_NUMBERS = 'tax_numbers';

    private const PARTS = [self::TAX_NUMBERS => Permissions::TAX_VIEW_REGISTRATIONS];

    /** @var list<string> */
    public const ALL = [self::AUDIT, self::ANNUAL, self::FILING, self::TAX_WORKPAPER, self::EVIDENCE, self::ADVISOR, self::FEASIBILITY];

    public static function has(string $key): bool
    {
        return in_array($key, self::ALL, true);
    }

    /** @return array{en: string, ar: string} */
    public static function label(string $key): array
    {
        return match ($key) {
            self::AUDIT => ['en' => 'Audit package', 'ar' => 'حزمة التدقيق'],
            self::ANNUAL => ['en' => 'Annual report', 'ar' => 'التقرير السنوي'],
            self::FILING => ['en' => 'Filing', 'ar' => 'الإقرار'],
            self::TAX_WORKPAPER => ['en' => 'Tax workpaper', 'ar' => 'ورقة عمل ضريبية'],
            self::EVIDENCE => ['en' => 'Evidence package', 'ar' => 'حزمة الأدلة'],
            self::ADVISOR => ['en' => 'Pack for an adviser', 'ar' => 'ملف عمل لمستشار'],
            self::FEASIBILITY => ['en' => 'Feasibility paper', 'ar' => 'دراسة جدوى'],
        };
    }

    /**
     * Whether somebody may have the whole of it.
     *
     * The whole or nothing: a package is one file, and a file with some of its tables taken out for
     * one reader would be a different package under the same name.
     *
     * @param  list<string>  $carries  the reports whose figures this one happens to hold, and the parts
     *                                 of {@see self::PARTS}, where that is not the same for every one
     *                                 of its kind
     */
    public static function permits(string $key, User $user, array $carries = []): bool
    {
        return self::has($key) && self::whatIsMissing($key, $user, $carries) === null && self::permitsReportsIn($key, $user, $carries);
    }

    /**
     * Whether somebody may read on a page what such a file says. It takes everything the file takes but
     * the permissions to carry it away.
     *
     * @param  list<string>  $carries
     */
    public static function mayBeRead(string $key, User $user, array $carries = []): bool
    {
        return self::has($key) && self::whatReadingLacks($key, $user, $carries) === null && self::permitsReportsIn($key, $user, $carries);
    }

    /**
     * The first permission somebody lacks for one, so that a refusal can name it.
     *
     * @param  list<string>  $carries
     */
    public static function whatIsMissing(string $key, User $user, array $carries = []): ?string
    {
        return $user->firstMissing(Permissions::filesNeed([...self::permissions($key), ...self::parts($carries)])) ?? self::whatItsReportsLack($key, $user, $carries)
            ?? self::whatItsJournalsLack($key, $user, $carries);
    }

    /**
     * A file with a statement in it carries what the statement does, and costs what taking that away costs.
     *
     * @param  list<string>  $carries
     */
    private static function whatItsJournalsLack(string $key, User $user, array $carries): ?string
    {
        foreach ([...self::reports($key), ...self::reportsAmong($carries)] as $report) {
            if (ReportCatalogue::has($report) && ReportCatalogue::get($report)->laysOpenJournals()) {
                return $user->firstMissing([Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS]);
            }
        }

        return null;
    }

    /**
     * And the first they lack to read on a page what it says.
     *
     * @param  list<string>  $carries
     */
    public static function whatReadingLacks(string $key, User $user, array $carries = []): ?string
    {
        return $user->firstMissing(array_merge(...array_map(Permissions::figuresNeed(...), [...self::permissions($key), ...self::parts($carries)])))
            ?? self::whatItsReportsLack($key, $user, $carries);
    }

    /** Whether everybody who may have it is known to hold a grant, so what the grant guards may be in it. */
    public static function takes(string $key, string $permission): bool
    {
        return in_array($permission, Permissions::filesNeed(self::permissions($key)), true);
    }

    /**
     * The reports whose figures it carries have the last word, whatever they take today.
     *
     * @param  list<string>  $carries
     */
    private static function permitsReportsIn(string $key, User $user, array $carries): bool
    {
        foreach ([...self::reports($key), ...self::reportsAmong($carries)] as $report) {
            if (! ReportCatalogue::has($report) || ! ReportCatalogue::get($report)->permits($user)) {
                return false;
            }
        }

        return true;
    }

    /** @param  list<string>  $carries */
    private static function whatItsReportsLack(string $key, User $user, array $carries): ?string
    {
        foreach ([...self::reports($key), ...self::reportsAmong($carries)] as $report) {
            $lacks = ReportCatalogue::has($report) ? ReportCatalogue::get($report)->whatIsMissing($user) : null;

            if ($lacks !== null) {
                return $lacks;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $carries
     * @return list<string> the permissions of the parts named among what a file carries
     */
    private static function parts(array $carries): array
    {
        return array_values(array_intersect_key(self::PARTS, array_flip($carries)));
    }

    /**
     * @param  list<string>  $carries
     * @return list<string>
     */
    private static function reportsAmong(array $carries): array
    {
        return array_values(array_diff($carries, array_keys(self::PARTS)));
    }

    /** @return list<string> what is in it, by the permissions it is declared behind */
    private static function permissions(string $key): array
    {
        $always = [Permissions::LEGAL_VIEW];

        return match ($key) {
            self::AUDIT => [
                ...$always,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_PROFIT,
                Permissions::FINANCE_VIEW_EXPENSES,
                Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                Permissions::FINANCE_VIEW_RECEIVABLES,
                Permissions::FINANCE_VIEW_PAYABLES,
                Permissions::FINANCE_VIEW_BANK_BALANCES,
                Permissions::FINANCE_VIEW_TAX,
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            ],
            // Names directors and owners.
            self::ANNUAL => [...$always, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES],
            // Each carries the report of the same tax besides, which may take more.
            self::FILING, self::TAX_WORKPAPER => [...$always, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE],
            // Every area of the registers, and two of them are closed without these.
            self::EVIDENCE => [...$always, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE],
            // The tax of the period and the names of the papers are both in it.
            self::ADVISOR => [...$always, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW_TAX],
            self::FEASIBILITY => [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_VIEW_FINANCE, Permissions::STRATEGY_EXPORT],
        };
    }

    /** @return list<string> the reports whose figures it carries */
    private static function reports(string $key): array
    {
        return match ($key) {
            self::AUDIT => ['trial_balance', 'balance_sheet', 'profit_and_loss', 'cash_flow_statement'],
            self::ANNUAL => ['balance_sheet', 'profit_and_loss', 'cash_flow_statement'],
            self::FILING, self::TAX_WORKPAPER, self::EVIDENCE, self::ADVISOR, self::FEASIBILITY => [],
        };
    }
}
