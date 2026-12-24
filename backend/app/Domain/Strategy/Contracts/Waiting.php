<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** Something somebody has to decide. */
final readonly class Waiting implements JsonSerializable
{
    /**
     * @param  string  $kind  `<piece>.<what>`, one for each sort of decision
     * @param  string  $severity  one of {@see Severity::ALL}
     * @param  string  $since  the day it began to wait
     * @param  string|null  $dueOn  the day it should be decided by
     * @param  bool  $isTheirs  the reader is somebody who can decide it, and not only somebody who may see it
     */
    public function __construct(
        public string $kind,
        public int $recordId,
        public Said $title,
        public string $severity,
        public string $since,
        public string $link,
        public ?string $dueOn = null,
        public bool $isTheirs = true,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'kind' => $this->kind, 'record_id' => $this->recordId, 'title' => $this->title, 'severity' => $this->severity,
            'since' => $this->since, 'due_on' => $this->dueOn, 'link' => $this->link, 'is_theirs' => $this->isTheirs,
        ];
    }
}
