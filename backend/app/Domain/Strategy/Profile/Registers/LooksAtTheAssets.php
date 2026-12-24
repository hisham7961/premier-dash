<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Looks at the addresses somebody said should be looked at, as often as they said, a few at a time. */
final readonly class LooksAtTheAssets implements TakesATurn
{
    private const AT_A_TIME = 12;

    /** Pages of one turn. An address of a site takes up to five of them. */
    private const MOST_PAGES = 40;

    private const DAYS = ['day' => 1, 'week' => 7, 'month' => 30];

    public function __construct(private AssetScout $scout, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.know.assets';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        // Three times a day, so that what one turn left is taken by the next.
        return $this->due($company)->exists() ? $now->format('Y-m-d').'T'.str_pad((string) (intdiv($now->hour, 8) * 8), 2, '0', STR_PAD_LEFT) : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $allowance = BoundedAllowance::forPages(self::MOST_PAGES);
        $counts = ['looked_at' => 0, 'not_read' => 0, 'found' => 0, 'prices' => 0];
        $couldNot = [];

        foreach ($this->due($turn->company)->orderByRaw('looked_at nulls first')->orderBy('id')->limit(self::AT_A_TIME)->get() as $asset) {
            if (! $turn->hasTimeLeft()) {
                break;
            }

            $told = $this->scout->look($who, $asset, $allowance);
            $counts['looked_at']++;
            $counts['found'] += $told['found'];
            $counts['prices'] += $told['prices'];

            if (! in_array($told['state'], [PageRead::READ, PageRead::UNCHANGED], true)) {
                $counts['not_read']++;
                $couldNot[] = Said::of('strategy_know.turns.asset_not_read', ['address' => (string) $asset->host]);
            }
        }

        return new TurnTold(
            match (true) {
                $counts['looked_at'] === 0 => TurnTold::NOTHING,
                $couldNot !== [] => TurnTold::PARTLY,
                default => TurnTold::DONE,
            },
            $counts['looked_at'] === 0 ? [] : [Said::of('strategy_know.turns.assets', ['looked' => $counts['looked_at'], 'found' => $counts['found']])], $couldNot, $counts,
        );
    }

    /** @return Builder<StrategyAsset> */
    private function due(LegalEntity $company): Builder
    {
        return StrategyAsset::query()->where('legal_entity_id', $company->id)->where('state', StrategyAsset::CONFIRMED)->whereNotNull('address')
            ->where(static function (Builder $any): void {
                foreach (self::DAYS as $often => $days) {
                    $any->orWhere(static fn (Builder $one): Builder => $one->where('looked_every', $often)
                        ->where(static fn (Builder $when): Builder => $when->whereNull('looked_at')->orWhere('looked_at', '<=', now()->subDays($days)->addHours(8))));
                }
            });
    }
}
