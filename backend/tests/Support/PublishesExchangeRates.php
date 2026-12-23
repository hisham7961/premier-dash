<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Exchange rates an authority published, put on record and said yes to over the wire. The rates are invented.
 *
 * Needs `BuildsAnApprovedRule`, for the accepted text they are read from.
 */
trait PublishesExchangeRates
{
    use SignsInAfresh;

    /** @return array<string, string|null> one line of a list, for these days */
    private static function rateOf(string $of, string $in, string $from, string $to): array
    {
        [$ofAmount, $ofCurrency] = explode(' ', $of);
        [$inAmount, $inCurrency] = explode(' ', $in);

        return [
            'of_amount' => $ofAmount, 'of_currency' => $ofCurrency, 'in_amount' => $inAmount, 'in_currency' => $inCurrency,
            'holds_from' => $from, 'holds_to' => $to,
        ];
    }

    /** @param  list<array<string, string|null>>  $rates */
    private function recorded(User $by, Jurisdiction $place, array $rates, ?int $text = null): TestResponse
    {
        return $this->callAs($by, 'POST', '/api/v1/legal/jurisdictions/'.$place->id.'/exchange-rates', [
            'legal_source_version_id' => $text ?? $this->acceptedSourceText()->id, 'source_locator' => 'Table 2', 'rates' => $rates,
        ]);
    }

    /** @param  list<array<string, string|null>>  $rates */
    private function published(User $by, Jurisdiction $place, array $rates): int
    {
        $list = (int) $this->recorded($by, $place, $rates)->assertCreated()->json('data.id');
        $this->callAs($by, 'POST', '/api/v1/legal/jurisdictions/'.$place->id.'/exchange-rates/'.$list.'/approve')->assertOk();

        return $list;
    }
}
