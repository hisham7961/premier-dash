<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Support\ReadOnce;
use Illuminate\Support\Facades\DB;

/**
 * Why amounts of these companies come to no one amount, where they are kept in several Odoo accounts.
 *
 * An amount is added across accounts by a finished report of the group and by nothing else: there
 * somebody approved the policy, the rates and the dealings between the companies. A selection may
 * hold companies of two accounts all the same. What stands for one company, one customer or one
 * document is answered then as before, and a total over both says this instead.
 *
 * Counts and quantities are not amounts of the books. Quantities have their own question, {@see UnitKinds}.
 */
final class AccountsApart
{
    /** @param  list<int>  $companies  those whose amounts are in the sum */
    public static function among(array $companies): ?Metric
    {
        $companies = array_values(array_unique($companies));
        sort($companies);

        return count($companies) < 2 ? null : self::where(count(ReadOnce::of(
            'accounts of companies '.implode(',', $companies),
            static fn (): array => DB::table('companies')->whereIn('id', $companies)->whereNotNull('odoo_connection_id')
                ->distinct()->orderBy('odoo_connection_id')->pluck('odoo_connection_id')->map(static fn ($id): int => (int) $id)->all(),
        )));
    }

    /** The same where the number of accounts is known. */
    public static function where(int $accounts): ?Metric
    {
        if ($accounts < 2) {
            return null;
        }

        $say = static fn (string $locale): string => trans_choice('legal.books_kept_apart.why', $accounts, ['count' => $accounts], $locale)
            .' '.__('legal.books_kept_apart.choose', [], $locale);

        return Metric::missing(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $say('en'), $say('ar'), ['accounts' => $accounts]);
    }
}
