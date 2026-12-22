<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use Carbon\CarbonImmutable;

/**
 * The registers read once per legal person and moment, for as long as one answer is being built.
 *
 * Asking six questions about one entity should not read its registers six times. It is made for one
 * request and thrown away with it: the gate never uses it, because a record that changed a minute
 * ago has to count.
 */
final class FindingsOnce implements ReadsFindings
{
    /** @var array<string, EntityStanding> */
    private array $read = [];

    public function __construct(private readonly ReadsFindings $registers) {}

    public function about(int $legalEntityId, CarbonImmutable $asOf): EntityStanding
    {
        return $this->read[$legalEntityId.'@'.$asOf->getTimestamp()] ??= $this->registers->about($legalEntityId, $asOf);
    }
}
