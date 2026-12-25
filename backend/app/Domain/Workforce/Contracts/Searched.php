<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Search\FoundGroup;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * A piece whose records are found by the search of an office. Tagged with the name of this interface in its
 * provider: `$this->app->tag([FindsResults::class], Searched::class)`.
 */
interface Searched
{
    /**
     * The office is in scope. Only what the reader may open is found and counted.
     *
     * @param  string  $words  folded by `Reading\Folded` and in small letters
     * @param  int  $most  of each group
     * @return list<FoundGroup>
     */
    public function find(WorkforceOffice $office, User $reader, string $words, int $most): array;
}
