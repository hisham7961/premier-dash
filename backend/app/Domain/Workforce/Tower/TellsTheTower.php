<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;

/**
 * A piece that has something to count in an office, found by its tag. Until it stands the tower says that its count is
 * not known, and never that it is nought.
 */
interface TellsTheTower
{
    /** One of {@see Tower::OF_OTHERS}. */
    public function group(): string;

    /**
     * By a key of lower case letters, which a page has its words for. Whatever this reader may not read is not in the query.
     *
     * @return array<string, Builder>
     */
    public function counts(WorkforceOffice $office, User $reader): array;

    /** @param  iterable<mixed>  $records  @return list<array{id: int, title: array{en: string|null, ar: string|null}, state: string, at: string|null, to: string|null}> */
    public function lines(iterable $records, User $reader): array;
}
