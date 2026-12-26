<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Written;

/**
 * Hears every day and every amount of a table while it is looked through, and says whether the way they are read is the
 * only one they can be read in. The first lines settle what is proposed; what a later line shows is still heard.
 */
final class Heard
{
    /** Cells that say the same are heard once, as far as these are remembered. */
    private const REMEMBERED = 20_000;

    private readonly WaysOf $days;

    private readonly WaysOf $amounts;

    /** @var array<string, true> */
    private array $met = [];

    /**
     * @param  list<string>  $ofDays  the columns days are read from
     * @param  list<string>  $ofAmounts
     */
    public function __construct(private readonly array $ofDays, private readonly array $ofAmounts)
    {
        [$this->days, $this->amounts] = [WrittenDays::ways(), Amounts::ways()];
    }

    /** @param  array<string, string>  $cells */
    public function hear(array $cells): void
    {
        foreach ([[$this->ofDays, $this->days, 'd'], [$this->ofAmounts, $this->amounts, 'a']] as [$columns, $ways, $mark]) {
            foreach ($columns as $column) {
                $said = $cells[$column] ?? '';

                if ($said !== '' && ! isset($this->met[$mark.$said])) {
                    $ways->hear($said);
                    count($this->met) < self::REMEMBERED && $this->met[$mark.$said] = true;
                }
            }
        }
    }

    /** @return array{state: string, example: ?string, is_odd: bool} */
    public function days(?string $way): array
    {
        return $this->days->against($way);
    }

    /** @return array{state: string, example: ?string, is_odd: bool} */
    public function amounts(?string $way): array
    {
        return $this->amounts->against($way);
    }
}
