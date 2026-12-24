<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Evidence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A piece of evidence before it is kept. Three days stand apart: when it happened, when somebody
 * published it, and when it was seen.
 */
final readonly class EvidenceDraft
{
    /**
     * @param  string  $kind  one of {@see EvidenceKind::ALL}
     * @param  array<string, mixed>  $source  what {@see EvidenceKind::NAMES} asks for the kind, and whatever else is known
     * @param  string  $standing  one of {@see Standing::ALL}
     * @param  Said|null  $said  what it says, where the center words it. What a person or a page wrote stands in `source.text`
     * @param  string|null  $value  a decimal, never a float
     * @param  string|null  $unit  `money`, `percent`, `count`, `kg` and so on
     * @param  string|null  $place  a country by its two letters
     * @param  string|null  $happenedFrom  a day, and so are the three below
     * @param  list<Said>  $limitations
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  int|null  $supersedes  the piece of evidence it corrects
     */
    public function __construct(
        public string $kind,
        public array $source,
        public string $standing,
        public ?Said $said = null,
        public ?string $value = null,
        public ?string $unit = null,
        public ?string $currency = null,
        public ?string $place = null,
        public ?string $happenedFrom = null,
        public ?string $happenedTo = null,
        public ?string $publishedOn = null,
        public ?string $freshUntil = null,
        public ?\DateTimeInterface $observedAt = null,
        public ?Confidence $confidence = null,
        public array $limitations = [],
        public array $needs = [],
        public ?int $supersedes = null,
    ) {
        Standing::known($standing);
        $names = EvidenceKind::NAMES[$kind] ?? throw new InvalidArgumentException("'{$kind}' is no kind of evidence.");
        $unsaid = array_diff($names, array_keys($source));

        if ($unsaid !== []) {
            throw new InvalidArgumentException("Evidence of the kind '{$kind}' does not say: ".implode(', ', $unsaid));
        }
    }

    /**
     * A figure of the company as evidence, with what its reader has to hold and what makes it less than sure.
     * One that is not there is evidence as well: that nobody knows it.
     *
     * @param  string|null  $freshUntil  the day it should be read again, where somebody knows one
     */
    public static function ofFigure(Figure $figure, ?Said $said = null, ?string $freshUntil = null): self
    {
        $metric = $figure->metric;
        $known = [$metric, ...array_column($figure->parts, 'metric')];
        $explained = $metric->explained();

        return new self(
            kind: EvidenceKind::INTERNAL_FIGURE,
            source: [
                'metric' => $figure->id, 'figure' => $metric->toKept(), 'company_ids' => $figure->companyIds, 'engine' => Figure::engine(),
                'parts' => array_map(static fn (array $one): array => [...$one, 'metric' => $one['metric']->toKept()], $figure->parts),
            ],
            standing: match (true) {
                array_filter($known, static fn (Metric $one): bool => $one->isAvailable()) === [] => Standing::UNKNOWN,
                array_filter($known, static fn (Metric $one): bool => $one->isEstimated() || $one->isRange()) !== [] => Standing::ESTIMATED,
                default => Standing::VERIFIED_INTERNAL,
            },
            said: $said,
            value: $metric->decimal(),
            unit: match (true) {
                $metric->money() !== null => ValueType::MONEY,
                MetricRegistry::has($figure->id) => MetricRegistry::get($figure->id)->valueType,
                default => null,
            },
            currency: $metric->money()?->currency,
            happenedFrom: $figure->days->startDate(),
            happenedTo: $figure->days->endDate(),
            freshUntil: $freshUntil,
            limitations: $explained['en'] === null ? [] : [Said::of('strategy_core.figures.as_told', ['text' => ['en' => $explained['en'], 'ar' => (string) $explained['ar']]])],
            needs: $figure->needs,
        );
    }

    /**
     * What stood on a public page, as evidence of one company. The page and its observation are shared rows and
     * learn nothing of it; what is needed to read it later is taken along, because pages are let go of one day.
     *
     * @param  string|null  $freshUntil  the day it should be looked at again
     * @param  list<Said>  $limitations
     */
    public static function ofObservation(Observation $seen, ?Said $said = null, ?string $freshUntil = null, array $limitations = [], ?Confidence $confidence = null): self
    {
        return new self(
            kind: EvidenceKind::PUBLIC_OBSERVATION,
            source: [
                'observation_id' => $seen->id, 'version_id' => $seen->versionId, 'what' => $seen->kind, 'about' => $seen->about,
                'text' => $seen->excerpt, 'read_as' => $seen->value, 'method' => $seen->method,
            ],
            standing: Standing::OBSERVED_PUBLIC,
            said: $said,
            value: $seen->value !== null && preg_match('/^-?\d+(\.\d+)?$/', $seen->value) === 1 ? $seen->value : null,
            unit: $seen->unit,
            currency: $seen->currency,
            place: $seen->place,
            happenedFrom: $seen->happenedOn,
            publishedOn: $seen->publishedOn,
            freshUntil: $freshUntil,
            observedAt: CarbonImmutable::parse($seen->observedOn),
            confidence: $confidence,
            limitations: $limitations,
        );
    }

    /** The same evidence, however often it is found, whenever it is seen again. */
    public function digest(): string
    {
        $what = get_object_vars($this);
        unset($what['observedAt'], $what['freshUntil'], $what['confidence']);
        $what['said'] = $this->said?->toKept();
        $what['limitations'] = Said::allToKept($this->limitations);

        return hash('sha256', json_encode(self::inOrder($what), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::inOrder(...), $value);
    }
}
