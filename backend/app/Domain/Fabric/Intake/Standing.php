<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

/** What stands of one key while a page goes in: its last state and, once something new was told, what is written of it. @internal */
final class Standing
{
    /** Nothing new is written of the fact, only that it was told later, or everything of it. */
    public const UNTOUCHED = 0;

    public const LATER = 1;

    public const WHOLE = 2;

    public int $writes = self::UNTOUCHED;

    /** What the fact holds after this page, where all of it is written. */
    public ?Told $values = null;

    public ?string $goneAt = null;

    /**
     * @param  int  $revision  of the state that holds now
     * @param  int  $top  the highest there is, that of a late older one included
     * @param  string  $at  the moment of the state that holds
     * @param  string  $confirmedAt  the last moment the source gave for the same state
     * @param  bool  $isOurs  the moment is the one it was read at, because the source gave none
     * @param  array<string, mixed>  $body  of the state that holds; of something that is gone, what it was before
     * @param  ?int  $record  its number, once it is written
     */
    public function __construct(
        public int $revision,
        public int $top,
        public string $at,
        public string $confirmedAt,
        public bool $isOurs,
        public string $digest,
        public array $body,
        public bool $isGone,
        public ?string $person,
        public ?int $record,
        public ?int $fact,
    ) {}
}
