<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Models\ResearchObservation;
use App\Models\ResearchPageVersion;

/** The facts that stood on a version of a page, as they were read then. Nothing is read anew or fetched. */
final class Observations
{
    /** @return list<Observation> in the order of the page; facts of one `item` are about the same thing */
    public function of(ResearchPageVersion $version): array
    {
        return array_values($version->observations()->orderBy('item')->orderBy('id')->get()->map(self::one(...))->all());
    }

    public static function one(ResearchObservation $row): Observation
    {
        return new Observation(
            $row->item, $row->about, $row->named, $row->attribute, $row->said, $row->method, $row->nature,
            $row->number === null ? null : self::short((string) $row->number),
            $row->currency, $row->unit, $row->place, $row->language,
            $row->starts_on?->toDateString(), $row->ends_on?->toDateString(), $row->published_on?->toDateString(),
            $row->excerpt, (array) $row->doubts, $row->id, $row->observed_at,
        );
    }

    /** 12.500000 is kept and 12.5 is meant. */
    private static function short(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
