<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** What a brief asks every piece: what happened to one company in a span of days. */
final readonly class BriefAsk
{
    private const ALL = 1_000_000;

    /**
     * @param  User|null  $reader  null where it is prepared for whoever may read it later. Then each fact says what it needs
     * @param  bool  $wantsAll  whoever asks counts what it leaves out, so nothing is left out before
     */
    public function __construct(public Knowledge $who, public DateRange $days, public ?User $reader = null, public bool $wantsAll = false) {}

    /** Whether it may name what not everybody may read. Work for nobody under a ceiling is told what somebody with its list is. */
    public function isForWhoeverMayRead(): bool
    {
        return $this->reader === null && ! app(AuthorityCeiling::class)->stands();
    }

    /** How many of one sort a part tells. */
    public function most(int $otherwise): int
    {
        return $this->wantsAll ? self::ALL : $otherwise;
    }
}
