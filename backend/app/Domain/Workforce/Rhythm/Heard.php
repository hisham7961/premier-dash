<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Models\WorkforceOffice;
use DateTimeImmutable;

/**
 * Something changed that an employee may be set to hear of: what, in which office, about which record. The key says
 * the same thing for the same change, so that it is taken up once.
 */
final readonly class Heard
{
    /** @param  array<string, int|bool|string|null>  $facts  words by key and numbers, as in an event */
    public function __construct(
        public WorkforceOffice $office,
        public string $trigger,
        public string $key,
        public DateTimeImmutable $at,
        public ?string $subjectType = null,
        public ?int $subjectId = null,
        public array $facts = [],
    ) {}
}
