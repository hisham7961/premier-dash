<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Strategy\Discovery\Vocabulary;
use App\Domain\Strategy\Said;
use App\Models\StrategyWatchChange;

/** One change that was seen, as one sentence with what was before and what is now. */
final class ChangeInASentence
{
    private const AVAILABLE = ['in_stock', 'in_store_only', 'limited', 'out_of_stock', 'discontinued', 'pre_order', 'back_order', 'made_to_order', 'reserved'];

    public static function of(StrategyWatchChange $one): Said
    {
        $about = $one->about ?? '';

        return match (true) {
            $one->kind === 'price' && $one->before !== null && $one->now !== null => Said::of('strategy_look.changed.price_'.($one->percent === null ? 'moved' : (str_starts_with((string) $one->percent, '-') ? 'fell' : 'rose')), [
                'about' => $about, 'before' => $one->before, 'now' => $one->now, 'currency' => (string) $one->currency, 'percent' => rtrim(rtrim(ltrim((string) $one->percent, '-'), '0'), '.'),
            ]),
            $one->kind === 'availability' => Said::of('strategy_look.changed.availability', ['about' => $about, 'before' => self::available($one->before), 'now' => self::available($one->now)]),
            $one->kind === 'offer' && $one->weight !== StrategyWatchChange::MINOR => Said::of('strategy_look.changed.offer', ['about' => $about, 'now' => (string) $one->now, 'currency' => (string) $one->currency]),
            $one->kind === 'offer' => Said::of('strategy_look.changed.offer_until', ['about' => $about, 'now' => (string) $one->now]),
            in_array($one->kind, ['new_item', 'item_not_shown', 'published', 'new_find'], true) => Said::of('strategy_look.changed.'.$one->kind.($one->how_many === 1 ? '' : '_several'), ['about' => $about, 'count' => $one->how_many]),
            $one->kind === 'law' => Said::of('strategy_look.changed.law', [
                'place' => ['en' => Vocabulary::place((string) $one->place, 'en'), 'ar' => Vocabulary::place((string) $one->place, 'ar')],
                'before' => Said::of('strategy_core.law.'.$one->before), 'now' => Said::of('strategy_core.law.'.$one->now),
            ]),
            in_array($one->kind, ['reviews', 'about_them'], true) => Said::of('strategy_look.changed.'.$one->kind, ['about' => $about, 'before' => (string) $one->before, 'now' => (string) $one->now]),
            default => Said::of('strategy_look.changed.'.$one->kind),
        };
    }

    private static function available(?string $code): string|Said
    {
        return in_array($code, self::AVAILABLE, true) ? Said::of('strategy_look.availability.'.$code) : (string) $code;
    }
}
