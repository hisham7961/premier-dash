<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** What is to be told: in which company, of which type, about what, and by which key it is known when it is told again. */
final readonly class EventDraft
{
    private const LONGEST = 191;

    /** @var array<string, scalar> */
    public array $facts;

    public string $severity;

    public string $key;

    /**
     * @param  string  $key  the same for the same thing that happened, however often and by whichever way it is learned of
     * @param  array<string, mixed>  $facts  those its type names
     * @param  ?string  $about  a dataset or a kind of thing, with its number in `aboutKey`
     * @param  ?int  $record  the state of the source that says so
     * @param  ?string  $correlation  of what set it off; without one, that of the work it is told in
     */
    public function __construct(
        public int $company,
        public string $type,
        string $key,
        public CarbonImmutable $occurredAt,
        array $facts = [],
        public ?int $source = null,
        public ?string $about = null,
        public ?string $aboutKey = null,
        public ?int $record = null,
        ?string $severity = null,
        public ?string $correlation = null,
    ) {
        $its = EventType::of($type);
        $this->facts = $its->read($facts);
        $this->severity = $severity ?? $its->severity;

        if ($key === '' || ($about === null) !== ($aboutKey === null)) {
            throw new InvalidArgumentException("An event of {$type} says by which key it is known, and the number of what it is about.");
        }

        $key = "{$type}:{$key}";
        $this->key = strlen($key) <= self::LONGEST ? $key : "{$type}:".hash('sha256', $key);
    }

    public function version(): int
    {
        return EventType::of($this->type)->version;
    }
}
