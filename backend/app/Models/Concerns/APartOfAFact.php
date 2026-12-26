<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;

/**
 * A line, an event or a cost of one thing. It goes in, changes and leaves with what it belongs to (`parent_id`).
 *
 * @property int $parent_id
 * @property string $key
 */
trait APartOfAFact
{
    use ReadAsItsDatasetSays;

    public static function dataset(): Dataset
    {
        return Datasets::part(substr((new static)->getTable(), 7));
    }

    /** @return array<string, string> */
    private static function common(): array
    {
        return ['parent_id' => 'integer'];
    }
}
