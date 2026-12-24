<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** One bounded round over the competitors of a company, for a turn or for a person who asked. */
final readonly class RivalsAtWork
{
    /** Pages of one round over all competitors, below whatever the budget of the company allows. */
    public const PAGES = 40;

    /** Pages of one competitor in one round, so that a large shop does not take the turn of the others. */
    private const PAGES_OF_ONE = 12;

    /** A page is not tried twice within this many hours unless somebody asks. */
    private const HOURS = 20;

    public function __construct(private RivalReader $reader, private ItemMatches $matches, private PeerFit $fit, private Outlooks $outlooks, private RivalNews $news, private ResearchAllowances $allowances) {}

    /** @return array{looked_at: int, pages: int, not_read: int, changes: int, is_over: bool} */
    public function read(Knowledge $who, Turn|\DateTimeInterface $until, ?StrategyParty $only = null, ?User $by = null): array
    {
        $told = ['looked_at' => 0, 'pages' => 0, 'not_read' => 0, 'changes' => 0, 'is_over' => false];
        // The same key for as long as the day lasts, so that a round that was cut off goes on as the same run.
        $allowance = $this->allowances->open(Errand::for($who->company, ResearchModule::COMPETITORS, 'rivals.'.($only === null ? 'daily' : 'party-'.$only->id).'.'.CarbonImmutable::now()->toDateString(), askedBy: $by));
        $left = self::PAGES;
        $parties = $only !== null ? collect([$only]) : RivalBook::followed()->whateverItNeeds()->get()
            ->sortBy(static fn (StrategyParty $one): string => (string) StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $one->id)->where('is_followed', true)->min('tried_at'));

        foreach ($parties as $party) {
            $one = $this->reader->look(
                $who, $party, $allowance, $only === null ? $allowance->maxAge ?? 86_400 : 3_600, $until,
                $only === null ? CarbonImmutable::now()->subHours(self::HOURS) : null, $only === null ? min($left, self::PAGES_OF_ONE) : self::PAGES,
            );
            $told['looked_at']++;
            $told['pages'] += $one['read'] + $one['unchanged'];
            $told['not_read'] += $one['not_read'];
            $told['changes'] += count($one['changes']);
            $left -= $one['read'] + $one['unchanged'] + $one['not_read'];

            if ($one['is_over'] || $left <= 0) {
                $told['is_over'] = true;
                break;
            }
        }

        $this->news->tell($who);

        return $told;
    }

    /** @return array{looked_at: int, outlooks: int, settled: int, is_over: bool} */
    public function think(Knowledge $who, Turn|\DateTimeInterface $until, ?StrategyParty $only = null): array
    {
        $told = ['looked_at' => 0, 'outlooks' => 0, 'settled' => $only === null ? $this->outlooks->settle($who) : 0, 'is_over' => false];

        foreach ($only !== null ? [$only] : RivalBook::followed()->whateverItNeeds()->orderBy('id')->get() as $party) {
            if (Turn::isOver($until)) {
                $told['is_over'] = true;
                break;
            }

            $outlooks = DB::transaction(fn (): ?int => $this->thinkOf($who, $party));
            $told['outlooks'] += $outlooks ?? 0;
            $told['looked_at'] += $outlooks === null ? 0 : 1;
        }

        return $told;
    }

    /** @return int|null how many outlooks there are, or null where they were joined with another since this began: that one has a turn of its own */
    private function thinkOf(Knowledge $who, StrategyParty $party): ?int
    {
        RivalReading::alone((int) $party->id);

        if (StrategyParty::whichCountsFor((int) $party->id) !== (int) $party->id) {
            return null;
        }

        StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->whereNull('gone_since')->orderBy('id')
            ->chunkById(500, fn ($items) => $this->matches->look($who, $items->all()));
        $this->fit->work($who, $party);

        return count($this->outlooks->work($who, $party));
    }
}
