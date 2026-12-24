<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Models\ResearchObservation;
use App\Models\ResearchPageVersion;
use App\Models\ResearchTranslation;

/** The facts that stood on a version of a page, as they were read then. Nothing is read anew or fetched. */
final class KeptObservations implements Observations
{
    /** In the order of the page. */
    public function of(ResearchPageVersion $version): array
    {
        return array_values(ResearchObservation::query()->where('research_page_version_id', $version->getKey())
            ->with('translations')->orderBy('item')->orderBy('id')->get()->map(self::one(...))->all());
    }

    public static function one(ResearchObservation $row): Observation
    {
        return new Observation(
            $row->id, $row->research_page_version_id, $row->attribute, (string) $row->named,
            $row->number === null ? $row->said : self::short((string) $row->number),
            $row->unit, $row->currency, $row->place, (string) $row->excerpt, $row->method,
            $row->happened_on?->toDateString(), $row->published_on?->toDateString(), $row->observed_at->toDateString(),
            $row->about, $row->item, $row->nature, $row->language, $row->valid_until?->toDateString(), $row->said, (array) $row->doubts,
            array_values($row->translations->map(static fn (ResearchTranslation $one): array => ['language' => $one->language, 'words' => $one->words, 'by' => $one->made_by, 'on' => $one->made_at->toDateString()])->all()),
        );
    }

    /** 12.500000 is kept and 12.5 is meant. */
    private static function short(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
