<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use Brick\Math\BigDecimal;

/**
 * One number while its words are read: "twenty-five", "five and twenty" as Arabic has it, "a million and a half".
 * A word that cannot belong to it begins the next one.
 *
 * @internal of {@see NumbersInWords}
 */
final class NumberRead
{
    public int $at;

    public int $end;

    public string $kind;

    public bool $isLess;

    /** @var list<array{0: BigDecimal, 1: BigDecimal}> pieces in digits that might be numbers of their own, each with its last place */
    public array $apart = [];

    /** What stands under a scale already, and what waits for one. */
    private BigDecimal $done;

    private BigDecimal $now;

    /** The scale spoken last, or null. */
    private ?BigDecimal $scale = null;

    /** The piece taken last, where a smaller one may still follow it: 5 before twenty, 20 before five, 100 before fifty. */
    private int $last = 0;

    private int $places = 0;

    private bool $isOne;

    /** @param  array<string, mixed>  $piece */
    public function __construct(array $piece)
    {
        [$this->at, $this->end, $this->kind, $this->isLess] = [$piece['at'], $piece['end'], $piece['kind'], $piece['is_less']];
        [$this->done, $this->now] = [BigDecimal::zero(), BigDecimal::zero()];
        $this->isOne = $piece['is'] === 'word' && $piece['value'] === '1';

        if (in_array($piece['is'], ['scale', 'two_of'], true)) {
            $this->scaled(BigDecimal::of($piece['value']), BigDecimal::of($piece['alone']));

            return;
        }

        $this->now = BigDecimal::of($piece['value']);
        $this->places = in_array($piece['is'], ['digits', 'part'], true) ? strlen(explode('.', $piece['value'])[1] ?? '') : 0;
        $this->last = $piece['is'] === 'word' ? (int) $piece['value'] : 0;

        if (($piece['scale'] ?? null) !== null) {
            $this->scaled(BigDecimal::of($piece['scale']), $this->now);
        }
    }

    /**
     * Takes the piece in where it belongs to this number.
     *
     * @param  array<string, mixed>  $piece
     * @param  string  $between  what stands between the two
     */
    public function takes(array $piece, string $between): bool
    {
        if (! $piece['bare'] || $this->kind === NumbersInWords::MULTIPLE) {
            return false;
        }

        $and = ($piece['and'] && $between === '') || (! $piece['and'] && in_array($between, ['و', 'and'], true));
        $close = ! $piece['and'] && in_array($between, ['', '-'], true);

        if (! match ($piece['is']) {
            'digits' => $between === 'و' && $this->digits($piece),
            'part' => ($and || (! $piece['and'] && $between === 'and a')) && $this->part(BigDecimal::of($piece['value'])),
            'multiple' => $close && $piece['value'] === '0',
            'scale', 'two_of' => $this->scale($piece, $and, $close || ($this->kind === NumbersInWords::PART && $between === 'a')),
            default => $this->word((int) $piece['value'], $and, $close, $piece['arabic']),
        }) {
            return false;
        }

        $this->end = $piece['end'];
        $this->isOne = false;

        return true;
    }

    public function value(): BigDecimal
    {
        return $this->done->plus($this->now);
    }

    /** The last place it was written to. */
    public function step(): BigDecimal
    {
        $of = match (true) {
            $this->now->isZero() && $this->scale !== null => $this->scale,
            $this->last === 100 => BigDecimal::of(100),
            default => BigDecimal::one(),
        };

        return $of->withPointMovedLeft($this->places);
    }

    public function isOnlyOne(): bool
    {
        return $this->isOne;
    }

    private function word(int $value, bool $and, bool $close, bool $isArabic): bool
    {
        $isTen = $value >= 20 && $value < 100;
        $fits = match (true) {
            // Under a scale already, and smaller than it: "a thousand and five".
            $this->now->isZero() => $this->scale?->isGreaterThan($value) === true && $value > 0 && ($and || ($close && ! $isArabic)),
            $this->last >= 100 => $value > 0 && $value < 100 && ($and || ($close && ! $isArabic)),
            $this->last >= 20 => ! $isArabic && $close && $value > 0 && $value < 10,
            $this->last >= 1 && $this->last < 10 => $isArabic && (($value === 10 && $close) || ($isTen && $and)),
            default => false,
        };

        if (! $fits) {
            return false;
        }

        // Nothing more can follow a ten with its ones.
        $this->last = $this->now->isZero() || $this->last >= 100 ? $value : 0;
        $this->now = $this->now->plus($value);

        return true;
    }

    /** @param  array<string, mixed>  $piece */
    private function scale(array $piece, bool $and, bool $close): bool
    {
        $scale = BigDecimal::of($piece['value']);

        if ($and || $piece['is'] === 'two_of') {
            // "A million and a thousand", "a thousand and a hundred".
            $isUnder = $and && $this->now->isZero() && $this->scale?->isGreaterThan($scale) === true;
            $isUnder && ($scale->isEqualTo(100) ? $this->hundreds(BigDecimal::one()) : $this->scaled($scale, BigDecimal::of($piece['alone'])));

            return $isUnder;
        }

        if (! $close) {
            return false;
        }

        if ($this->now->isZero()) {
            // "A hundred thousand million".
            if ($this->scale === null) {
                return false;
            }

            [$this->done, $this->scale] = [$this->done->multipliedBy($scale), $this->scale->multipliedBy($scale)];

            return true;
        }

        if ($scale->isEqualTo(100) && $this->kind === NumbersInWords::NUMBER && $this->places === 0 && $this->last > 0) {
            if ($this->last >= 100) {
                return false;
            }

            $this->hundreds($this->now);

            return true;
        }

        $this->kind = NumbersInWords::NUMBER;
        $this->scaled($scale, $this->now);

        return true;
    }

    private function hundreds(BigDecimal $many): void
    {
        [$this->now, $this->last] = [$many->multipliedBy(100), 100];
    }

    private function scaled(BigDecimal $scale, BigDecimal $many): void
    {
        if ($scale->isEqualTo(100) && $this->done->isZero() && $this->now->isZero()) {
            $this->hundreds($many);

            return;
        }

        [$this->done, $this->now, $this->scale, $this->last] = [$this->done->plus($many->multipliedBy($scale)), BigDecimal::zero(), $scale, 0];
    }

    /** "A million and a half" is half of a million more, "two and a half" half of one. */
    private function part(BigDecimal $part): bool
    {
        if ($this->kind !== NumbersInWords::NUMBER || $this->places > 0) {
            return false;
        }

        if ($this->now->isZero()) {
            if ($this->scale === null) {
                return false;
            }

            $this->done = $this->done->plus($this->scale->multipliedBy($part));
        } else {
            $this->now = $this->now->plus($part);
        }

        [$this->places, $this->last] = [strlen(explode('.', (string) $part)[1] ?? ''), 0];

        return true;
    }

    /** @param  array<string, mixed>  $piece "25 thousand and 500", as Arabic writes it */
    private function digits(array $piece): bool
    {
        $value = BigDecimal::of($piece['value']);

        if (! $this->now->isZero() || $this->scale?->isGreaterThan($value) !== true || $piece['scale'] !== null) {
            return false;
        }

        $this->apart = [[$this->value(), $this->step()], [$value, BigDecimal::one()]];
        [$this->now, $this->places] = [$value, strlen(explode('.', $piece['value'])[1] ?? '')];

        return true;
    }
}
