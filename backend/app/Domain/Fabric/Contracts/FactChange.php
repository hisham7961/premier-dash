<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;

/** What one row changed of what stands. The fields are those of the dataset, amounts as told, a person as a digest. */
final readonly class FactChange
{
    /**
     * @param  int  $fact  its row in the table of the dataset
     * @param  int  $record  the state that stands now
     * @param  CarbonImmutable  $seenAt  the moment the source gives for it, otherwise when it was read
     * @param  string  $mode  how it came, as `Taking` says: history that is brought in later is not news
     * @param  ?array<string, mixed>  $before  null where nothing stood
     * @param  array<string, mixed>  $now  empty where the source no longer has it
     * @param  bool  $isSaid  whether `seenAt` is the word of the source, and not the moment of reading
     * @param  bool  $isReadAgain  whether nothing changed there: what it had told is read in another way now
     */
    public function __construct(
        public int $company,
        public int $source,
        public string $dataset,
        public string $key,
        public int $fact,
        public int $record,
        public int $revision,
        public CarbonImmutable $seenAt,
        public string $mode,
        public ?array $before,
        public array $now,
        public bool $wasGone = false,
        public bool $isGone = false,
        public bool $isSaid = false,
        public bool $isReadAgain = false,
    ) {}

    public function isNew(): bool
    {
        return $this->before === null;
    }

    public function hasChanged(string $field): bool
    {
        return ($this->before[$field] ?? null) !== ($this->now[$field] ?? null);
    }
}
