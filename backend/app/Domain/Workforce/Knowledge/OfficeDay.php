<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;

/** Which day it is in an office: on the clock of its company, and in a group on the one that is furthest on. */
final readonly class OfficeDay
{
    public function __construct(private EntityClock $clock, private LegalEntityContext $entities) {}

    public function of(WorkforceOffice $office): string
    {
        return ReadOnce::of('latest day of the office '.$office->id, fn (): string => max(array_map(
            fn (int $id): string => $this->entities->runOnly($id, fn (): string => $this->clock->today(LegalEntity::query()->findOrFail($id))->toDateString()), $office->companyIds(),
        )));
    }
}
