<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Models\EnterpriseProcedureVersion;

/** A version that answers a question, and the passage of it that does. */
final readonly class Found
{
    public function __construct(public EnterpriseProcedureVersion $version, public string $passage, public ?string $heading, public int $met, public bool $holdsToday) {}
}
