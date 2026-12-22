<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Adapters;

/**
 * The driver every compliance source has today: the one that refuses, by name.
 *
 * R24.5's acceptance asks that *"the default driver is the unconfigured/null driver"*, and this is
 * it. It is not a stub waiting to be replaced by the real thing — it is the correct implementation
 * for a source this installation holds no credential for, and it will stay the default for any
 * source nobody has authorised.
 *
 * ## It carries its own sentence rather than a generic one
 *
 * Each source is blocked for a different reason, and the reasons are not interchangeable. An
 * official sanctions list needs a credentialed or paid feed; a commercial register needs a
 * government API and §24 forbids simulating official verification outright; a clearance network
 * would be an external filing, which §35 forbids performing automatically at all. A reader told
 * only "unavailable" cannot tell which of those they could do something about.
 */
final readonly class UnconfiguredSource implements ExternalSource
{
    public function __construct(
        private string $key,
        private string $detail,
        private string $detailAr,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    /** Always false. A configured driver is a different class, bound in place of this one. */
    public function isConfigured(): bool
    {
        return false;
    }

    public function query(array $request): SourceOutcome
    {
        // The request is deliberately not echoed back. It would normally carry the names and
        // identity numbers of the parties being screened, and §32's privacy-by-default rule keeps
        // sensitive evidence values out of ordinary API responses — a refusal is not a reason to
        // make an exception of it.
        unset($request);

        return SourceOutcome::blocked($this->key, $this->detail, $this->detailAr);
    }
}
