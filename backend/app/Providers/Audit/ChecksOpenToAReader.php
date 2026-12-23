<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Legal\Work\OpenChecks;
use App\Models\User;

/** What the pages of the audit ask before they open a finding, for the work that finding gave. */
final readonly class ChecksOpenToAReader implements OpenChecks
{
    public function __construct(private BooksAudit $audit) {}

    public function openTo(User $reader): array
    {
        return $this->audit->readableBy($reader);
    }
}
