<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

/**
 * A question whose answer is made first: it is ordered, it is looked after, and what was made is fetched from where it
 * lies. That may be a storage of somebody else, so what it may be called stands here and not in the answer.
 */
final readonly class Made
{
    /** The word of the cursor under which the number of an ordered report stands. */
    public const PLACE = 'made';

    /** What a packed report may hold at most, and what it may be itself. */
    public const MOST_BYTES = 134_217_728;

    public const MOST_PACKED = 33_554_432;

    /** A table packs well, and hardly any packs better than this. */
    public const MOST_TIMES = 200;

    /** What is no longer than this is not measured against what it was packed to. */
    public const SMALL = 1_048_576;

    public const LONGEST_MINUTES = 1_440;

    /**
     * @param  list<string>  $ready
     * @param  list<string>  $works
     * @param  list<string>  $failed
     * @param  array<string, string>  $storage  whole names, each with the page that says so
     * @param  array<string, string>  $family  what a name may end in. It opens nothing: a person says yes to one whole name
     * @param  list<string>  $columns  that must be there, or it is another report
     * @param  list<string>  $below  how what stands under the last day begins, in the place of a day: its sums, a line of the provider
     */
    private function __construct(
        public Asked $asks,
        public string $number,
        public Asked $waits,
        public string $state,
        public array $ready,
        public array $works,
        public array $failed,
        public int $againAfter,
        public int $mostMinutes,
        public string $address,
        public ?string $aloneIn,
        public bool $mayBeNone,
        public array $storage,
        public array $family,
        public ?string $packed,
        public string $as,
        public array $columns,
        public ?string $day,
        public array $below,
        public int $mostPacked,
        public int $mostBytes,
        public int $mostTimes,
    ) {}

    /** @param  array<string, mixed>  $told */
    public static function read(string $dataset, array $told): self
    {
        ['asks' => $asks, 'waits' => $waits, 'lies_at' => $lies] = $told;
        $words = static fn (mixed $given): array => array_values(array_map(strval(...), (array) $given));

        return new self(
            Asked::read("{$dataset}.asks", (array) $asks['ask'], ['must' => [$asks['number']]]),
            (string) $asks['number'],
            Asked::read("{$dataset}.waits", (array) $waits['ask'], ['must' => [$waits['state']]]),
            (string) $waits['state'],
            $words($waits['ready']), $words($waits['works']), $words($waits['failed']),
            (int) $waits['again_after'], (int) $waits['most_minutes'],
            (string) $lies['address'],
            isset($lies['alone_in']) ? (string) $lies['alone_in'] : null,
            (bool) ($lies['may_be_none'] ?? false),
            array_map(strval(...), (array) ($lies['storage'] ?? [])), array_map(strval(...), (array) ($lies['family'] ?? [])),
            isset($lies['packed']) ? (string) $lies['packed'] : null,
            (string) $lies['as'],
            $words($lies['columns']),
            isset($lies['day']) ? (string) $lies['day'] : null,
            $words($lies['below'] ?? []),
            (int) ($lies['most_packed'] ?? self::MOST_PACKED), (int) ($lies['most_bytes'] ?? self::MOST_BYTES), (int) ($lies['most_times'] ?? self::MOST_TIMES),
        );
    }

    public function isNamed(string $host): bool
    {
        return isset($this->storage[$host]);
    }

    public function isOfAFamily(string $host): bool
    {
        return array_any(array_keys($this->family), static fn (int|string $one): bool => str_ends_with($host, '.'.$one));
    }
}
