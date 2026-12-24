<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of record that can hang on a theme, an objective or a piece of work of a plan: an opportunity, a finding, a
 * decision. The piece that keeps those records declares it, tagged with the name of this interface.
 */
interface HangsOnAPlan
{
    /** Its lasting name, such as `opportunity`: the one the search finds these records under, because that is how one is chosen. */
    public function kind(): string;

    /** @return class-string<Model> */
    public function model(): string;

    /**
     * How these records are called and where they are opened, as this reader may see them. One that is left out is told
     * as withheld.
     *
     * @param  list<int>  $ids
     * @return array<int, Found> by the number of the record
     */
    public function tell(Knowledge $who, array $ids, User $reader): array;
}
