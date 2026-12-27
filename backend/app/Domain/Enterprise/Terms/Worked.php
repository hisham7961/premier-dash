<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Intelligence\Agreements\Period;
use App\Domain\Intelligence\Agreements\Reckoned;
use App\Models\EnterpriseTerm;

/** One term worked out for some days, or why it cannot be: nobody told what was bought is not that nothing was. */
final readonly class Worked
{
    /** @param  ?string  $why  a code of `enterprise_terms.why`; then there is no result */
    public function __construct(public EnterpriseTerm $term, public ?Reckoned $told, public ?string $why = null) {}

    /** @return list<Period> */
    public function periods(): array
    {
        return $this->told->periods ?? [];
    }

    /** The days that are counted now, or the last ones that were. */
    public function now(): ?Period
    {
        return array_last($this->periods());
    }
}
