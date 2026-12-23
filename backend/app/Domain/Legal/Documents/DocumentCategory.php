<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

/**
 * The twelve kinds of legal document the owner enumerates, plus the one that says "nobody knows".
 *
 * R22.2 names all twelve and the house rule puts a vocabulary in one place. This is that place.
 *
 * ## `unclassified` is a value, not a missing value
 *
 * R22.4 is explicit: a document that matches no category is stored as `unclassified` *"rather than
 * defaulting to a category"*. The two are not the same row with a different confidence. A tax
 * certificate filed as a contract is a wrong fact about a document; a document filed as
 * unclassified is a true one, and the review queue is built on the difference. §35's "unknown is
 * not compliant" applies to a filing cabinet as much as to a position.
 *
 * So there is no default here, `exists()` refuses anything off the list, and nothing in this module
 * narrows `unclassified` on its own: a person or a classifier that names its method does it.
 *
 * ## Which of these end
 *
 * {@see MAY_END} is every kind whose paper can carry a last day: a licence, a contract, a guarantee of a
 * bank, an agreement among shareholders, and a paper nobody has classified, of which nobody can say that
 * it has none. An end date is asked for, read and counted for these. For the rest it is not asked for,
 * and one that is sent all the same is refused: an audit report with a last day is a paper filed under
 * the wrong kind, and dropping the day in silence would hide that. {@see EXPIRABLE} is the part of them that
 * is not complete without one, so that a list says "no end date" of a licence and not of a contract that
 * runs until somebody ends it. Neither says whether an end creates a duty: see `DocumentExpiry` for why
 * that is another question.
 */
final class DocumentCategory
{
    public const COMMERCIAL_LICENCE = 'commercial_licence';

    public const INCORPORATION_DOCUMENT = 'incorporation_document';

    public const TAX_CERTIFICATE = 'tax_certificate';

    public const CONTRACT = 'contract';

    public const BANK_DOCUMENT = 'bank_document';

    public const GOVERNMENT_CORRESPONDENCE = 'government_correspondence';

    public const SHAREHOLDER_DOCUMENT = 'shareholder_document';

    public const PRODUCT_CERTIFICATE = 'product_certificate';

    public const FINANCIAL_STATEMENT = 'financial_statement';

    public const AUDIT_REPORT = 'audit_report';

    public const REGULATORY_APPROVAL = 'regulatory_approval';

    public const LEGAL_OPINION = 'legal_opinion';

    /** Matched no category. Never a default, always a recorded answer. */
    public const UNCLASSIFIED = 'unclassified';

    /** @var list<string> The owner's twelve, in the order §22 lists them, then the honest one. */
    public const CATEGORIES = [
        self::COMMERCIAL_LICENCE,
        self::INCORPORATION_DOCUMENT,
        self::TAX_CERTIFICATE,
        self::CONTRACT,
        self::BANK_DOCUMENT,
        self::GOVERNMENT_CORRESPONDENCE,
        self::SHAREHOLDER_DOCUMENT,
        self::PRODUCT_CERTIFICATE,
        self::FINANCIAL_STATEMENT,
        self::AUDIT_REPORT,
        self::REGULATORY_APPROVAL,
        self::LEGAL_OPINION,
        self::UNCLASSIFIED,
    ];

    /**
     * The kinds whose paper can carry a last day.
     *
     * @var list<string>
     */
    public const MAY_END = [
        ...self::EXPIRABLE,
        self::INCORPORATION_DOCUMENT,
        self::CONTRACT,
        self::BANK_DOCUMENT,
        self::SHAREHOLDER_DOCUMENT,
        self::UNCLASSIFIED,
    ];

    /**
     * The kinds a missing last day is worth remarking on.
     *
     * @var list<string>
     */
    public const EXPIRABLE = [
        self::COMMERCIAL_LICENCE,
        self::TAX_CERTIFICATE,
        self::PRODUCT_CERTIFICATE,
        self::REGULATORY_APPROVAL,
    ];

    /**
     * The kinds whose contents name a counterparty, an owner or an account.
     *
     * Read by `DocumentDisclosure` to decide whether a title and a reference number need
     * `legal.view_sensitive_parties`. A commercial licence's number is the business's own and is on
     * every invoice it issues; a shareholder register names people who did not agree to be in this
     * database, and a bank document names an account.
     *
     * An authority's letter is among them because the register of letters withholds its subject from
     * the same reader, and the paper is filed under that subject.
     *
     * @var list<string>
     */
    public const NAMES_A_PARTY = [
        self::CONTRACT,
        self::BANK_DOCUMENT,
        self::GOVERNMENT_CORRESPONDENCE,
        self::SHAREHOLDER_DOCUMENT,
        self::LEGAL_OPINION,
    ];

    /**
     * Bilingual labels. Both, always: a filing cabinet half of whose drawers are labelled in a
     * language the owner does not file in is a cabinet they cannot use.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function labels(): array
    {
        return [
            self::COMMERCIAL_LICENCE => ['en' => 'Commercial licence', 'ar' => 'رخصة تجارية'],
            self::INCORPORATION_DOCUMENT => ['en' => 'Incorporation document', 'ar' => 'مستند تأسيس'],
            self::TAX_CERTIFICATE => ['en' => 'Tax certificate', 'ar' => 'شهادة ضريبية'],
            self::CONTRACT => ['en' => 'Contract', 'ar' => 'عقد'],
            self::BANK_DOCUMENT => ['en' => 'Bank document', 'ar' => 'مستند بنكي'],
            self::GOVERNMENT_CORRESPONDENCE => ['en' => 'Government correspondence', 'ar' => 'مراسلة حكومية'],
            self::SHAREHOLDER_DOCUMENT => ['en' => 'Shareholder document', 'ar' => 'مستند مساهمين'],
            self::PRODUCT_CERTIFICATE => ['en' => 'Product certificate', 'ar' => 'شهادة منتج'],
            self::FINANCIAL_STATEMENT => ['en' => 'Financial statement', 'ar' => 'قائمة مالية'],
            self::AUDIT_REPORT => ['en' => 'Audit report', 'ar' => 'تقرير تدقيق'],
            self::REGULATORY_APPROVAL => ['en' => 'Regulatory approval', 'ar' => 'موافقة تنظيمية'],
            self::LEGAL_OPINION => ['en' => 'Legal opinion', 'ar' => 'رأي قانوني'],
            self::UNCLASSIFIED => ['en' => 'Unclassified', 'ar' => 'غير مصنَّف'],
        ];
    }

    public static function exists(string $category): bool
    {
        return in_array($category, self::CATEGORIES, true);
    }

    public static function expires(string $category): bool
    {
        return in_array($category, self::MAY_END, true);
    }

    public static function namesAParty(string $category): bool
    {
        return in_array($category, self::NAMES_A_PARTY, true);
    }
}
