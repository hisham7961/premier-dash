<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Strategy\Said;

/** A weak place in one sentence that names what it is about. A share is told beside it and not in it, for it has rights of its own. */
final class WeakSaid
{
    public static function of(Depends $its, Weak $one): Said
    {
        $line = static fn (array $ids, int $most = 3): array => self::both($its->inOneLine($ids, $most));

        return Said::of('enterprise_keep.weak.'.$one->kind, match ($one->kind) {
            Weak::CHAIN, Weak::CIRCLE => ['what' => $line($one->things, 6), 'n' => count($one->things)],
            Weak::SINGLE => ['n' => count($its->web->hangsOn($one->things[0]))],
            Weak::MOST_BY_ONE => [],
            default => ['with' => $line($one->with)],
        });
    }

    /** @return array{en: string, ar: string} */
    private static function both(?Said $line): array
    {
        return ['en' => $line?->in('en') ?? '', 'ar' => $line?->in('ar') ?? ''];
    }
}
