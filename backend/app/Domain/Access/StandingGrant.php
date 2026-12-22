<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Which direct grants count at this moment.
 *
 * The one place that says it. A grant that was taken back, has run out or has not begun is on the
 * record too, so whatever reads the table without asking here would let its holder in.
 */
final class StandingGrant
{
    public const TABLE = 'user_legal_entity_access';

    /**
     * @template T of Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function only(Builder $query, string $table = self::TABLE): Builder
    {
        $query->whereNull($table.'.revoked_at')
            ->where(static fn ($beginning) => $beginning
                ->whereNull($table.'.starts_at')
                ->orWhere($table.'.starts_at', '<=', now()))
            ->where(static fn ($ending) => $ending
                ->whereNull($table.'.expires_at')
                ->orWhere($table.'.expires_at', '>', now()));

        return $query;
    }
}
