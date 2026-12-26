<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use App\Domain\Fabric\Lineage\FigureReference;
use App\Domain\Fabric\Lineage\FigureTold;
use App\Models\User;

/** Works a figure out for a reader and says what it rests on. The fabric keeps the facts and knows no figure. */
interface KnowsFigures
{
    /** Null where there is no such figure for this reader, or it does not rest on what sources told. */
    public function told(FigureReference $figure, User $reader): ?FigureTold;
}
