<?php

declare(strict_types=1);

namespace App\Domain\Research;

use Illuminate\Database\Eloquent\Model;

interface Observations
{
    /**
     * @param  Model  $version  a row of `research_page_versions`
     * @return list<Observation>
     */
    public function of(Model $version): array;
}
