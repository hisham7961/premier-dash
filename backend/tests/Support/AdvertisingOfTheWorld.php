<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\ReadAsFarAsItTells;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\ConnectSource;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** What an invented account tells of its days, its campaigns and what it claims, and what an invented shop sold beside it. */
trait AdvertisingOfTheWorld
{
    use AsksForFigures;
    use EnterpriseWorld;

    /**
     * Days of one campaign that are alike.
     *
     * @param  array<string, mixed>  $as  fields of each day; `orders` and `value` are what is claimed on it
     */
    private function advertised(ConnectSource $account, string $campaign, string $from, string $to, array $as = []): void
    {
        $rows = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $claims = $as['claims'] ?? (isset($as['orders']) ? [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'is_counted' => true, 'number' => (string) $as['orders'], 'value' => (string) ($as['value'] ?? '0')]] : []);
            $fields = array_diff_key($as, array_flip(['orders', 'value', 'claims']));
            $rows[] = $fields + ['key' => implode('/', [$campaign, $as['ad_key'] ?? '', $as['country'] ?? '', $day->toDateString()]), 'on_day' => $day->toDateString(), 'campaign_key' => $campaign, 'currency' => $account->currency, 'spend' => '100', 'shown' => 10000, 'clicks' => 200, 'is_final' => true, 'children' => ['ad_claims' => $claims]];
        }

        foreach (array_chunk($rows, 200) as $some) {
            $this->takeIn($account, 'ad_days', $some);
        }
    }

    /** @param  array<string, mixed>  $as */
    private function campaign(ConnectSource $account, string $key, string $name, string $since, array $as = []): void
    {
        $this->takeIn($account, 'campaigns', [['key' => $key, 'seen_at' => $since.'T06:00:00Z', 'level' => 'campaign', 'name' => $name, 'state' => 'on', 'currency' => $account->currency, ...$as]]);
    }

    /**
     * So many orders of a day, alike.
     *
     * @param  array<string, mixed>  $as
     */
    private function sold(ConnectSource $shop, string $from, string $to, int $aDay, string $total, array $as = []): void
    {
        $rows = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            for ($one = 1; $one <= $aDay; $one++) {
                $key = $day->format('md').'-'.$one.($as['number_ends'] ?? '');
                $rows[] = array_diff_key($as, ['number_ends' => 0]) + ['key' => $key, 'number' => $key, 'seen_at' => $day->toDateString().'T10:00:00Z', 'placed_at' => $day->toDateString().'T10:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'currency' => $shop->currency, 'goods' => $total, 'total' => $total, 'tax' => '0', 'is_tax_inside' => false];
            }
        }

        foreach (array_chunk($rows, 200) as $some) {
            $this->takeIn($shop, 'orders', $some);
        }
    }

    /**
     * How far each source is read, by its number. The others are read whole.
     *
     * @param  array<int, array{0: string, 1: string}>  $spans
     */
    private function readAs(array $spans): void
    {
        $this->app->bind(SaysHowFarItIsRead::class, static fn (): SaysHowFarItIsRead => new readonly class($spans) implements SaysHowFarItIsRead
        {
            public function ahead(array $companies, array $datasets): void {}

            /** @param  array<int, array{0: string, 1: string}>  $spans */
            public function __construct(private array $spans) {}

            public function of(array $companies, string $dataset): array
            {
                return array_map(function (Reach $one): Reach {
                    [$from, $to] = $this->spans[$one->source] ?? ['2026-01-01', BusinessTime::today()->toDateString()];

                    return new Reach($one->company, $one->source, $one->name, $from, $to);
                }, (new ReadAsFarAsItTells)->of($companies, $dataset));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed> with the blocks by their names
     */
    private function page(string $key, array $question = [], mixed $by = null): array
    {
        $question += ['companies' => (string) $this->ours->id, 'start' => '2026-05-01', 'end' => '2026-05-31', 'currency' => 'KWD'];
        $told = $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/marketing.{$key}?".http_build_query($question))->assertOk()->json('data');

        return ['blocks' => array_column($told['blocks'], null, 'key')] + $told;
    }

    /**
     * The value of a tile or a cell, shortly.
     *
     * @param  ?array<string, mixed>  $figure
     */
    private static function short(?array $figure): ?string
    {
        if ($figure === null) {
            return null;
        }

        $value = $figure['value'] ?? null;

        return $value === null ? 'none: '.($figure['reason'] ?? '') : (string) (is_array($value) ? ($value['amount'] ?? json_encode($value)) : $value);
    }

    /**
     * @param  array<string, mixed>  $block  of figures
     * @return array<string, ?string>
     */
    private static function tiles(array $block): array
    {
        return array_map(self::short(...), array_column($block['tiles'], 'value', 'key'));
    }

    /** Its digits without the noughts nobody needs, and no more than three after the point. */
    private static function plain(?array $figure): ?string
    {
        $told = self::short($figure);

        return $told === null || preg_match('/^-?\d+(\.\d+)?$/', $told) !== 1 ? $told : (string) BigDecimal::of($told)->toScale(3, RoundingMode::Down)->strippedOfTrailingZeros();
    }
}
