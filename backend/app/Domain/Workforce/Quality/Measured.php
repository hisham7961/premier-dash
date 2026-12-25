<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/**
 * One measure over some days, with the counts it rests on. A share is there only where enough was counted; under the
 * least there are the counts and nothing that looks like a verdict.
 */
final readonly class Measured
{
    /** Every result was held to an engine, a record or the word of a person. */
    public const VERIFIED = 'verified';

    /** Some of them were looked at. */
    public const SAMPLED = 'sampled';

    /** It rests on what the employee says of itself. Nothing here is counted like that. */
    public const SELF = 'self';

    /** There is something to judge, and nobody judged it yet. */
    public const PENDING = 'pending';

    public const UNAVAILABLE = 'unavailable';

    /** @param  array<string, int|string|null>  $extra */
    public function __construct(
        public string $key,
        public string $state,
        public ?int $numerator,
        public ?int $denominator,
        public int $sample,
        public int $ofAll,
        public int $leastSample,
        public ?string $why = null,
        public ?string $target = null,
        public array $extra = [],
    ) {}

    /** In percent with one place, or null where too little was counted. */
    public function share(): ?string
    {
        return $this->denominator === null || $this->denominator === 0 || $this->sample < $this->leastSample ? null : self::percent((int) $this->numerator, $this->denominator);
    }

    public static function percent(int $numerator, int $denominator): string
    {
        // Half up, in whole numbers.
        return bcdiv((string) (intdiv($numerator * 2000 + $denominator, 2 * $denominator)), '10', 1);
    }

    /** Whether it is where its version wants it, by a target of the form `95`. Null where one of the two is not known. */
    public function reaches(): ?bool
    {
        $share = $this->share();

        return $share === null || preg_match('/^(\d{1,3}(?:\.\d+)?) ?%?$/D', trim((string) $this->target), $of) !== 1 ? null
            : (MeasureCatalogue::ALL[$this->key] ? bccomp($share, $of[1], 1) >= 0 : bccomp($share, $of[1], 1) <= 0);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'state' => $this->state, 'why' => $this->why ?? ($this->share() === null && $this->denominator !== null ? 'too_few_to_say' : null), 'share' => $this->share(), 'numerator' => $this->numerator, 'denominator' => $this->denominator,
            'sample' => $this->sample, 'of_all' => $this->ofAll, 'least_sample' => $this->leastSample, 'more_is_better' => MeasureCatalogue::ALL[$this->key], 'target' => $this->target, 'reaches' => $this->reaches(), 'extra' => $this->extra,
        ];
    }
}
