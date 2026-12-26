<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

use RuntimeException;

final class UnknownDataset extends RuntimeException
{
    public function __construct(public readonly string $dataset)
    {
        parent::__construct("There is no dataset called {$dataset}.");
    }
}
