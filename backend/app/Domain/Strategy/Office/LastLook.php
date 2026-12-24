<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\Book;
use App\Domain\Strategy\Said;
use App\Domain\Support\WorkTurns;
use App\Models\StrategyBrief;
use App\Models\WorkTurn;
use Illuminate\Database\Eloquent\Builder;

/**
 * How the last look for critical events of a company ended, for whoever is shown those that were found. That none
 * was found says something only where it was looked, lately, and every part could answer.
 */
final readonly class LastLook
{
    /** None has ended yet. */
    public const NEVER = 'never';

    /** It looks every hour, and has not for longer than that explains. */
    public const LATE = 'late';

    /** It broke before it came to an end. */
    public const BROKEN = 'broken';

    /** Some parts failed when they were asked. */
    public const FAILED = 'failed';

    /** Some parts had nothing to go by. */
    public const SILENT = 'silent';

    public const WHOLE = 'whole';

    /** After these, that nothing was found means nothing. */
    public const NOT_KNOWN = [self::NEVER, self::LATE, self::BROKEN, self::FAILED];

    private const LATE_AFTER_HOURS = 3;

    private const SHOWN_FOR_DAYS = 2;

    public function __construct(private WorkTurns $turns) {}

    /** @return Builder<StrategyBrief> the events of the last days, as whoever asks may read them */
    public static function events(int $company): Builder
    {
        return StrategyBrief::query()->where('legal_entity_id', $company)->where('kind', BriefKinds::EVENT)->where('made_at', '>=', now()->utc()->subDays(self::SHOWN_FOR_DAYS))->orderByDesc('id');
    }

    /** How many of them nobody has taken on. */
    public static function free(int $company): int
    {
        return self::events($company)->whereDoesntHave('marks', static fn (Builder $marks): Builder => $marks->whereNotNull('acknowledged_at'))->count();
    }

    /**
     * @param  bool  $isSomethingShown  whether events stand beside it
     * @return array{state: string, at: string|null, failed: int, silent: int, said: Said}
     */
    public function of(int $company, bool $isSomethingShown): array
    {
        $last = $this->turns->last(TellsWhatIsGrave::NAME, Book::ofEntity($company));
        $counts = [...['asked' => 0, 'failed' => 0, 'silent' => 0], ...$last?->came_to['counts'] ?? []];
        $state = match (true) {
            $last === null => self::NEVER,
            $last->ended_at->lessThan(now()->subHours(self::LATE_AFTER_HOURS)) => self::LATE,
            $last->state !== WorkTurn::FINISHED => self::BROKEN,
            $counts['failed'] > 0 => self::FAILED,
            $counts['silent'] > 0 => self::SILENT,
            default => self::WHOLE,
        };

        return [
            'state' => $state, 'at' => $last?->ended_at->toIso8601String(), 'failed' => $counts['failed'], 'silent' => $counts['silent'],
            'said' => Said::of('strategy_office.looked.'.$state.($isSomethingShown && in_array($state, [self::SILENT, self::WHOLE], true) ? '_beside' : ''), [
                'count' => (string) ($state === self::FAILED ? $counts['failed'] : $counts['silent']), 'asked' => (string) $counts['asked'],
            ]),
        ];
    }
}
