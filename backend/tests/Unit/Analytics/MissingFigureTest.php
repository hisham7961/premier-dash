<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Simulation\ScenarioRecord;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a missing figure says for itself.
 */
final class MissingFigureTest extends TestCase
{
    #[Test]
    public function a_reason_said_in_full_is_the_only_thing_said(): void
    {
        $figure = Metric::missing(
            Unavailable::DATA_NOT_AVAILABLE,
            'The goods have no tariff classification, so no duty rate can be read for them.',
            'ليس للبضاعة تصنيف جمركي، فلا يمكن قراءة نسبة رسم لها.',
            ['place' => 7],
        );

        $said = $figure->jsonSerialize();

        self::assertSame('unavailable', $said['state']);
        self::assertNull($said['value']);
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $said['reason'], 'the code still travels');
        self::assertSame('The goods have no tariff classification, so no duty rate can be read for them.', $said['detail']);
        self::assertSame('ليس للبضاعة تصنيف جمركي، فلا يمكن قراءة نسبة رسم لها.', $said['detail_ar']);

        // More meta, or a stay in a stored run, changes none of it.
        self::assertSame($said['detail'], $figure->withMeta(['also' => 1])->jsonSerialize()['detail']);
        self::assertSame($said, ScenarioRecord::toMetric(ScenarioRecord::fromMetric($figure))->jsonSerialize());
    }

    #[Test]
    public function any_other_detail_still_follows_the_reasons_own_sentence(): void
    {
        $said = Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, 'KWD to AED on 2026-01-01.')->jsonSerialize();

        self::assertStringStartsWith('No exchange rate is recorded', $said['detail']);
        self::assertStringEndsWith('KWD to AED on 2026-01-01.', $said['detail']);
    }
}
