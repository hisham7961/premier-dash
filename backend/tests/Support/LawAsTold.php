<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Models\LegalEntity;
use RuntimeException;

/** The law of one country as a test says it is, so that what the board does with it can be asked about. */
final class LawAsTold implements ReadsTheLaw
{
    public string $state = LegalStanding::CLEAR;

    public bool $fails = false;

    public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
    {
        if ($this->fails) {
            throw new RuntimeException('The law cannot be read.');
        }

        return new LegalStanding($this->state, asOf: now()->toDateString());
    }

    public function between(LegalEntity $one, LegalEntity $other): LegalStanding
    {
        return new LegalStanding(LegalStanding::NOT_RESEARCHED);
    }
}
