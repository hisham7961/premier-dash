<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * Which policy governs one attempt, what it asks for, and why it and not another.
 *
 * Immutable, and built fresh for every attempt. It is never cached between requests: a policy
 * switched off has to stop speaking on the very next call.
 */
final readonly class EffectiveMode
{
    public const NO_POLICY = 'no_policy_covers_this';

    public const ONLY_POLICY = 'the_only_policy_that_covers_this';

    public const CLOSEST = 'the_closest_of_several';

    /** The situation decided, and not which policy was closest. */
    public const DECLARED = 'what_the_policy_says_it_does_then';

    /** @var list<string> */
    public const REASONS = [self::NO_POLICY, self::ONLY_POLICY, self::CLOSEST, self::DECLARED];

    /**
     * @param  array<string, array{state: string, wanted: mixed, had: mixed}>  $dimensions
     * @param  list<array{policy_id: int, version_number: int, title: string, title_ar: string, scope_kind: string, posture: string, firmer: bool, because: string}>  $overruled
     */
    public function __construct(
        public string $mode,
        public string $posture,
        public ?LivePolicy $policy,
        public string $because,
        public array $dimensions = [],
        public array $overruled = [],
    ) {}

    /** Nobody wrote a policy about this, so the platform advises and stops nothing. */
    public static function unwritten(): self
    {
        return new self(
            GuardrailMode::ADVISORY,
            GuardrailMode::DEFAULT_POSTURE,
            null,
            self::NO_POLICY,
        );
    }

    public function isEnforcement(): bool
    {
        return $this->mode === GuardrailMode::ENFORCEMENT;
    }

    /** Whether a firmer policy exists that this one, being closer, speaks before. */
    public function softensAFirmerPolicy(): bool
    {
        foreach ($this->overruled as $row) {
            if ($row['firmer']) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'posture' => $this->posture,
            'policy' => $this->policy?->toTrace(),
            'because' => $this->because,
            'dimensions' => $this->dimensions,
            'overruled' => $this->overruled,
            'softens_a_firmer_policy' => $this->softensAFirmerPolicy(),
        ];
    }
}
