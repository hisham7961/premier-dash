<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Said;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalOutlook;

/**
 * What could be done about something a competitor did: several answers, each with its downside and how one
 * would see that it worked, and doing nothing among them always.
 *
 * None names a price. None is about speaking with a competitor, taking what is theirs, or making reviews.
 */
final class Responses
{
    public const DO_NOTHING = 'do_nothing';

    public const ALL = [self::DO_NOTHING, 'watch_closer', 'differentiate', 'improve_offer', 'review_stock', 'experiment', 'reassess_position', 'answer_reviews'];

    /** @var array<string, list<string>> by the kind of change, or the subject of an outlook */
    private const FITS = [
        'price_down' => ['watch_closer', 'differentiate', 'improve_offer', 'experiment', 'review_stock', 'reassess_position'],
        'offer_started' => ['watch_closer', 'differentiate', 'improve_offer', 'review_stock', 'experiment'],
        'offer_deeper' => ['watch_closer', 'differentiate', 'improve_offer', 'review_stock', 'experiment'],
        'price_up' => ['watch_closer', 'improve_offer', 'review_stock', 'reassess_position'],
        'item_new' => ['watch_closer', 'differentiate', 'improve_offer', 'reassess_position'],
        'item_gone' => ['watch_closer', 'improve_offer', 'review_stock'],
        'availability' => ['watch_closer', 'improve_offer', 'review_stock'],
        'rating' => ['watch_closer', 'improve_offer', 'answer_reviews'],
        'feature_new' => ['watch_closer', 'differentiate', 'improve_offer'],
        'limits' => ['watch_closer', 'differentiate', 'improve_offer', 'reassess_position'],
        'expansion' => ['watch_closer', 'differentiate', 'reassess_position'],
        'place' => ['watch_closer', 'differentiate', 'reassess_position'],
        'price' => ['watch_closer', 'differentiate', 'improve_offer', 'experiment', 'reassess_position'],
        'price_run' => ['watch_closer', 'improve_offer', 'review_stock', 'reassess_position'],
        'campaigns' => ['watch_closer', 'differentiate', 'improve_offer', 'review_stock'],
        'season' => ['watch_closer', 'improve_offer', 'review_stock', 'experiment'],
        'new_range' => ['watch_closer', 'differentiate', 'reassess_position'],
        'position' => ['watch_closer', 'differentiate', 'reassess_position'],
    ];

    /** Answers that only something we sell from a shelf has. */
    private const OF_ARTICLES = ['review_stock'];

    /** Answers that need an offer of ours beside theirs. */
    private const OF_AN_OFFER = ['improve_offer', 'experiment', 'review_stock'];

    /** @return list<array{key: string, title: Said, what: Said, downside: Said, success: Said, metric: ?string}> */
    public static function to(StrategyRivalChange|StrategyRivalOutlook $about, bool $isBesideOurs, bool $isArticle): array
    {
        $kind = $about instanceof StrategyRivalChange ? $about->kind : $about->subject;
        $isSure = ! ($about instanceof StrategyRivalChange ? $about->nature === StrategyRivalChange::ANOMALY : in_array($about->kind, [StrategyRivalOutlook::ANOMALY, StrategyRivalOutlook::TO_WATCH], true));
        // What was seen once, or is not known enough, is watched and not answered.
        $fits = $isSure ? self::FITS[$kind] ?? ['watch_closer', 'differentiate'] : ['watch_closer'];
        $fits = array_filter($fits, static fn (string $one): bool => ($isBesideOurs || ! in_array($one, self::OF_AN_OFFER, true)) && ($isArticle || ! in_array($one, self::OF_ARTICLES, true)));

        return array_map(static fn (string $one): array => [
            'key' => $one, 'title' => Said::of("strategy_rivals.responses.{$one}.title"), 'what' => Said::of("strategy_rivals.responses.{$one}.what"),
            'downside' => Said::of("strategy_rivals.responses.{$one}.downside"), 'success' => Said::of("strategy_rivals.responses.{$one}.success"), 'metric' => self::metricOf($one, $isArticle, $isBesideOurs),
        ], [self::DO_NOTHING, ...array_values($fits)]);
    }

    private static function metricOf(string $response, bool $isArticle, bool $isBesideOurs): ?string
    {
        return match (true) {
            ! $isBesideOurs, $response === 'answer_reviews' => null,
            ! $isArticle => 'recurring_revenue',
            $response === 'review_stock' => 'qty_ordered',
            $response === 'reassess_position', $response === 'experiment' => 'gross_profit',
            default => 'revenue',
        };
    }
}
