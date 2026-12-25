<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A forecast names the way it was worked out and the number of that way. */
final class AMethodHasItsVersionTest extends TestCase
{
    /**
     * What each version says of one history over two steps, worked out by hand. A method that comes to say
     * something else takes a new number, and its line here is written anew beside it.
     *
     *   smoothing    10, then 13, 18.1 and 24.67, three tenths of the way each time
     *   season       up by ten a step, five below and five above in turn
     *   sparse       sizes 6, 6 and 12 give 7.2; gaps of 3 and 4 give 3.2; 7.2 over 3.2, and nine tenths of it
     */
    private const SAYS = [
        'naive 1' => [[10, 20, 30, 40], 2, ['40.0000', '40.0000']],
        'seasonal_naive 1' => [[10, 20, 30, 40], 2, ['30.0000', '40.0000']],
        'moving_average 1' => [[10, 20, 30, 40], 2, ['30.0000', '30.0000']],
        'exponential_smoothing 1' => [[10, 20, 30, 40], 2, ['24.6700', '24.6700']],
        'linear_trend 1' => [[10, 20, 30, 40], 2, ['50.0000', '60.0000']],
        'seasonal_trend 1' => [[5, 25, 25, 45, 45, 65, 65, 85], 2, ['85.0000', '105.0000']],
        'croston 1' => [[0, 0, 6, 0, 0, 6, 0, 0, 0, 12], 2, ['2.2500', '2.2500']],
        'croston_sba 1' => [[0, 0, 6, 0, 0, 6, 0, 0, 0, 12], 2, ['2.0250', '2.0250']],
    ];

    #[Test]
    public function every_method_has_a_version_and_that_version_says_what_it_said(): void
    {
        $now = array_map(static fn (string $method): string => $method.' '.ForecastMethod::VERSIONS[$method], ForecastMethod::ALL);
        self::assertEqualsCanonicalizing(array_keys(self::SAYS), $now);
        self::assertEqualsCanonicalizing(ForecastMethod::ALL, array_keys(ForecastMethod::VERSIONS));

        foreach (self::SAYS as $name => [$values, $season, $expected]) {
            $says = ForecastMethod::project(explode(' ', $name)[0], self::series($values), 2, $season);
            self::assertNotNull($says, $name);
            self::assertSame($expected, array_map(static fn ($one): string => (string) $one->toScale(4, RoundingMode::HalfUp), $says), $name);
        }
    }

    #[Test]
    public function a_projection_names_its_method_and_version_in_both_languages(): void
    {
        $told = (new ForecastEngine)->project(self::series([10, 20, 30, 40, 50, 60, 70, 80, 90, 100]), Grain::MONTH, 2)->jsonSerialize();

        self::assertSame(['linear_trend', '1'], [$told['method'], $told['method_version']]);
        self::assertStringEndsWith('Version 1 of this method.', $told['methodology']);
        self::assertStringEndsWith('الإصدار 1 من هذه الطريقة.', $told['methodology_ar']);
        self::assertSame(['en' => 'Moving average, version 2', 'ar' => 'المتوسط المتحرك، الإصدار 2'], ForecastMethod::named(ForecastMethod::MOVING_AVERAGE, '2'));
        // One kept before methods had numbers is given none.
        self::assertSame(ForecastMethod::label(ForecastMethod::NAIVE), ForecastMethod::named(ForecastMethod::NAIVE, null));
    }

    /** @param  list<int>  $values */
    private static function series(array $values): Series
    {
        $months = [];

        foreach ($values as $at => $value) {
            $months[sprintf('%d-%02d-01', 2024 + intdiv($at, 12), $at % 12 + 1)] = (string) $value;
        }

        return Series::of($months);
    }
}
