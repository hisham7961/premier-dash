<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * The answer: what was projected, by what, how wrong that was on history, and what it is not.
 *
 * Carries its own unavailable state rather than throwing, for the same reason a metric does:
 * *"insufficient-data states"* are a requirement, and a forecast that cannot be made has to
 * say what it would need rather than vanish or answer zero.
 */
final class Projection implements JsonSerializable
{
    /**
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points
     * @param  list<array{method: string, accuracy: Accuracy}>  $considered
     */
    private function __construct(
        public readonly bool $available,
        public readonly ?string $method,
        public readonly array $points,
        public readonly Accuracy $accuracy,
        public readonly ?int $season,
        public readonly array $considered = [],
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
        public readonly ?int $needs = null,
        public readonly ?int $has = null,
        public readonly bool $intervalShown = true,
    ) {}

    /**
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points
     * @param  list<array{method: string, accuracy: Accuracy}>  $considered
     */
    public static function made(
        string $method,
        array $points,
        Accuracy $accuracy,
        ?int $season,
        array $considered,
        bool $intervalShown,
    ): self {
        return new self(true, $method, $points, $accuracy, $season, $considered, intervalShown: $intervalShown);
    }

    public static function insufficient(string $reason, string $reasonAr, ?int $needs = null, ?int $has = null): self
    {
        return new self(false, null, [], Accuracy::none(), null, reason: $reason, reasonAr: $reasonAr, needs: $needs, has: $has);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        if (! $this->available) {
            return [
                'available' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
                'observations_needed' => $this->needs,
                'observations_available' => $this->has,
            ];
        }

        $label = ForecastMethod::label((string) $this->method);
        $methodology = ForecastMethod::methodology((string) $this->method, $this->season);

        return [
            'available' => true,
            'method' => $this->method,
            'method_label' => $label['en'],
            'method_label_ar' => $label['ar'],
            'methodology' => $methodology['en'],
            'methodology_ar' => $methodology['ar'],
            'season' => $this->season,
            'accuracy' => $this->accuracy,
            // Said in both languages on every projection, because the brief's prohibition —
            // *"Do not present forecasts as guaranteed future outcomes"* — is not met by a
            // dashed line and a lighter colour.
            'caveat' => 'A projection extends the shape of measured history. It knows nothing of promotions, holidays, price changes, a lost customer or a won tender, and it is not a commitment.',
            'caveat_ar' => 'الإسقاط يمدّ شكل التاريخ المقاس. لا يعرف شيئاً عن العروض أو الأعياد أو تغيّر الأسعار أو فقدان عميل أو ترسية مناقصة، وليس التزاماً.',
            'interval_shown' => $this->intervalShown,
            'interval_basis' => $this->intervalShown
                ? 'Roughly 95% of backtested buckets fell inside a band this wide, widening with distance. It is the spread of past errors, not a probability about the future.'
                : null,
            'interval_basis_ar' => $this->intervalShown
                ? 'نحو ٩٥٪ من الفترات المختبَرة تاريخياً وقعت داخل نطاق بهذا الاتساع، ويتسع كلما بعُدت الفترة. وهو تشتّت الأخطاء السابقة لا احتمال عن المستقبل.'
                : null,
            'points' => array_map(static fn (array $point): array => [
                'bucket' => $point['bucket'],
                'value' => $point['value']->__toString(),
                'lower' => $point['lower']?->__toString(),
                'upper' => $point['upper']?->__toString(),
            ], $this->points),
            'considered' => array_map(static fn (array $entry): array => [
                'method' => $entry['method'],
                'label' => ForecastMethod::label($entry['method'])['en'],
                'label_ar' => ForecastMethod::label($entry['method'])['ar'],
                'accuracy' => $entry['accuracy'],
            ], $this->considered),
        ];
    }
}
