<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

/**
 * The words a drafted contract is kept in. One place, so that the table, the service and both clients
 * name the same thing by the same name.
 */
final class ContractVocabulary
{
    /** Clauses the business wrote and approves, with places left open. Contracts are drafted from it. */
    public const TEMPLATE = 'template';

    /** One contract being written, from a template and from what is on record. */
    public const DRAFT = 'draft';

    /** @var list<string> */
    public const KINDS = [self::TEMPLATE, self::DRAFT];

    /** The kinds of contract the register knows, by the same names. */
    public const TYPES = ['supply', 'customer', 'service', 'lease', 'distribution', 'loan', 'intercompany', 'confidentiality', 'other'];

    /**
     * What a contract of each kind usually has a clause about. Headings to begin a template from, and
     * nothing under them: the words are the business's own.
     *
     * @var array<string, list<string>>
     */
    public const HEADINGS = [
        'supply' => ['parties', 'subject', 'price', 'delivery', 'warranty', 'liability', 'term', 'ending', 'law', 'notices', 'signatures'],
        'customer' => ['parties', 'subject', 'price', 'delivery', 'duties', 'liability', 'term', 'ending', 'law', 'notices', 'signatures'],
        'service' => ['parties', 'subject', 'duties', 'price', 'confidentiality', 'liability', 'term', 'ending', 'law', 'notices', 'signatures'],
        'lease' => ['parties', 'premises', 'term', 'price', 'deposit', 'upkeep', 'ending', 'law', 'notices', 'signatures'],
        'distribution' => ['parties', 'territory', 'duties', 'price', 'delivery', 'confidentiality', 'term', 'ending', 'law', 'notices', 'signatures'],
        'loan' => ['parties', 'drawing', 'price', 'repayment', 'duties', 'ending', 'law', 'notices', 'signatures'],
        'intercompany' => ['parties', 'services', 'price', 'duties', 'term', 'ending', 'law', 'notices', 'signatures'],
        'confidentiality' => ['parties', 'secret', 'use', 'term', 'liability', 'law', 'notices', 'signatures'],
        'other' => ['parties', 'subject', 'duties', 'price', 'term', 'ending', 'law', 'notices', 'signatures'],
    ];

    public const ENGLISH = 'en';

    public const ARABIC = 'ar';

    /** One paper with both, clause by clause. */
    public const BOTH = 'both';

    /** @var list<string> */
    public const LANGUAGES = [self::ENGLISH, self::ARABIC, self::BOTH];

    /* ── How a version came to be. ── */

    public const WRITTEN = 'written';

    /** Put together from an approved template and what is on record. Nobody has read it yet. */
    public const COMPOSED = 'composed';

    /** The same clauses with more of their places filled. */
    public const FILLED = 'filled';

    /** One clause put in the words of a model. */
    public const WORDED = 'worded';

    /** The words of a model, which somebody read and made the business's own. */
    public const TAKEN_OVER = 'taken_over';

    /** @var list<string> */
    public const HOW = [self::WRITTEN, self::COMPOSED, self::FILLED, self::WORDED, self::TAKEN_OVER];

    /* ── Whose words a clause is in. ── */

    public const BY_TEMPLATE = 'template';

    public const BY_PERSON = 'person';

    public const BY_MODEL = 'model';

    /* ── Where it stands. Worked out and never stored. ── */

    public const IN_WORK = 'in_work';

    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const SIGNED = 'signed';

    public const PUT_ASIDE = 'put_aside';

    /** @var list<string> */
    public const STATES = [self::IN_WORK, self::AWAITING_APPROVAL, self::APPROVED, self::REFUSED, self::SIGNED, self::PUT_ASIDE];

    /** More clauses than any contract here has. A list without an end is a mistake in a client. */
    public const MOST_CLAUSES = 120;

    public const LONGEST_HEADING = 200;

    public const LONGEST_CLAUSE = 12_000;

    /** @return list<string> the languages a text in this one is written in */
    public static function writtenIn(string $language): array
    {
        return $language === self::BOTH ? [self::ENGLISH, self::ARABIC] : [$language];
    }
}
