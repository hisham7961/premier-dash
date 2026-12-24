<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;

/** The first to hear of another profile, so that whoever hears of it next already works with the right parties. */
final readonly class HearsOfParties implements HearsOfAChange
{
    public function __construct(private PartyBook $parties, private CompanyKnowledge $knowledge) {}

    public function changed(LegalEntity $company, Change $change): void
    {
        if ($change->kind === Change::PROFILE) {
            $this->parties->goBy($this->knowledge->of($company));
        }
    }
}
