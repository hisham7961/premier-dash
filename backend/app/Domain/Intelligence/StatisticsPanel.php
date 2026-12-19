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
     * Whether this panel's figures can be set beside another period at all.
     *
     * A panel built on a snapshot source — stock as the last synchronisation left it — cannot.
     * `FactSource::query()` applies no date filter to one, so a comparison would read the same
     * rows twice and report today's balance as last year's, unmoved. `ComparisonEngine` refuses
     * exactly that, and a control the owner can only ever be refused is not a control. The test
     * is made here from the same `FactSource::isSnapshot` the engine refuses on, so the card and
     * the engine cannot drift into disagreeing about which panels can be compared.
     */
    public function comparable(): bool
    {
        foreach ($this->metrics as $metricId) {
            if (! MetricRegistry::has($metricId)) {
                continue;
            }

            $definition = MetricRegistry::get($metricId);

            foreach ([$metricId, ...$definition->componentIds()] as $id) {
                if (MetricRegistry::has($id) && FactSource::isSnapshot(MetricRegistry::get($id)->source)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Why not, in the owner's own words, so the card can say it where the control would have been.
     *
     * The same sentence the engine refuses with, in both languages: a reader who is simply shown
     * no comparison button learns nothing, and silence about a missing figure is the habit this
     * product is built against.
     *
     * @return array{en: string, ar: string}|null
     */
    public function comparisonNote(): ?array
    {
        if ($this->comparable()) {
            return null;
        }

        return [
            'en' => 'Stock is as it stands now, not a flow. These figures cannot be set beside another '
                .'period, because nothing here records what the balance was on a past date.',
            'ar' => 'المخزون رصيد كما هو الآن، لا تدفّق خلال فترة. لا يمكن وضع هذه الأرقام بجوار فترة '
                .'أخرى، لأن لا شيء هنا يسجّل ما كان عليه الرصيد في تاريخ سابق.',
        ];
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
            'comparable' => $this->comparable(),
            'comparison_note' => $this->comparisonNote()['en'] ?? null,
            'comparison_note_ar' => $this->comparisonNote()['ar'] ?? null,
            'visualisation' => $this->visualisation,
            'sort' => $this->sort,
            'limit' => $this->limit,
        ];
    }
}
