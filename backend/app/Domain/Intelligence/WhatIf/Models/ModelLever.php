<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/** What can be moved in a model: its unit, how far it goes, and how it differs between the three cases where nobody says otherwise. */
final readonly class ModelLever
{
    /**
     * @param  string  $unit  one of `Unit`
     * @param  int  $sways  1 where the hopeful case has more of it, -1 where it has less, 0 where somebody decides it and all three have the same
     * @param  string  $spread  how much the careful and the hopeful case differ from the middle one, out of a hundred of it, or in points for a change
     * @param  bool  $isNeeded  without it the result is not known; else what lies on it alone is left out
     * @param  ?string  $usual  what holds where nobody says anything
     */
    public function __construct(
        public string $key, public string $unit, public string $least, public string $most,
        public int $sways = 0, public string $spread = '10', public bool $isNeeded = true, public ?string $usual = null,
    ) {}

    /** Its value in one of the outer cases, never outside its bounds. */
    public function swayed(string $value, bool $isHopeful): string
    {
        $by = $this->sways * ($isHopeful ? 1 : -1);
        $its = Number::of($value);
        $moved = $this->unit === Unit::CHANGE ? $its->plus(Number::of($this->spread)->times($by)) : $its->times(Number::of($this->spread)->part()->times($by)->plus(1));

        return self::plain($moved->atLeast($this->least)->atMost($this->most));
    }

    /** With six decimals, and what is less than a hundredth with six digits that say something: a rate of a weak currency is one. */
    public static function plain(Number $number): string
    {
        $places = 6;

        while ($places < 18 && $number->isBelow('0.01') && $number->isAbove(0) && $number->times('1'.str_repeat('0', $places - 5))->isBelow(1)) {
            $places++;
        }

        $told = (string) $number->told($places);

        return str_contains($told, '.') ? rtrim(rtrim($told, '0'), '.') : $told;
    }
}
