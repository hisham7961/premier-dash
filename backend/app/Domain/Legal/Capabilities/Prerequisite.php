<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

/**
 * What a part of the centre needs that nobody can build into it: a law somebody approved, a paid
 * service, a connection an authority grants, a person who is allowed to sign.
 *
 * A closed list. Each has a kind, who has to supply it, and what is not said until then, in the
 * words of `lang/{en,ar}/legal_modules.php`. {@see TellsWhatIsThere} says which of them this
 * installation has. A page that works while one of these is missing is a page that says so, and not
 * a finished capability.
 */
final class Prerequisite
{
    /** @var list<string> What kind of thing it is, which is who can do something about it. */
    public const KINDS = [self::LAW, self::PERSON, self::SUBSCRIPTION, self::AUTHORITY, self::CONNECTION];

    public const LAW = 'law';

    public const PERSON = 'person';

    public const SUBSCRIPTION = 'subscription';

    public const AUTHORITY = 'authority';

    public const CONNECTION = 'connection';

    public const OFFICIAL_TEXTS = 'official_texts';

    public const APPROVED_RULES = 'approved_rules';

    public const OFFICIAL_FORMS = 'official_forms';

    public const QUALIFIED_REVIEW = 'qualified_review';

    public const PERMISSION_TO_READ = 'permission_to_read';

    public const AUTHORITY_PAPERS = 'authority_papers';

    public const AUTHORITY_CONNECTION = 'authority_connection';

    public const CORPORATE_REGISTER = 'corporate_register';

    public const EINVOICING_NETWORK = 'einvoicing_network';

    public const IP_OFFICE = 'ip_office';

    public const SANCTIONS_LISTS = 'sanctions_lists';

    public const INSURER_RECORDS = 'insurer_records';

    public const PAYROLL_SYSTEM = 'payroll_system';

    public const TAXONOMY_VALIDATOR = 'taxonomy_validator';

    public const LANGUAGE_MODEL = 'language_model';

    /** A model whose provider searches the web, which few of them do and each charges for. */
    public const WEB_SEARCH = 'web_search';

    /** Books of either kind: an Odoo account, or the entries of a company that is not on Odoo. */
    public const BOOKS = 'books';

    public const ODOO_ACCOUNT = 'odoo_account';

    public const MAIL_SERVICE = 'mail_service';

    public const OUTGOING_MAIL = 'outgoing_mail';

    public const PROFESSIONAL_REGISTER = 'professional_register';

    /** This installation has it. */
    public const THERE = 'there';

    /** It has not, and what waits for it is not said. */
    public const MISSING = 'missing';

    /** It is asked for record by record and is never given once for all. */
    public const EACH_TIME = 'each_time';

    /** @var array<string, string> each with its kind */
    private const KIND_OF = [
        self::OFFICIAL_TEXTS => self::LAW,
        self::APPROVED_RULES => self::LAW,
        self::OFFICIAL_FORMS => self::LAW,
        self::QUALIFIED_REVIEW => self::PERSON,
        self::PERMISSION_TO_READ => self::CONNECTION,
        self::AUTHORITY_PAPERS => self::AUTHORITY,
        self::AUTHORITY_CONNECTION => self::AUTHORITY,
        self::CORPORATE_REGISTER => self::AUTHORITY,
        self::EINVOICING_NETWORK => self::AUTHORITY,
        self::IP_OFFICE => self::AUTHORITY,
        self::SANCTIONS_LISTS => self::SUBSCRIPTION,
        self::INSURER_RECORDS => self::CONNECTION,
        self::PAYROLL_SYSTEM => self::CONNECTION,
        self::TAXONOMY_VALIDATOR => self::SUBSCRIPTION,
        self::LANGUAGE_MODEL => self::SUBSCRIPTION,
        self::WEB_SEARCH => self::SUBSCRIPTION,
        self::BOOKS => self::CONNECTION,
        self::ODOO_ACCOUNT => self::CONNECTION,
        self::MAIL_SERVICE => self::CONNECTION,
        self::OUTGOING_MAIL => self::CONNECTION,
        self::PROFESSIONAL_REGISTER => self::AUTHORITY,
    ];

    /** Somebody has to give these for each thing anew, so no installation ever simply has them. */
    private const GIVEN_EACH_TIME = [self::QUALIFIED_REVIEW, self::AUTHORITY_PAPERS];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::KIND_OF);
    }

    public static function exists(string $key): bool
    {
        return isset(self::KIND_OF[$key]);
    }

    public static function kindOf(string $key): string
    {
        return self::KIND_OF[$key];
    }

    public static function isGivenEachTime(string $key): bool
    {
        return in_array($key, self::GIVEN_EACH_TIME, true);
    }

    /** @return array{kind: array{code: string, en: string, ar: string}, name: array{en: string, ar: string}, who: array{en: string, ar: string}, until_then: array{en: string, ar: string}} */
    public static function worded(string $key): array
    {
        $say = static fn (string $what): array => [
            'en' => (string) __('legal_modules.'.$what, locale: 'en'),
            'ar' => (string) __('legal_modules.'.$what, locale: 'ar'),
        ];

        return [
            'kind' => ['code' => self::kindOf($key), ...$say('kind.'.self::kindOf($key))],
            'name' => $say('needs.'.$key.'.name'),
            'who' => $say('needs.'.$key.'.who'),
            'until_then' => $say('needs.'.$key.'.until_then'),
        ];
    }
}
