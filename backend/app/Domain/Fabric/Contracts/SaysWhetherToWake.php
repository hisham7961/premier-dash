<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** Whether something that happened may set anything off now. Answered in the center; asked before every turn. */
interface SaysWhetherToWake
{
    /** Its source is with this company no more, or its account is over. That does not come back. */
    public const TAKEN_AWAY = 'source_taken_away';

    /** @return ?string null where it may, {@see self::TAKEN_AWAY}, or a code for why it waits */
    public function whyNot(int $company, ?int $source): ?string;
}
