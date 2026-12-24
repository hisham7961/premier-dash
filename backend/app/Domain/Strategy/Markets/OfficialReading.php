<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Statistics\OfficialStatistics;
use App\Domain\Research\Statistics\WorldBank;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyMarket;

/** The numbers official statistics give for the country of a market. Only a country has them: they say nothing of a niche. */
final readonly class OfficialReading
{
    public const READ = 'read';

    /** Some series were read and others were not. */
    public const PARTLY = 'partly';

    public const NOT_READ = 'not_read';

    /** Everything was read, and the office has no number for this country. */
    public const NOTHING_THERE = 'nothing_there';

    public function __construct(private OfficialStatistics $statistics, private MarketFacts $facts) {}

    /** Why it cannot be asked at all, or null. A code of `strategy_fetch`. */
    public function whyNot(): ?string
    {
        return $this->statistics->whyNot();
    }

    /** @return array{state: string, series: int, not_read: int, numbers: int, new: int, why: string|null} */
    public function read(Knowledge $who, StrategyMarket $market, Allowance $allowance, Turn|\DateTimeInterface $until): array
    {
        $told = ['state' => self::NOT_READ, 'series' => 0, 'not_read' => 0, 'numbers' => 0, 'new' => 0, 'why' => $this->whyNot()];

        foreach ($told['why'] === null ? OfficialStatistics::series() : [] as $series) {
            if (Turn::isOver($until) || ($allowance instanceof RunAllowance && $allowance->isOver())) {
                $told['not_read']++;
                $told['why'] ??= $allowance->why();

                continue;
            }

            $answer = $this->statistics->of($series, (string) $market->country, $allowance);
            $answer['read'] === null || ! $allowance instanceof RunAllowance || $allowance->heard($answer['read']);
            $isRead = $answer['why'] === null;
            $told[$isRead ? 'series' : 'not_read']++;
            $told['why'] ??= $answer['why'];

            foreach ($answer['numbers'] as $number) {
                $told['numbers']++;
                $told['new'] += $this->facts->take($who, $market, $series, $number, WorldBank::NAME, $answer['address']) ? 1 : 0;
            }
        }

        $told['state'] = match (true) {
            $told['series'] === 0 => self::NOT_READ,
            $told['not_read'] > 0 => self::PARTLY,
            default => $told['numbers'] === 0 ? self::NOTHING_THERE : self::READ,
        };
        $market->forceFill(['look_state' => $told['state'], 'look_reason' => $told['why'] === null ? null : substr($told['why'], 0, 48), 'looked_at' => now()])->save();

        return $told;
    }
}
