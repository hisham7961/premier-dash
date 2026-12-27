<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\WhatIf\Models\ModelLever;
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Money\CurrencyPrecision;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/** What the facts tell of one lever today: the value, of which days, how sure, or why there is none. */
final readonly class Present implements JsonSerializable
{
    public const string READ = 'read';

    public const string ESTIMATED = 'estimated';

    public const string NOT_KNOWN = 'not_known';

    /** The facts may tell it; this reader may not see it. */
    public const string WITHHELD = 'withheld';

    /**
     * @param  ?array{en: string, ar: string}  $why  how it was estimated, or why it is not known
     * @param  list<string>  $needs  the rights it rests on
     */
    private function __construct(public ?string $value, public string $state, public ?string $from = null, public ?string $to = null, public ?array $why = null, public array $needs = []) {}

    public static function of(Metric $figure, string $unit, ?DateRange $days = null, string ...$needs): self
    {
        [$from, $to] = [$days?->startDate(), $days?->endDate()];
        $value = match (true) {
            ! $figure->isAvailable() => null,
            $figure->isRange() => (string) BigDecimal::of((string) $figure->lowDecimal())->plus((string) $figure->highDecimal())->dividedBy(2, 6, RoundingMode::HalfUp),
            default => $figure->decimal(),
        };
        $said = $value === null ? $figure->explained() : ['en' => $figure->basisIn('en'), 'ar' => $figure->basisIn('ar')];
        $why = $said['en'] !== null && $said['ar'] !== null ? ['en' => (string) $said['en'], 'ar' => (string) $said['ar']] : null;

        if ($value === null) {
            return $figure->reason === Unavailable::NOT_PERMITTED ? new self(null, self::WITHHELD, needs: $needs) : new self(null, self::NOT_KNOWN, $from, $to, $why, $needs);
        }

        // As a page tells it, and one place more for numbers that are held against days.
        $places = match ($unit) {
            Unit::MONEY => CurrencyPrecision::for((string) ($figure->money()?->currency ?? '')), Unit::NUMBER => 2, default => Unit::places($unit, 2),
        };
        $its = Number::of($value);

        return new self(ModelLever::plain(Number::of((string) $its->told($its->isBelow(1) && $its->isAbove(-1) ? 6 : $places))), $figure->isEstimated() || $figure->isRange() ? self::ESTIMATED : self::READ, $from, $to, $figure->isEstimated() || $figure->isRange() ? $why : null, $needs);
    }

    /** @param  array{en: string, ar: string}  $why */
    public static function unknown(array $why): self
    {
        return new self(null, self::NOT_KNOWN, why: $why);
    }

    /** One the reader may not see, because they lack one of these rights. */
    public static function withheld(string ...$needs): self
    {
        return new self(null, self::WITHHELD, needs: $needs);
    }

    /** What another scenario came to, or an engine told in a plain number. @param  array{en: string, ar: string}|null  $why */
    public static function told(?string $value, ?array $why = null, ?DateRange $days = null, string ...$needs): self
    {
        return $value === null ? new self(null, self::NOT_KNOWN, why: $why, needs: $needs) : new self(ModelLever::plain(Number::of($value)), $why === null ? self::READ : self::ESTIMATED, $days?->startDate(), $days?->endDate(), $why, $needs);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['value' => $this->value, 'state' => $this->state, 'from' => $this->from, 'to' => $this->to, 'why' => $this->why];
    }

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        return [...$this->jsonSerialize(), 'needs' => $this->needs];
    }
}
