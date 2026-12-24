<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Books;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;

/** One line of an answer of the books: what it is about, its figures, and what it takes to read them. */
final readonly class Found
{
    /**
     * @param  array<string, Metric>  $metrics
     * @param  list<string>  $needs
     * @param  string|null  $share  of the whole of these books, in percent
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $metrics,
        public int $companyId,
        private string $metric,
        private string $by,
        public array $needs,
        private DateRange $days,
        public ?string $share,
    ) {}

    /** @param  array<string, string|int|array{en: string, ar: string}|Said>  $with */
    public function evidence(string $said, array $with, ?string $place = null): EvidenceDraft
    {
        $metric = $this->metrics[$this->metric];

        return new EvidenceDraft(
            kind: EvidenceKind::INTERNAL_FIGURE,
            source: [
                'metric' => $this->metric, 'figure' => $metric->toKept(), 'company_ids' => [$this->companyId], 'engine' => Figure::engine(),
                'by' => ['dimension' => $this->by, 'key' => $this->key],
            ],
            standing: $metric->isEstimated() ? Standing::ESTIMATED : Standing::VERIFIED_INTERNAL,
            said: Said::of($said, $with),
            value: $metric->decimal(),
            unit: $metric->money() === null ? null : 'money',
            currency: $metric->money()?->currency,
            place: $place,
            happenedFrom: $this->days->startDate(),
            happenedTo: $this->days->endDate(),
            needs: $this->needs,
        );
    }
}
