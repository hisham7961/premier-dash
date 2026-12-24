<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Models\Jurisdiction;
use App\Models\LegalSourceChange;

/** Where nothing outside of the law listens. */
final class NobodyIsTold implements TellsOfTheLaw
{
    public function reads(LegalSourceChange $change, array $companies): void {}

    public function stands(Jurisdiction $place): void {}
}
