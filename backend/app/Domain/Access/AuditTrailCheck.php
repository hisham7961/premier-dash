<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Illuminate\Support\Str;

/**
 * What reading the whole audit trail found.
 */
final readonly class AuditTrailCheck
{
    public const WHOLE = 'whole';

    public const CHANGED = 'changed';

    /** Nothing was found wrong, and some of it could not be read: the key it was marked with is gone. */
    public const CANNOT_SAY = 'cannot_say';

    /**
     * @param  int  $foreign  Entries that carry no mark although marks were being made.
     * @param  int  $unmarked  Entries from before there were marks, known only since they were sealed.
     * @param  int  $waiting  Entries no batch covers yet. One of these can be removed unseen.
     * @param  bool  $cutShort  The seal the security log names is not in the trail.
     * @param  list<int>  $entriesToLookAt
     * @param  list<int>  $sealsToLookAt
     */
    public function __construct(
        public int $entries,
        public int $altered,
        public int $missing,
        public int $foreign,
        public int $brokenSeals,
        public int $unreadable,
        public int $unmarked,
        public int $waiting,
        public bool $cutShort,
        public array $entriesToLookAt,
        public array $sealsToLookAt,
        public ?string $lastSeal,
    ) {}

    public function verdict(): string
    {
        return match (true) {
            $this->altered + $this->missing + $this->foreign + $this->brokenSeals > 0, $this->cutShort => self::CHANGED,
            $this->unreadable > 0 => self::CANNOT_SAY,
            default => self::WHOLE,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $found = ['verdict' => $this->verdict()];

        foreach (get_object_vars($this) as $name => $value) {
            $found[Str::snake($name)] = $value;
        }

        return $found;
    }
}
