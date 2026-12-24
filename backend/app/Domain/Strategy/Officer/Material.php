<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Approvals\ApprovalOperation;

/**
 * What always needs a person, as a closed list. The officer may prepare some of it. It carries out none, and no
 * mandate can say otherwise: a mandate knows only the duties, and none of these is one.
 */
final class Material
{
    public const CHANGE_OF_THE_STRATEGY = 'change_of_the_strategy';

    public const ALLOCATION = 'allocation';

    public const CAMPAIGN = 'campaign';

    public const PRICE = 'price';

    public const BUDGET = 'budget';

    public const CONTRACT = 'contract';

    public const HIRING = 'hiring';

    public const INVESTMENT = 'investment';

    public const SUPPLIER_ORDER = 'supplier_order';

    public const WORD_TO_CUSTOMERS = 'word_to_customers';

    public const REGULATED_ACT = 'regulated_act';

    public const DISCLOSURE = 'disclosure';

    public const TRANSACTION = 'transaction';

    public const ALL = [
        self::CHANGE_OF_THE_STRATEGY, self::ALLOCATION, self::CAMPAIGN, self::PRICE, self::BUDGET, self::CONTRACT, self::HIRING, self::INVESTMENT,
        self::SUPPLIER_ORDER, self::WORD_TO_CUSTOMERS, self::REGULATED_ACT, self::DISCLOSURE, self::TRANSACTION,
    ];

    /**
     * What is prepared here up to the yes of a person, and the operation that yes is given to. The rest is decided
     * and done by people outside this platform, and the officer says so and no more.
     */
    public const DECIDED_BY = [
        self::CHANGE_OF_THE_STRATEGY => ApprovalOperation::STRATEGY_PLAN_APPROVE,
        self::ALLOCATION => ApprovalOperation::STRATEGY_DECISION_APPROVE,
        self::CAMPAIGN => ApprovalOperation::STRATEGY_DECISION_APPROVE,
        self::PRICE => ApprovalOperation::STRATEGY_REMEDY_APPROVE,
        self::BUDGET => ApprovalOperation::STRATEGY_DECISION_APPROVE,
        self::HIRING => ApprovalOperation::STRATEGY_DECISION_APPROVE,
        self::INVESTMENT => ApprovalOperation::STRATEGY_DECISION_APPROVE,
    ];

    /** What nobody finds a button for, in this platform or in the hands of the officer. */
    public const NEVER = ['publish', 'reply', 'buy', 'pay', 'contact', 'file', 'change_the_books', 'sign_in_as_somebody', 'approve', 'widen_its_own_mandate'];
}
