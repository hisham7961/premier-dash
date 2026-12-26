<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Domain\Strategy\Said;

/** One of the nine areas of the center, and what is asked of whoever opens it beside viewing the center. */
final readonly class Area
{
    public function __construct(public string $key, public ?string $permission = null) {}

    public function title(): Said
    {
        return Said::of('enterprise_base.areas.'.$this->key.'.title');
    }

    /** The question the area answers. */
    public function about(): Said
    {
        return Said::of('enterprise_base.areas.'.$this->key.'.about');
    }
}
