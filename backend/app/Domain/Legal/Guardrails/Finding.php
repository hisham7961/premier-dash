<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * One record from the registers, as far as a guardrail needs to know it.
 *
 * It says which record, of what kind and how severe, and never what the record says: the title of a
 * risk can be the most sensitive sentence in the building, and a trace is read by people who may not
 * read the register.
 */
final readonly class Finding
{
    public const RISK = 'risk';

    public const OBLIGATION = 'obligation';

    /** @var list<string> */
    public const SOURCES = [self::RISK, self::OBLIGATION];

    /**
     * @param  list<int>  $jurisdictionLineage  nearest first
     * @param  list<string>  $activityCodes
     * @param  list<string>  $missing  what was not on record, by the name of the input or the gap
     */
    public function __construct(
        public string $kind,
        public string $source,
        public int $id,
        public string $violationType,
        public ?string $severity,
        public ?int $jurisdictionId = null,
        public array $jurisdictionLineage = [],
        public ?int $ruleVersionId = null,
        public ?string $ruleVersionLabel = null,
        public array $activityCodes = [],
        public array $missing = [],
        public ?string $since = null,
    ) {}

    public function becoming(string $kind, array $missing = []): self
    {
        return new self(
            $kind, $this->source, $this->id, $this->violationType, $this->severity,
            $this->jurisdictionId, $this->jurisdictionLineage, $this->ruleVersionId, $this->ruleVersionLabel,
            $this->activityCodes, $missing === [] ? $this->missing : array_values($missing), $this->since,
        );
    }

    /** @return array<string, mixed> */
    public function toTrace(): array
    {
        return [
            'kind' => $this->kind,
            'source' => $this->source,
            'id' => $this->id,
            'violation_type' => $this->violationType,
            'severity' => $this->severity,
            'jurisdiction_id' => $this->jurisdictionId,
            'legal_rule_version_id' => $this->ruleVersionId,
            'rule_version_label' => $this->ruleVersionLabel,
            'activity_codes' => $this->activityCodes,
            'missing' => $this->missing,
            'since' => $this->since,
        ];
    }

    /**
     * What makes this the same finding it was yesterday.
     *
     * A release is given against this. A severity somebody raises, or a second finding, changes it,
     * and then the release no longer speaks to what is on record.
     *
     * @return array<string, mixed>
     */
    public function identity(): array
    {
        return [
            'kind' => $this->kind,
            'source' => $this->source,
            'id' => $this->id,
            'severity' => $this->severity,
            'legal_rule_version_id' => $this->ruleVersionId,
        ];
    }
}
