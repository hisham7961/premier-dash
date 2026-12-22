<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Domain\Approvals\ApprovalDigest;

/**
 * One thing that would be done outside this platform, exactly as it would be done.
 *
 * What is in the payload is what an approval is given for. It is put together here from what is stored
 * and from what somebody typed, every time, so an approval of yesterday's version covers yesterday's.
 */
final readonly class OutwardAct
{
    /**
     * @param  array<string, mixed>|null  $payload  null while it cannot be said what would go
     * @param  string|null  $subjectKind  a key of the registry of legal records
     * @param  class-string|null  $subjectType
     * @param  string|null  $destination  the host it would go to, or null where nothing here could reach it
     */
    public function __construct(
        public string $operation,
        public int $legalEntityId,
        public ?int $companyId = null,
        public ?string $subjectKind = null,
        public ?string $subjectType = null,
        public ?int $subjectId = null,
        public ?string $subjectVersion = null,
        public ?array $payload = null,
        public ?string $destination = null,
        public ?string $recipient = null,
    ) {}

    public function digest(): ?string
    {
        return $this->payload === null ? null : ApprovalDigest::of($this->payload);
    }
}
