<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A number for each Odoo account that is another one as soon as a record of it changed, and when that was.
 *
 * Whoever writes a record of an account that a figure is read from raises it: a reading that brought, changed,
 * took away or gave back a row, a pass over the mirror that changed one, a repair. A reading that brought
 * nothing leaves it. One call too many costs an answer worked out again. One too few is a wrong figure until
 * the answer kept of it runs out, so in doubt it is called.
 *
 * It lives in the shared part of the domain because the mirror writes it and the figures read it.
 */
final class AccountVersion
{
    /**
     * The number is the time in millionths of a second and always above the one before, so that an account
     * that is emptied and read again never comes back to a number it had.
     */
    public static function raise(int $connectionId): void
    {
        DB::update(<<<'SQL'
            update odoo_connections
               set figures_version = greatest(figures_version + 1, (extract(epoch from clock_timestamp()) * 1000000)::bigint),
                   figures_changed_at = ?
             where id = ?
            SQL, [CarbonImmutable::now()->format('Y-m-d H:i:s.uP'), $connectionId]);
    }

    /**
     * @param  array<int, int>  $connectionIds
     * @return array<int, int> account => its number, nought where nothing of it was ever read
     */
    public static function of(array $connectionIds): array
    {
        return $connectionIds === [] ? [] : DB::table('odoo_connections')->whereIn('id', $connectionIds)->orderBy('id')
            ->pluck('figures_version', 'id')->map(intval(...))->all();
    }

    /** Moves when a record of any account changed. */
    public static function ofAll(): int
    {
        return (int) DB::table('odoo_connections')->sum('figures_version');
    }

    /**
     * When a record of each account last changed. An account of which none ever arrived is not in it.
     *
     * @param  array<int, int>  $connectionIds
     * @return array<int, CarbonImmutable> account => when
     */
    public static function changedAt(array $connectionIds): array
    {
        return $connectionIds === [] ? [] : DB::table('odoo_connections')->whereIn('id', $connectionIds)->whereNotNull('figures_changed_at')
            ->orderBy('id')->pluck('figures_changed_at', 'id')
            ->map(static fn (string $at): CarbonImmutable => CarbonImmutable::parse($at))->all();
    }
}
