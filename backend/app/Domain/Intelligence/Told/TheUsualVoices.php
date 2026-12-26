<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Support\ReadOnce;
use Illuminate\Support\Facades\DB;

/**
 * Who speaks until somebody decided it: the shop for its orders, whoever takes the payment for the payment, the bank for
 * what moved, the carrier for the parcel. Two shops are two shops and both speak. A table somebody brought in speaks
 * where nobody else tells the same; beside a shop it may be the same orders a second time, so it stays outside and the
 * figure says so.
 */
final readonly class TheUsualVoices implements SaysWhoSpeaks
{
    /** Kinds of a source in the order they are believed in. A kind that is not named comes after all of them. */
    private const array FIRST = [
        'orders' => [['store', 'marketplace', 'app']],
        'returns' => [['store', 'marketplace', 'app']],
        'charges' => [['payment_account'], ['store', 'marketplace']],
        'refunds' => [['payment_account'], ['store', 'marketplace']],
        'disputes' => [['payment_account'], ['store', 'marketplace']],
        'payouts' => [['payment_account', 'marketplace', 'carrier']],
        'movements' => [['bank_account'], ['payment_account']],
        'parcels' => [['carrier', 'warehouse'], ['store', 'marketplace']],
        'ad_days' => [['ad_account', 'marketplace']],
        'subscriptions' => [['app', 'system', 'payment_account']],
    ];

    public function __construct(private SaysHowFarItIsRead $read) {}

    public function of(array $companies, string $fact, string $dataset): array
    {
        $telling = $this->read->of($companies, $dataset);

        if ($telling === []) {
            return [];
        }

        $kinds = ReadOnce::of('kinds of the sources '.implode(',', $companies), static fn (): array => DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->pluck('kind', 'id')->all());
        $ranks = [];

        foreach ($telling as $one) {
            $ranks[$one->company][self::rank($dataset, (string) ($kinds[$one->source] ?? ''))][] = new Voice($one->company, $one->source);
        }

        return array_merge(...array_map(static fn (array $ofOne): array => $ofOne[min(array_keys($ofOne))], array_values($ranks)));
    }

    /** Where a dataset has no order, each source tells of something of its own, as two services do, and all are heard. */
    private static function rank(string $dataset, string $kind): int
    {
        $order = self::FIRST[$dataset] ?? [];

        return array_find_key($order, static fn (array $together): bool => in_array($kind, $together, true)) ?? count($order);
    }
}
