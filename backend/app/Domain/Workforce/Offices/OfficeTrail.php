<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\AuditLogger;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * What somebody did in an office, on the one trail of the platform. One entry for each company, so that each finds
 * it under its own name; that of a group names all of them and is read by whoever holds them all. What a person
 * typed is not repeated in it.
 */
final readonly class OfficeTrail
{
    public function __construct(private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $changes  codes, numbers and days */
    public function write(string $action, WorkforceOffice $office, Model $about, ?User $by, array $changes = []): void
    {
        $companies = $office->companyIds();

        foreach ($companies as $company) {
            $this->audit->log($action, $about, $changes, ['legal_entity_id' => $company, 'workforce_office_id' => (int) $office->id] + (count($companies) === 1 ? [] : ['legal_entity_ids' => $companies]), $by);
        }
    }
}
