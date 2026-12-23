<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whose books something was worked out from, as far as keeping it asks: the columns it is stored under,
 * the one name they have in a digest, and which rows are of them.
 *
 * Who may open those books is no concern of whoever keeps a working. That is asked in `Access`.
 */
interface WhoseBooks
{
    /** @return array{company_id: ?int, legal_entity_id: ?int} */
    public function columns(): array;

    /** @return array{company_id: int}|array{legal_entity_id: int} */
    public function named(): array;

    /**
     * Only the rows of these books.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function narrow(Builder $query): Builder;
}
