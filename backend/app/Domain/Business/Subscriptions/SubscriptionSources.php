<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\OdooConnection;

/**
 * Whether the Odoo accounts behind a company scope record subscriptions at all.
 *
 * {@see SubscriptionAvailability} answers this for one connection. A metric is asked over a
 * company scope, which may span several connections, so the question has a second form: does
 * *any* account in this scope record subscriptions? That is the form the recurring-revenue
 * figures need, and this is the only place that asks it.
 *
 * It exists because of a question the fact rows cannot answer. An empty subscription count means
 * one of two things — this Odoo records subscriptions and none is running, or this Odoo has no
 * subscription model — and the mirror looks identical either way, because there are no rows in
 * both cases. The first is a genuine nought and the owner should see `0.000`. The second has
 * nothing to count, and V3 §58 forbids treating missing data as zero, which is what a nought
 * there would be. The difference is recorded on the connection by the probe, so that is where
 * the answer has to come from.
 *
 * Memoised per request. A dashboard asks for a dozen metrics over one scope and every one of
 * them would otherwise repeat the same two queries.
 */
final class SubscriptionSources
{
    /** @var array<string, bool> */
    private static array $discovered = [];

    /** @var array<string, array{en: string, ar: string}|null> */
    private static array $details = [];

    /**
     * Whether any Odoo account behind these companies records subscriptions.
     *
     * An empty company scope answers false, which withholds the figure rather than publishing a
     * nought — the right direction, because a reader with no company in scope has no book to
     * report an empty one for.
     *
     * @param  list<int>  $companyIds
     */
    public static function anyDiscovered(array $companyIds): bool
    {
        if ($companyIds === []) {
            return false;
        }

        $key = self::keyFor($companyIds);

        if (array_key_exists($key, self::$discovered)) {
            return self::$discovered[$key];
        }

        foreach (self::connectionsOf($companyIds) as $connection) {
            if (SubscriptionAvailability::of($connection)->isDiscovered()) {
                return self::$discovered[$key] = true;
            }
        }

        return self::$discovered[$key] = false;
    }

    /**
     * The sentence that says why there is no figure, in both languages.
     *
     * One connection in scope gives its own reason, which is the useful case: it distinguishes
     * "this database has no subscription model", "it has one and the integration user may not
     * read it" — a thing the owner can fix in Odoo in a minute — and "nobody has asked yet".
     * Several connections cannot share one sentence without picking a winner, so they get a
     * plain count instead and the connections screen carries the per-account detail.
     *
     * @param  list<int>  $companyIds
     * @return array{en: string, ar: string}|null
     */
    public static function absenceReason(array $companyIds): ?array
    {
        if ($companyIds === []) {
            return null;
        }

        $key = self::keyFor($companyIds);

        if (array_key_exists($key, self::$details)) {
            return self::$details[$key];
        }

        $connections = self::connectionsOf($companyIds);

        if (count($connections) === 1) {
            return self::$details[$key] = SubscriptionAvailability::of($connections[0])->message();
        }

        if ($connections === []) {
            return self::$details[$key] = null;
        }

        $count = count($connections);

        return self::$details[$key] = [
            'en' => 'None of the '.$count.' Odoo accounts in scope records subscriptions, recurring plans or'
                .' recurring contracts. The connections screen says which, for each account.',
            'ar' => 'لا يسجّل أيٌّ من حسابات أودو الـ'.$count.' في النطاق اشتراكات أو خططاً متكررة أو عقوداً'
                .' متكررة. تبيّن شاشة الاتصالات الحالة لكل حساب على حدة.',
        ];
    }

    /**
     * The English half, for the places that carry a single `detail` string.
     *
     * {@see Metric} holds one `detail` and one `detail_ar`, and
     * `Unavailable::describe()` is what fills them; this returns the English sentence so a
     * caller holding only the one field still says something true. Readers wanting both take
     * {@see absenceReason()}.
     *
     * @param  list<int>  $companyIds
     */
    public static function absenceDetail(array $companyIds): ?string
    {
        return self::absenceReason($companyIds)['en'] ?? null;
    }

    /**
     * The Arabic half, for the same reason.
     *
     * @param  list<int>  $companyIds
     */
    public static function absenceDetailAr(array $companyIds): ?string
    {
        return self::absenceReason($companyIds)['ar'] ?? null;
    }

    /**
     * Forget what was memoised. For tests that change a connection mid-request.
     */
    public static function forget(): void
    {
        self::$discovered = [];
        self::$details = [];
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<OdooConnection>
     */
    private static function connectionsOf(array $companyIds): array
    {
        $ids = Company::query()
            ->whereIn('id', $companyIds)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        return OdooConnection::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** @param  list<int>  $companyIds */
    private static function keyFor(array $companyIds): string
    {
        sort($companyIds);

        return implode(',', $companyIds);
    }
}
