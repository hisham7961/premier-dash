<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Models\LegalDataRoom;
use Carbon\CarbonImmutable;

/**
 * Who a room is for, what for, and between which days, in the entity's own time.
 *
 * Both days count whole: a room opens at the first moment of one and is over at the last of the other.
 */
final readonly class RoomTerms
{
    private const LEAST_PURPOSE = 10;

    private function __construct(
        public string $name,
        public string $recipient,
        public string $purpose,
        public ?string $from,
        public ?string $until,
        public string $zone,
    ) {}

    /** @param  array<string, mixed>  $given */
    public static function from(array $given, string $zone): self
    {
        $day = static fn (string $which): ?string => filled($given[$which] ?? null) ? (string) $given[$which] : null;

        return new self(
            trim((string) ($given['name'] ?? '')),
            trim((string) ($given['recipient'] ?? '')),
            trim((string) ($given['purpose'] ?? '')),
            $day('from'),
            $day('until'),
            $zone,
        );
    }

    /** What a room says now, with anything given in place of it. */
    public static function of(LegalDataRoom $room, string $zone, array $given = []): self
    {
        return self::from($given + [
            'name' => $room->name,
            'recipient' => $room->recipient,
            'purpose' => $room->purpose,
            'from' => self::dayOf($room->opens_at, $zone),
            'until' => self::dayOf($room->closes_at, $zone),
        ], $zone);
    }

    public static function dayOf(\DateTimeInterface $moment, string $zone): string
    {
        return CarbonImmutable::instance($moment)->setTimezone($zone)->toDateString();
    }

    /** The longest a room may stand open, counted from today. */
    public static function longestDays(): int
    {
        return max(1, (int) config('premier.legal.data_rooms.longest_days', 180));
    }

    public function opens(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->from, $this->zone)->startOfDay()->utc();
    }

    public function closes(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->until, $this->zone)->endOfDay()->utc();
    }

    public function today(): string
    {
        return CarbonImmutable::now($this->zone)->toDateString();
    }

    public function latestEnd(): string
    {
        return CarbonImmutable::now($this->zone)->addDays(self::longestDays())->toDateString();
    }

    /** @return array<string, mixed> the columns of the room */
    public function columns(): array
    {
        return [
            'name' => $this->name,
            'recipient' => $this->recipient,
            'purpose' => $this->purpose,
            'opens_at' => $this->opens(),
            'closes_at' => $this->closes(),
        ];
    }

    /** @return list<string> */
    public function problems(): array
    {
        $words = array_keys(array_filter([
            'name_missing' => $this->name === '',
            'recipient_missing' => $this->recipient === '',
            'purpose_too_short' => mb_strlen($this->purpose) < self::LEAST_PURPOSE,
        ]));

        if ($this->from === null || $this->until === null) {
            return [...$words, 'needs_both_days'];
        }

        return [...$words, ...array_keys(array_filter([
            'ends_before_it_begins' => $this->until < $this->from,
            'end_has_passed' => $this->until < $this->today(),
            'end_too_far_away' => $this->until > $this->latestEnd(),
        ]))];
    }
}
