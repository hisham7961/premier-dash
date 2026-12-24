<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** The tables of one part of the strategic center, and a row in each. */
interface OneOfEach
{
    /** @return array<string, class-string<Model>> by a few words for what a row is */
    public function models(): array;

    /** One row in every one of them, for this company. Whoever makes it holds nothing in particular. */
    public function makeFor(LegalEntity $company, User $by): void;
}
