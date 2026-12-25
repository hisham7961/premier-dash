<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Events;

use App\Domain\Workforce\Actor;
use DateTimeInterface;
use InvalidArgumentException;

/** One thing that happened: what, by whom, and the numbers of the records of this office it is about. */
final readonly class OfficeEvent
{
    /** A key, a day or a moment. Whatever has a blank or a capital in it is somebody's words. */
    private const WORD = '/^(?:[a-z0-9][a-z0-9_.:-]{0,79}|\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2}))?)$/D';

    /**
     * @param  int|null  $person  a colleague, by their number in `workforce_people`
     * @param  array<string, int|bool|string|null>  $facts  keys of {@see EventType::facts()}
     */
    public function __construct(
        public EventType $type,
        public Actor $actor,
        public ?int $deployment = null,
        public ?int $order = null,
        public ?int $run = null,
        public ?int $meeting = null,
        public ?int $department = null,
        public ?int $person = null,
        public array $facts = [],
        public ?DateTimeInterface $at = null,
    ) {
        $strange = array_diff(array_keys($facts), $type->facts());

        if ($strange !== []) {
            throw new InvalidArgumentException($type->value.' is not told with '.implode(', ', $strange));
        }

        foreach ($facts as $key => $fact) {
            if (! ($fact === null || is_int($fact) || is_bool($fact) || (is_string($fact) && preg_match(self::WORD, $fact) === 1))) {
                throw new InvalidArgumentException("{$type->value} is told with a word by its key or a number as {$key}");
            }
        }
    }
}
