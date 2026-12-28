<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Blocks;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Throwable;

/** An answer as one text and back. Only the classes an answer is made of come back; anything else is no answer. */
final class AsKept
{
    /** Everything an answer can be made of. */
    public const MADE_OF = [
        Answer::class, Covered::class, Said::class, Metric::class, Money::class, BigDecimal::class, CarbonImmutable::class, DateTimeZone::class,
        Blocks\Bars::class, Blocks\Beside::class, Blocks\Cohorts::class, Blocks\Column::class, Blocks\Course::class, Blocks\Figures::class, Blocks\Found::class, Blocks\Funnel::class,
        Blocks\Leads::class, Blocks\Paths::class, Blocks\Points::class, Blocks\Sentences::class, Blocks\Shares::class, Blocks\Steps::class, Blocks\Table::class, Blocks\Tile::class,
        Blocks\Timeline::class, Blocks\Trust::class,
    ];

    public static function write(Answer $answer): string
    {
        return serialize($answer);
    }

    /** Null where it was kept by another edition of the platform, so that it is worked out again. */
    public static function read(string $kept): ?Answer
    {
        try {
            $answer = unserialize($kept, ['allowed_classes' => self::MADE_OF]);
        } catch (Throwable) {
            return null;
        }

        return $answer instanceof Answer ? $answer : null;
    }
}
