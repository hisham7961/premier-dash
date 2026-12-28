<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What a target can be set on, and what it came to: each is a figure of the process as the page of it tells it. */
final class Measures
{
    public const HOURS = 'hours';

    public const IN_TIME = 'in_time';

    public const DONE_AGAIN = 'done_again';

    public const AS_MEANT = 'as_meant';

    public const COST_EACH = 'cost_each';

    public static function of(string $measure, LookedAt $look, DateRange $days): Metric
    {
        if ($look->mined === null) {
            return self::notRead($look);
        }

        return match ($measure) {
            self::HOURS => self::hours($look),
            self::IN_TIME => $look->mined->inTime(),
            self::DONE_AGAIN => $look->mined->doneAgain(),
            self::AS_MEANT => $look->mined->asMeant(),
            self::COST_EACH => Costs::of($look, $days)?->each ?? Metric::unavailable(Unavailable::NO_ACTIVITY),
        };
    }

    public static function notRead(LookedAt $look): Metric
    {
        return $look->state === LookedAt::FAILED
            ? Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The steps of this process could not be read. It is tried again.', 'تعذّرت قراءة خطوات هذه العملية، وستُعاد المحاولة.')
            : Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The steps of this process are being read. That takes a few minutes.', 'تُقرأ خطوات هذه العملية الآن، ويستغرق ذلك بضع دقائق.');
    }

    /** Whether a value is on the right side of a target. Exactly on it is kept. */
    public static function isKept(string $measure, string $value, string $target): bool
    {
        $side = BigDecimal::of($value)->compareTo(BigDecimal::of($target));

        return in_array($measure, [self::IN_TIME, self::AS_MEANT], true) ? $side >= 0 : $side <= 0;
    }

    /** Always hours, also from three days on: a target is set in one unit. */
    private static function hours(LookedAt $look): Metric
    {
        $usual = $look->mined->usual();

        if (! $usual->isAvailable()) {
            return $usual;
        }

        $hours = BigDecimal::of($look->mined->told['time']['median'])->dividedBy(3_600, 1, RoundingMode::HalfUp);

        return $usual->isEstimated() ? Metric::estimated($hours, (string) $usual->basis, ['unit' => 'hours'], $usual->basisAr) : Metric::ok($hours, ['unit' => 'hours']);
    }
}
