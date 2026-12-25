<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;

/**
 * Another center with something to say in the brief of a company, where it works for that company. While it does not,
 * it was not asked: the brief counts it neither as asked nor as silent, and is word for word what it was without it.
 * Tagged with the name of this interface.
 */
interface AddsToABrief
{
    public function speaksOf(LegalEntity $company): bool;

    public function part(BriefAsk $ask): ?BriefPart;
}
