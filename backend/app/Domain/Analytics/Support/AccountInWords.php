<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Sync\AccountHealth;
use App\Domain\Sync\SyncFailure;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Illuminate\Support\Facades\Lang;

/**
 * What is said of one Odoo account wherever somebody is told about it: what its datasets are called,
 * and why nothing arrives from it.
 *
 * Kept with the shared pieces, because an alert, an insight and three pages all say it. A reader who is
 * told of `accounting_entries` in one place and of journal entries in the next looks for two things.
 */
final class AccountInWords
{
    /** @return array{en: string, ar: string} the key itself where nobody has named the dataset */
    public static function dataset(string $key): array
    {
        $say = static fn (string $locale): string => Lang::has('odoo.dataset.'.$key, $locale, false)
            ? (string) trans('odoo.dataset.'.$key, [], $locale)
            : $key;

        return ['en' => $say('en'), 'ar' => $say('ar')];
    }

    /**
     * @param  list<string>  $keys
     * @return array{en: string, ar: string}
     */
    public static function datasets(array $keys, int $most = 3): array
    {
        return self::few(array_map(self::dataset(...), $keys), $most);
    }

    /**
     * The first few of several names, and how many more there are.
     *
     * @param  list<array{en: string, ar: string}>  $names
     * @return array{en: string, ar: string}
     */
    public static function few(array $names, int $most = 3): array
    {
        $said = array_slice($names, 0, $most);
        $more = count($names) - count($said);

        return [
            'en' => implode(', ', array_column($said, 'en')).($more > 0 ? " and {$more} more" : ''),
            'ar' => implode('، ', array_column($said, 'ar')).($more > 0 ? " و{$more} غيرها" : ''),
        ];
    }

    /**
     * How old figures are, in the form each language counts in: hours at first, and whole days after.
     *
     * @param  int  $inHours  below this many the hours are said
     * @return array{en: string, ar: string}
     */
    public static function age(int $hours, int $inHours = 24): array
    {
        [$count, $en, $ar] = $hours < $inHours
            ? [$hours, 'hour', ['ساعة واحدة', 'ساعتان', 'ساعات', 'ساعة', 'ساعة']]
            : [intdiv($hours, 24), 'day', ['يوم واحد', 'يومان', 'أيام', 'يوماً', 'يوم']];
        $tail = $count % 100;

        return [
            'en' => $count.' '.$en.($count === 1 ? '' : 's'),
            'ar' => match (true) {
                $count === 1 => $ar[0],
                $count === 2 => $ar[1],
                $tail >= 3 && $tail <= 10 => $count.' '.$ar[2],
                $tail > 10 => $count.' '.$ar[3],
                default => $count.' '.$ar[4],
            },
        ];
    }

    /**
     * Why nothing is being read from this account, and what to do about it. Null where nothing is known
     * to be wrong with the account itself.
     *
     * A step of its setup that is still open comes first: nothing is asked of Odoo before it is done.
     *
     * @return array{title: array{en: string, ar: string}, fix: array{en: string, ar: string}}|null
     */
    public static function trouble(OdooConnection $connection): ?array
    {
        $open = OdooSetupGuide::blockingSynchronisation($connection);

        if ($open !== null) {
            $words = OdooSetupGuide::inWords($open['key'], $open['reason']);

            return ['title' => $words['reason_text'], 'fix' => $words['step_title']];
        }

        return AccountHealth::of($connection)['reason'];
    }

    /**
     * Why the last readings of one dataset failed, or null where the last one did not.
     *
     * @return array{category: string, title: array{en: string, ar: string}, fix: array{en: string, ar: string}}|null
     */
    public static function troubleWith(SyncCheckpoint $dataset): ?array
    {
        return $dataset->consecutive_failures > 0 ? SyncFailure::describe($dataset->last_error_code) : null;
    }
}
