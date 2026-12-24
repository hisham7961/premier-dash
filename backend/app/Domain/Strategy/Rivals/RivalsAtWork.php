<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use Carbon\CarbonImmutable;

/** One bounded round over the competitors of a company, for a turn or for a person who asked. */
final readonly class RivalsAtWork
{
    /** Pages of one round over all competitors, and those among them that may be opened in a browser. */
    public const PAGES = 40;

    private const RENDERS = 5;

    /** Pages of one competitor in one round, so that a large shop does not take the turn of the others. */
    private const PAGES_OF_ONE = 12;

    /** A page is not tried twice within this many hours unless somebody asks. */
    private const HOURS = 20;

    public function __construct(private RivalReader $reader, private ItemMatches $matches, private PeerFit $fit, private Outlooks $outlooks, private RivalNews $news) {}

    /** @return array{looked_at: int, pages: int, not_read: int, changes: int, is_over: bool} */
    public function read(Knowledge $who, \DateTimeImmutable $until, ?StrategyParty $only = null): array
    {
        $told = ['looked_at' => 0, 'pages' => 0, 'not_read' => 0, 'changes' => 0, 'is_over' => false];
        $allowance = BoundedAllowance::forPages(self::PAGES, self::RENDERS);
        $parties = $only !== null ? collect([$only]) : RivalBook::followed()->whateverItNeeds()->get()
            ->sortBy(static fn (StrategyParty $one): string => (string) StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $one->id)->where('is_followed', true)->min('tried_at'));

        foreach ($parties as $party) {
            $one = $this->reader->look(
                $who, $party, $allowance, $only === null ? 86_400 : 3_600, $until,
                $only === null ? CarbonImmutable::now()->subHours(self::HOURS) : null, $only === null ? self::PAGES_OF_ONE : self::PAGES,
            );
            $told['looked_at']++;
            $told['pages'] += $one['read'] + $one['unchanged'];
            $told['not_read'] += $one['not_read'];
            $told['changes'] += count($one['changes']);

            if ($one['is_over']) {
                $told['is_over'] = true;
                break;
            }
        }

        $this->news->tell($who);

        return $told;
    }

    /** @return array{looked_at: int, outlooks: int, settled: int, is_over: bool} */
    public function think(Knowledge $who, \DateTimeImmutable $until, ?StrategyParty $only = null): array
    {
        $told = ['looked_at' => 0, 'outlooks' => 0, 'settled' => $only === null ? $this->outlooks->settle($who) : 0, 'is_over' => false];

        foreach ($only !== null ? [$only] : RivalBook::followed()->whateverItNeeds()->orderBy('id')->get() as $party) {
            if (now()->toDateTimeImmutable() >= $until) {
                $told['is_over'] = true;
                break;
            }

            StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->whereNull('gone_since')->orderBy('id')
                ->chunkById(500, fn ($items) => $this->matches->look($who, $items->all()));
            $this->fit->work($who, $party);
            $told['outlooks'] += count($this->outlooks->work($who, $party));
            $told['looked_at']++;
        }

        return $told;
    }
}
