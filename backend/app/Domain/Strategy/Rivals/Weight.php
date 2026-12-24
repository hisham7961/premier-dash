<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Said;
use App\Models\StrategyRivalChange;

/** How much a change weighs, and why. The steps are the same for everybody and are said beside each change. */
final readonly class Weight
{
    /** From here on a movement of a price is large, and from here on it is worth a line, in percent. */
    public const LARGE = 10;

    public const SOME = 3;

    /** @param  list<Said>  $because */
    private function __construct(public string $step, public array $because) {}

    /**
     * @param  string  $kind  of the change
     * @param  string|null  $percent  how far a price or a rating moved
     * @param  bool  $isBesideOurs  the item stands beside one of our offers
     * @param  bool  $isInOurMarket  the place is one of our markets, present or planned
     */
    public static function of(string $kind, ?string $percent, bool $isBesideOurs, bool $isInOurMarket): self
    {
        $because = [];
        $moved = $percent === null ? null : (bccomp($percent, '0', 2) < 0 ? bcmul($percent, '-1', 2) : $percent);
        $steps = match ($kind) {
            'price_up', 'price_down', 'offer_started', 'offer_deeper' => match (true) {
                $moved === null => 0,
                bccomp($moved, (string) self::LARGE, 2) >= 0 => 1,
                bccomp($moved, (string) self::SOME, 2) >= 0 => 0,
                default => -2,
            },
            'expansion', 'place' => $isInOurMarket ? 1 : 0,
            'version', 'release_note', 'platform', 'price_money', 'price_terms' => -1,
            default => 0,
        };

        if ($moved !== null) {
            $because[] = Said::of('strategy_rivals.weight.'.match (true) {
                bccomp($moved, (string) self::LARGE, 2) >= 0 => 'large',
                bccomp($moved, (string) self::SOME, 2) >= 0 => 'some',
                default => 'small',
            }, ['percent' => rtrim(rtrim(bcadd($moved, '0', 1), '0'), '.') ?: '0']);
        }

        if ($isBesideOurs) {
            $steps++;
            $because[] = Said::of('strategy_rivals.weight.beside_ours');
        } elseif (in_array($kind, ['price_up', 'price_down', 'offer_started', 'offer_deeper', 'offer_ended', 'item_new', 'item_gone', 'item_back', 'availability'], true)) {
            $steps--;
            $because[] = Said::of('strategy_rivals.weight.not_beside_ours');
        }

        if ($isInOurMarket) {
            $because[] = Said::of('strategy_rivals.weight.our_market');
        }

        return new self(match (true) {
            $steps >= 2, $kind === 'expansion' && $isInOurMarket, $kind === 'place' && $isInOurMarket => StrategyRivalChange::MATERIAL,
            $steps >= 0 => StrategyRivalChange::NOTABLE,
            default => StrategyRivalChange::MINOR,
        }, $because === [] ? [Said::of('strategy_rivals.weight.of_its_kind')] : $because);
    }
}
