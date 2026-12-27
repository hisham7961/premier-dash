<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\Severity;
use App\Models\StrategyGuardian;
use Carbon\CarbonImmutable;

/** How a guardian of one company watches: what follows from its settings, worked out in one place. */
final readonly class Watching
{
    public const CALM = 'calm';

    public const NORMAL = 'normal';

    public const KEEN = 'keen';

    /** What a limit is taken times. A calm guardian speaks of what is large, a keen one of what is small as well. */
    public const SENSITIVITIES = [self::CALM => '1.5', self::NORMAL => '1', self::KEEN => '0.6'];

    /** What somebody may set by themselves. The rest changes what is found and goes through an approval. */
    public const SET_BY_ONE = [
        'is_on', 'cadence', 'hour', 'weekday', 'month_day', 'hears_changes', 'rest_hours', 'opens_tasks', 'tells_from', 'told_to', 'quiet_days', 'priority', 'minutes_a_day', 'tasks_a_day',
    ];

    public const SET_BY_TWO = ['sensitivity', 'limits', 'left_out', 'look_back_days', 'horizon_days'];

    public function __construct(public StrategyGuardian $guardian, private Questions $questions) {}

    /** @return array<string, mixed> */
    public static function settings(StrategyGuardian $guardian): array
    {
        $settings = [];

        foreach ([...self::SET_BY_ONE, ...self::SET_BY_TWO] as $one) {
            $settings[$one] = $guardian->{$one};
        }

        return $settings;
    }

    /** @return array<string, Question> */
    public function questions(): array
    {
        return array_diff_key($this->questions->of($this->guardian->guardian), array_flip($this->guardian->left_out));
    }

    /** @return list<string> what this guardian asks about */
    public function causes(): array
    {
        return array_values(array_unique(array_map(static fn (Question $one): string => $one->cause, $this->questions())));
    }

    /**
     * The limits one question is asked with: what the company set, else the horizon of the guardian where
     * the limit is how far ahead it looks, else the usual one by how keen the guardian is.
     *
     * @param  list<string>  $scales
     * @return array<string, string>
     */
    public function limits(Question $question, array $scales): array
    {
        $usual = $this->questions->usual($question->key);
        $by = self::SENSITIVITIES[$this->guardian->sensitivity] ?? '1';
        $limits = [];

        foreach ($usual as $name => $limit) {
            $limits[$name] = match (true) {
                $name === $question->ahead => (string) $this->guardian->horizon_days,
                in_array($name, $scales, true) => self::plain(bcmul($limit, $by, 2)),
                default => $limit,
            };
        }

        return array_map(strval(...), [...$limits, ...array_intersect_key($this->guardian->limits[$question->key] ?? [], $usual)]);
    }

    /** Whole days that are over: half a day set against a whole one always looks like a fall. */
    public static function days(StrategyGuardian $guardian, CarbonImmutable $today): DateRange
    {
        return DateRange::of($today->subDays($guardian->look_back_days), $today->subDay());
    }

    public function tells(string $severity): bool
    {
        return self::rank($severity) <= self::rank($this->guardian->tells_from);
    }

    /** The worst is nought. */
    public static function rank(string $severity): int
    {
        return (int) array_search($severity, Severity::ALL, true);
    }

    public static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
