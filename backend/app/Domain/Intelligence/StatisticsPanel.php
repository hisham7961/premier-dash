<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\DateRange;
use JsonSerializable;

/**
 * One card in the Statistics Centre.
 *
 * A panel is a question, declared: which figures, how they are cut, at what grain, how they
 * are ranked and how they are drawn. It holds no SQL and no results. `definition()` turns it
 * into the same structured configuration a reader's own saved analysis uses, which is how a
 * panel can be opened in the Data Explorer and taken further without changing engine.
 *
 * `grain: 'auto'` means the engine picks the bucket size from the period — hourly for a day,
 * daily for a month, monthly for a year — rather than a fixed choice that is wrong at one end.
 */
final class StatisticsPanel implements JsonSerializable
{
    public function __construct(
        public readonly string $id,
        public readonly string $section,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $description,
        public readonly string $descriptionAr,
        /** @var list<string> */
        public readonly array $metrics,
        /** @var list<string> */
        public readonly array $dimensions = [],
        public readonly ?string $grain = null,
        public readonly string $visualisation = 'table',
        public readonly ?string $sort = null,
        public readonly int $limit = 50,
    ) {}

    /** Whether the bucket size should follow the period rather than be fixed. */
    public function autoGrain(): bool
    {
        return $this->grain === 'auto';
    }

    /**
     * The panel as a question, ready for the engine or for the Data Explorer.
     *
     * The period comes from the reader's own filter, which is also what decides the bucket
     * size when the panel asked for an automatic one.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function definition(DateRange $range, string $tax = TaxPresentation::EXCLUDING): AnalysisDefinition
    {
        return AnalysisDefinition::fromArray([
            'metrics' => $this->metrics,
            'dimensions' => $this->dimensions,
            'grain' => $this->autoGrain() ? Grain::suggest($range) : $this->grain,
            'tax' => $tax,
            'sort' => $this->sort ?? ($this->dimensions === [] ? null : $this->metrics[0]),
            'direction' => 'desc',
            'limit' => $this->limit,
            'range' => $range->preset,
            'start' => $range->start->toDateString(),
            'end' => $range->end->toDateString(),
            'visualisation' => $this->visualisation,
        ]);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'section' => $this->section,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'description' => $this->description,
            'description_ar' => $this->descriptionAr,
            'metrics' => $this->metrics,
            'dimensions' => $this->dimensions,
            'grain' => $this->grain,
            'auto_grain' => $this->autoGrain(),
            'visualisation' => $this->visualisation,
            'sort' => $this->sort,
            'limit' => $this->limit,
        ];
    }
}
