<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

/** What came of one look at what does not agree. */
final readonly class Looked
{
    public function __construct(public int $opened = 0, public int $explained = 0, public int $moved = 0, public int $settled = 0) {}
}
