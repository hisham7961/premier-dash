<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Money\Money;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Discovery\Vocabulary;
use App\Domain\Strategy\Said;
use App\Models\StrategyWatchChange;
use Brick\Math\BigDecimal;

/** One change that was seen, as one sentence with what was before and what is now. */
final class ChangeInASentence
{
    private const AVAILABLE = ['in_stock', 'in_store_only', 'limited', 'out_of_stock', 'discontinued', 'pre_order', 'back_order', 'made_to_order', 'reserved'];

    public static function of(StrategyWatchChange $one): Said
    {
        $about = $one->about ?? '';

        return match (true) {
            $one->kind === 'price' && $one->currency === null && $one->percent === null && $one->before !== null && $one->now !== null => Said::of('strategy_look.changed.price_in_other_money', ['about' => $about, 'before' => $one->before, 'now' => $one->now]),
            $one->kind === 'price' && $one->before !== null && $one->now !== null => Said::of('strategy_look.changed.price_'.($one->percent === null ? 'moved' : (str_starts_with((string) $one->percent, '-') ? 'fell' : 'rose')), [
                'about' => $about, 'before' => self::amount($one->before, $one->currency), 'now' => self::amount($one->now, $one->currency), 'currency' => (string) $one->currency, 'percent' => rtrim(rtrim(ltrim((string) $one->percent, '-'), '0'), '.'),
            ]),
            $one->kind === 'availability' => Said::of('strategy_look.changed.availability', ['about' => $about, 'before' => self::available($one->before), 'now' => self::available($one->now)]),
            $one->kind === 'offer' && $one->weight !== StrategyWatchChange::MINOR => Said::of('strategy_look.changed.offer', ['about' => $about, 'now' => self::amount($one->now, $one->currency), 'currency' => (string) $one->currency]),
            $one->kind === 'offer' => Said::of('strategy_look.changed.offer_until', ['about' => $about, 'now' => (string) $one->now]),
            // It was named and never read, so nothing is said of what stands on it.
            $one->kind === 'new_find' && $one->research_page_version_id === null => Said::of('strategy_look.changed.new_find_not_read'.($one->how_many === 1 ? '' : '_several'), ['about' => $about, 'count' => $one->how_many]),
            in_array($one->kind, ['new_item', 'item_not_shown', 'published', 'new_find'], true) => Said::of('strategy_look.changed.'.$one->kind.($one->how_many === 1 ? '' : '_several'), ['about' => $about, 'count' => $one->how_many]),
            $one->kind === 'law' => Said::of('strategy_look.changed.law', [
                'place' => ['en' => Vocabulary::place((string) $one->place, 'en'), 'ar' => Vocabulary::place((string) $one->place, 'ar')],
                'before' => Said::of('strategy_core.law.'.$one->before), 'now' => Said::of('strategy_core.law.'.$one->now),
            ]),
            in_array($one->kind, ['reviews', 'about_them'], true) => Said::of('strategy_look.changed.'.$one->kind, ['about' => $about, 'before' => (string) $one->before, 'now' => (string) $one->now]),
            default => Said::of('strategy_look.changed.'.$one->kind),
        };
    }

    /** What a page says in a word of a program and not of a reader, such as `in_stock`. Of anything else its own words are enough. */
    public static function seen(Observation $one): ?Said
    {
        return $one->kind === 'availability' && in_array($one->value, self::AVAILABLE, true) ? Said::of('strategy_look.is_given_as', ['about' => $one->about, 'now' => self::available($one->value)]) : null;
    }

    /** The same for a value beside others. @return array{code: string, en: string, ar: string}|null */
    public static function wordFor(string $what, ?string $value): ?array
    {
        return $what === 'availability' && in_array($value, self::AVAILABLE, true)
            ? ['code' => $value, 'en' => (string) __('strategy_look.availability.'.$value, locale: 'en'), 'ar' => (string) __('strategy_look.availability.'.$value, locale: 'ar')] : null;
    }

    /** How many decimals an amount is written with, or null where it is none. */
    public static function decimals(?string $value, ?string $currency): ?int
    {
        return $value === null || $currency === null ? null : strlen((string) substr((string) strrchr(self::amount($value, $currency), '.'), 1));
    }

    /** With the decimals its currency is written with, and never fewer than the page gave. */
    private static function amount(?string $value, ?string $currency): string
    {
        if ($value === null || $currency === null || preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1) {
            return (string) $value;
        }

        $written = Money::of($value, $currency)->toResponseString();

        return BigDecimal::of($written)->isEqualTo($value) ? $written : $value;
    }

    private static function available(?string $code): string|Said
    {
        return in_array($code, self::AVAILABLE, true) ? Said::of('strategy_look.availability.'.$code) : (string) $code;
    }
}
