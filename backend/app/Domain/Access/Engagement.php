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
        ]],
        self::PAYROLL => ['column' => 'opens_payroll', 'keys' => [Permissions::FINANCE_VIEW_PAYROLL_EXPENSES]],
        self::OWNERS => ['column' => 'opens_owners', 'keys' => [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]],
        self::PRIVILEGED => ['column' => 'opens_privileged', 'keys' => [Permissions::LEGAL_VIEW_PRIVILEGED]],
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
        $keys = [Permissions::LEGAL_VIEW];

        foreach (self::CATEGORIES as $category) {
            if ($engagement->{$category['column']}) {
                $keys = [...$keys, ...$category['keys']];
            }
        }

        return $engagement->may_take_copies ? [...$keys, Permissions::REPORTS_EXPORT] : $keys;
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
