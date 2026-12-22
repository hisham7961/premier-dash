<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\Approval;
use App\Models\LegalGuardrailDecision;

/**
 * What came of one attempt, across everybody it touched.
 */
final readonly class GuardrailOutcome
{
    /**
     * @param  list<LegalGuardrailDecision>  $decisions  the ones worth keeping, firmest first
     * @param  array<int, Approval>  $approvals  by decision id, for what is waiting or was turned down
     */
    public function __construct(
        public string $effect,
        public array $decisions = [],
        public array $approvals = [],
    ) {}

    public static function nothingToSay(): self
    {
        return new self(LegalGuardrailDecision::PROCEEDED);
    }

    /** @param  list<LegalGuardrailDecision>  $decisions */
    public static function of(array $decisions, array $approvals = []): self
    {
        if ($decisions === []) {
            return self::nothingToSay();
        }

        usort($decisions, static fn (LegalGuardrailDecision $a, LegalGuardrailDecision $b): int => (self::firmness($b) <=> self::firmness($a)) ?: ((int) $a->id <=> (int) $b->id));

        return new self((string) $decisions[0]->effect, $decisions, $approvals);
    }

    /** Whether the operation did not take place. */
    public function stopped(): bool
    {
        return in_array($this->effect, LegalGuardrailDecision::STOPPED, true);
    }

    public function warned(): bool
    {
        return $this->effect === LegalGuardrailDecision::WARNED;
    }

    /** The decision the answer is about. */
    public function governing(): ?LegalGuardrailDecision
    {
        return $this->decisions[0] ?? null;
    }

    public function approval(): ?Approval
    {
        $governing = $this->governing();

        return $governing === null ? null : ($this->approvals[(int) $governing->id] ?? null);
    }

    private static function firmness(LegalGuardrailDecision $decision): int
    {
        return (int) array_search($decision->effect, LegalGuardrailDecision::EFFECTS, true);
    }
}
