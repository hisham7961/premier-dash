<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/**
 * The words a product's safety file, an adverse event and a recall are kept in.
 *
 * Internal words throughout. A recall here is a case this business opened, not a notice to anybody,
 * and none of the states below says that something was sent.
 */
final class ProductSafetyVocabulary
{
    /** @var list<string> */
    public const SAFETY_DOCUMENTS = [
        'safety_assessment', 'safety_data_sheet', 'stability_report', 'challenge_test',
        'clinical_evidence', 'hazard_and_warning_data', 'product_information_file',
    ];

    /** A safety document is held and current, held and past its review interval, or absent. */
    public const HELD = 'held';

    public const STALE = 'stale';

    public const ABSENT = 'absent';

    /** @var list<string> */
    public const SAFETY_STATES = [self::HELD, self::STALE, self::ABSENT];

    /** Nobody has said yet how serious it was. Never read as a mild one. */
    public const NOT_KNOWN = 'not_known';

    /** @var list<string> */
    public const SERIOUS = ['serious', 'life_threatening', 'fatal'];

    /** @var list<string> */
    public const SEVERITIES = ['not_serious', ...self::SERIOUS, self::NOT_KNOWN];

    /** @var list<string> */
    public const EVENT_SOURCES = ['consumer', 'healthcare_professional', 'distributor', 'authority', 'other'];

    public const EVENT_RECORDED = 'recorded';

    public const EVENT_UNDER_ASSESSMENT = 'under_assessment';

    public const EVENT_ASSESSED = 'assessed';

    public const EVENT_CLOSED = 'closed';

    /** @var list<string> */
    public const EVENT_STATES = [
        self::EVENT_RECORDED, self::EVENT_UNDER_ASSESSMENT, self::EVENT_ASSESSED, self::EVENT_CLOSED,
    ];

    /** @var array<string, list<string>> */
    public const EVENT_TRANSITIONS = [
        self::EVENT_RECORDED => [self::EVENT_UNDER_ASSESSMENT, self::EVENT_CLOSED],
        self::EVENT_UNDER_ASSESSMENT => [self::EVENT_ASSESSED, self::EVENT_CLOSED],
        self::EVENT_ASSESSED => [self::EVENT_UNDER_ASSESSMENT, self::EVENT_CLOSED],
        self::EVENT_CLOSED => [],
    ];

    /** A recall takes product back; a field action corrects it where it is. */
    public const RECALL = 'recall';

    public const FIELD_ACTION = 'field_corrective_action';

    /** @var list<string> */
    public const RECALL_KINDS = [self::RECALL, self::FIELD_ACTION];

    public const RECALL_OPEN = 'open';

    public const RECALL_INVESTIGATING = 'investigating';

    public const RECALL_ACTING = 'acting';

    public const RECALL_CLOSED = 'closed';

    public const RECALL_NOT_NEEDED = 'not_needed';

    /** @var list<string> */
    public const RECALL_STATES = [
        self::RECALL_OPEN, self::RECALL_INVESTIGATING, self::RECALL_ACTING, self::RECALL_CLOSED,
        self::RECALL_NOT_NEEDED,
    ];

    /**
     * Which state a recall may move to. A closed case is reopened as a new case, so that the reason
     * it closed for is never overwritten by the reason it came back.
     *
     * @var array<string, list<string>>
     */
    public const RECALL_TRANSITIONS = [
        self::RECALL_OPEN => [self::RECALL_INVESTIGATING, self::RECALL_ACTING, self::RECALL_NOT_NEEDED],
        self::RECALL_INVESTIGATING => [self::RECALL_ACTING, self::RECALL_NOT_NEEDED],
        self::RECALL_ACTING => [self::RECALL_INVESTIGATING, self::RECALL_CLOSED],
        self::RECALL_CLOSED => [],
        self::RECALL_NOT_NEEDED => [],
    ];

    /**
     * What happens to words drafted for somebody outside.
     *
     * There is no `sent`. Approving a text says a person may use it; using it happens outside this
     * platform and nothing here can do it or claim that it was done.
     */
    public const TEXT_DRAFT = 'draft';

    public const TEXT_APPROVED = 'approved';

    public const TEXT_WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const TEXT_STATES = [self::TEXT_DRAFT, self::TEXT_APPROVED, self::TEXT_WITHDRAWN];

    /** @var list<string> */
    public const TEXT_AUDIENCES = ['authority', 'customers', 'distributors', 'public'];

    public static function eventMayMove(string $from, string $to): bool
    {
        return in_array($to, self::EVENT_TRANSITIONS[$from] ?? [], true);
    }

    public static function recallMayMove(string $from, string $to): bool
    {
        return in_array($to, self::RECALL_TRANSITIONS[$from] ?? [], true);
    }
}
