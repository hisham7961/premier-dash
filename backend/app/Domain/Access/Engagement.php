<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\UserLegalEntityAccess;

/**
 * What an engagement can name, and what each thing it names opens.
 *
 * Three different questions, kept apart because an adviser is given them apart. The areas are the
 * pages. The categories are what may be read on those pages: a page opened without its category shows
 * that something is there and that it is withheld. Taking a copy away is a third thing again.
 */
final class Engagement
{
    public const DISCIPLINES = ['accounting', 'tax', 'audit', 'law', 'other'];

    /** The pages of the legal centre an engagement can name. */
    public const AREAS = ['obligations', 'filings', 'tax', 'documents', 'corporate', 'cases', 'rules', 'reports'];

    /** What is usually asked of each, as a starting point on the form. Nothing is opened by it. */
    public const USUAL_AREAS = [
        'accounting' => ['obligations', 'filings', 'tax', 'reports'],
        'tax' => ['obligations', 'filings', 'tax', 'rules'],
        'audit' => ['obligations', 'filings', 'documents', 'reports'],
        'law' => ['obligations', 'documents', 'corporate', 'cases', 'rules'],
        'other' => ['obligations'],
    ];

    public const ACCOUNTING = 'accounting';

    public const PAYROLL = 'payroll';

    public const OWNERS = 'owners';

    public const PRIVILEGED = 'privileged';

    /**
     * Each category, the column that says it is open and the permissions it stands for.
     *
     * Permissions that exist already, so that a figure or a name is withheld from an adviser by the
     * same check that withholds it from anybody else.
     *
     * @var array<string, array{column: string, keys: list<string>}>
     */
    public const CATEGORIES = [
        self::ACCOUNTING => ['column' => 'opens_accounting', 'keys' => [
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]],
        self::PAYROLL => ['column' => 'opens_payroll', 'keys' => [Permissions::FINANCE_VIEW_PAYROLL_EXPENSES]],
        self::OWNERS => ['column' => 'opens_owners', 'keys' => [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]],
        self::PRIVILEGED => ['column' => 'opens_privileged', 'keys' => [Permissions::LEGAL_VIEW_PRIVILEGED]],
    ];

    /**
     * What an area opens beside its pages: where a company is registered for tax stands on the tax
     * pages and in the corporate file, and whoever is let into either is let in to read it.
     *
     * @var array<string, list<string>>
     */
    private const AREA_KEYS = [
        'tax' => [Permissions::TAX_VIEW_REGISTRATIONS],
        'corporate' => [Permissions::TAX_VIEW_REGISTRATIONS],
    ];

    /**
     * The records that stand on a day, under the part that opens them. These are the days the calendar
     * gives an adviser and the days a notice tells them of.
     *
     * One that stands on a record no part opens, such as a contract, a period being closed or somebody's
     * task, would tell of a part that was left shut.
     *
     * @var array<string, list<string>>
     */
    private const DAYS = [
        'obligations' => ['duty', 'evidence'],
        'documents' => ['document', 'letter'],
        'corporate' => ['registration', 'act', 'agreement', 'dividend'],
        'cases' => ['case', 'risk'],
        'rules' => ['rule', 'change'],
    ];

    /** A piece of work. Its day is told to whoever has it, whatever part of the centre it is about. */
    public const WORK = 'task';

    /**
     * The kinds of notice that tell of a day. One reaches an adviser where it says on what record the day
     * stands and their engagement opens those.
     */
    public const TELL_OF_A_DAY = [
        'legal_deadline_approaching',
        'legal_obligation_overdue',
        'legal_renewal_due',
        'legal_regulation_changed',
    ];

    /** The kinds that are written to one person: a question of theirs, work given to them, their own account. */
    public const TELL_WHAT_IS_THEIRS = [
        'legal_adviser_request',
        'legal_work_given',
        'account_recovery',
    ];

    /**
     * Every other kind there is. None of them reaches anybody from outside.
     *
     * Nothing asks this list: what is on neither of the two above is not told. It is here so that a kind
     * added tomorrow is decided about on the day it is added, and a test holds it to that.
     */
    public const NEVER_TOLD = [
        'rival_change',
        'workforce_given',
        'workforce_waits',
        'workforce_trouble',
        'workforce_day',
        'workforce_message',
        'workforce_meeting',
        'daily_summary',
        'executive_brief',
        'strategy_incident',
        'strategy_brief',
        'strategy_brief_critical',
        'scheduled_report',
        'large_order',
        'large_payment',
        'overdue_invoice',
        'low_stock',
        'expiring_stock',
        'target_reached',
        'target_at_risk',
        'budget_overspent',
        'sync_failing',
        'product_paper_expiring',
        'audit_findings',
        'legal_guardrail',
        'legal_approval_pending',
        'decision_waiting',
        'legal_monitoring',
        'legal_source_unreachable',
        'legal_closing_unfinished',
        'legal_officer',
        'legal_product_case',
        'legal_sanctions_match',
        'legal_filing_answered',
        'strategy_watch_change',
        'strategy_reminder',
        'legal_work_health',
        'odoo_key_expiring',
        'odoo_key_expired',
        'security_event',
        'malware_scan',
        'enterprise_source',
    ];

    /** The state of an engagement as the person engaged is told it. */
    public const STANDING = 'standing';

    public const NOT_BEGUN = 'not_begun';

    public const ENDED = 'ended';

    public const REVOKED = 'revoked';

    /**
     * Every permission this engagement stands for, and not one more.
     *
     * @return list<string>
     */
    public static function keysOf(UserLegalEntityAccess $engagement): array
    {
        return self::keysFor($engagement->areas ?? [], self::opened($engagement), (bool) $engagement->may_take_copies);
    }

    /**
     * The same for terms nobody has agreed yet, so that whoever offers them can be held to them.
     *
     * @param  array<array-key, mixed>  $areas
     * @param  list<string>  $categories
     * @return list<string>
     */
    public static function keysFor(array $areas, array $categories, bool $copies): array
    {
        $keys = [Permissions::LEGAL_VIEW];

        foreach ($categories as $category) {
            $keys = [...$keys, ...(self::CATEGORIES[$category]['keys'] ?? [])];
        }

        // Everything the books of a company on Odoo open with opens the statements of books kept here.
        if (in_array(self::PAYROLL, $categories, true) && in_array(Permissions::FINANCE_VIEW_BANK_BALANCES, $keys, true)) {
            $keys[] = Permissions::BOOKS_VIEW_STATEMENTS;
        }

        foreach (self::AREA_KEYS as $area => $opens) {
            $keys = in_array($area, $areas, true) ? [...$keys, ...$opens] : $keys;
        }

        if ($copies) {
            $keys[] = Permissions::REPORTS_EXPORT;

            // A copy of what they were let in to read may have tax in it. Nobody else needs this one.
            if (array_intersect([Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE], $keys) !== []) {
                $keys[] = Permissions::TAX_EXPORT;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param  array<array-key, mixed>  $areas  what an engagement opens
     * @return list<string> the kinds of record whose days it gives
     */
    public static function daysUnder(array $areas): array
    {
        return array_merge(...array_values(array_intersect_key(self::DAYS, array_flip($areas))));
    }

    /**
     * Whether a notice may reach somebody from outside. What is not opened here does not, so a kind nobody
     * has thought about yet stays inside.
     *
     * @param  ?string  $record  the kind of record whose day it tells of, where it says so
     * @param  list<string>  $areas  what is open to them where it is about
     * @param  bool  $theirs  whether it is written to them and to nobody else
     */
    public static function tells(string $kind, ?string $record, array $areas, bool $theirs): bool
    {
        return match (true) {
            in_array($kind, self::TELL_WHAT_IS_THEIRS, true) => $theirs,
            in_array($kind, self::TELL_OF_A_DAY, true) => $record === self::WORK ? $theirs : in_array($record, self::daysUnder($areas), true),
            default => false,
        };
    }

    /** @return list<string> the categories this engagement opens */
    public static function opened(UserLegalEntityAccess $engagement): array
    {
        return array_keys(array_filter(self::CATEGORIES, static fn (array $category): bool => (bool) $engagement->{$category['column']}));
    }

    public static function stateOf(UserLegalEntityAccess $engagement): string
    {
        return match (true) {
            $engagement->revoked_at !== null => self::REVOKED,
            $engagement->expires_at !== null && ! $engagement->expires_at->isFuture() => self::ENDED,
            $engagement->starts_at !== null && $engagement->starts_at->isFuture() => self::NOT_BEGUN,
            default => self::STANDING,
        };
    }
}
