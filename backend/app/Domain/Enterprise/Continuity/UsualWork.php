<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

/** The work every trading company has under another name, so that what the center finds can be proposed as needed by something. */
final class UsualWork
{
    public const SELLING = 'selling';

    public const BEING_PAID = 'being_paid';

    public const DELIVERING = 'delivering';

    public const BUYING = 'buying';

    public const BEING_FOUND = 'being_found';

    public const RUNNING = 'running';

    public const ALL = [self::SELLING, self::BEING_PAID, self::DELIVERING, self::BUYING, self::BEING_FOUND, self::RUNNING];

    /** What a source of each kind is to the company and which work needs it. A kind that is not here is nothing anybody waits for. */
    public const OF_A_SOURCE = [
        'store' => ['store', self::SELLING], 'marketplace' => ['store', self::SELLING], 'payment_account' => ['payer', self::BEING_PAID], 'bank_account' => ['service', self::BEING_PAID], 'warehouse' => ['service', self::DELIVERING],
        'ad_account' => ['service', self::BEING_FOUND], 'project' => ['cloud', self::RUNNING], 'app' => ['app', self::RUNNING], 'system' => ['connection', self::RUNNING],
    ];
}
