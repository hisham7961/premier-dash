<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

/** What a mandate says: how each duty is done, how much of it in a day, when nobody is told, and who hears. */
final readonly class Terms
{
    public const ALONE = 'alone';

    public const ASKS = 'asks';

    public const OFF = 'off';

    public const MODES = [self::ALONE, self::ASKS, self::OFF];

    /** The least and the most a limit may be set to, and what holds where nobody set it. */
    public const LIMITS = [
        'steps_a_day' => [10, 1000, 400],
        'minutes_a_day' => [30, 1440, 600],
        'tasks_a_day' => [0, 100, 20],
        'remind_after_days' => [1, 60, 3],
    ];

    /**
     * @param  array<string, string>  $duties
     * @param  array<string, int>  $limits
     * @param  array{from: string, to: string}|null  $quiet  on the clock of the company
     * @param  list<int>  $hears  nobody named means whoever administers the center there
     */
    private function __construct(public array $duties, public array $limits, public ?array $quiet, public array $hears) {}

    /** What holds until a company approved a mandate of its own: what the pieces do by themselves, and nothing more. */
    public static function usual(): self
    {
        return self::fromKept([]);
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept): self
    {
        $duties = [];
        $limits = [];

        foreach (Duties::ALL as $duty) {
            // A duty that came after the mandate was approved was not approved with it.
            $duties[$duty] = $kept['duties'][$duty] ?? ($kept === [] ? self::ALONE : self::ASKS);
        }

        foreach (self::LIMITS as $limit => [, , $usual]) {
            $limits[$limit] = (int) ($kept['limits'][$limit] ?? $usual);
        }

        $hears = array_values(array_unique(array_map(intval(...), $kept['hears'] ?? [])));
        sort($hears);

        return new self($duties, $limits, $kept === [] ? ['from' => '21:00', 'to' => '07:00'] : ($kept['quiet'] ?? null), $hears);
    }

    public function modeOf(string $duty): string
    {
        return $this->duties[$duty] ?? self::OFF;
    }

    /** Whether nobody is to be told at this time of the company's day. */
    public function isQuietAt(\DateTimeInterface $now): bool
    {
        if ($this->quiet === null || $this->quiet['from'] === $this->quiet['to']) {
            return false;
        }

        $time = $now->format('H:i');
        ['from' => $from, 'to' => $to] = $this->quiet;

        return $from < $to ? $time >= $from && $time < $to : $time >= $from || $time < $to;
    }

    /** @return array{duties: array<string, string>, limits: array<string, int>, quiet: array{from: string, to: string}|null, hears: list<int>} */
    public function toKept(): array
    {
        return ['duties' => $this->duties, 'limits' => $this->limits, 'quiet' => $this->quiet, 'hears' => $this->hears];
    }
}
