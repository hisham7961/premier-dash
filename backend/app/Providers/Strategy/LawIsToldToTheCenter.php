<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Models\LegalEntity;
use App\Models\LegalSourceChange;
use Carbon\CarbonImmutable;

/**
 * Hands a change in a text of the law to the center of each company it concerns.
 *
 * With it goes how the source stands, so that what was only observed is taken for nothing more than that.
 */
final readonly class LawIsToldToTheCenter implements TellsOfTheLaw
{
    public function __construct(private Changes $changes, private LegalEntityContext $entities) {}

    public function reads(LegalSourceChange $change, array $companies): void
    {
        $about = ['source_standing' => (string) $change->source?->review_state, 'jurisdiction_id' => $change->source?->jurisdiction_id];

        foreach ($companies as $id) {
            $company = $this->entities->runOnly((int) $id, static fn (): ?LegalEntity => LegalEntity::query()->find($id));

            if ($company !== null) {
                $this->changes->tell($company, new Change(Change::LAW, CarbonImmutable::parse($change->detected_at), 'source_change', (int) $change->id, $about));
            }
        }
    }
}
