<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Presence\Channels\ChannelState;
use App\Domain\Strategy\Presence\PresenceLinks;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Domain\Strategy\Presence\Sites\SiteState;
use App\Domain\Strategy\Presence\Written;
use App\Domain\Strategy\Said;
use App\Models\StrategyChannelImport;
use App\Models\StrategyFeedbackSum;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use App\Models\StrategySocialPost;

/** One shape for each thing of the public presence, wherever it is told. */
final class PresenceAnswer
{
    /** @return array<string, mixed> */
    public static function place(StrategyPresencePlace $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => ['value' => $one->kind, 'label' => Said::of('strategy_presence.places.'.$one->kind)], 'address' => $one->address, 'host' => $one->host, 'name' => $one->name, 'name_ar' => $one->name_ar,
            'brand' => $one->brand_key, 'country' => $one->country, 'language' => $one->language, 'said_in' => $one->said_in, 'is_followed' => $one->is_followed,
            'state' => $one->state, 'why' => $one->reason === null ? null : Said::of('strategy_fetch.why.'.$one->reason), 'tried_at' => $one->tried_at?->toIso8601String(), 'read_at' => $one->read_at?->toIso8601String(),
            'walked_at' => $one->walked_at?->toIso8601String(), 'certificate_until' => $one->certificate_until?->toDateString(), 'withholds' => $one->needs,
        ];
    }

    /** @return array<string, mixed> */
    public static function page(StrategySiteCheck $one): array
    {
        $build = $one->found['build'] ?? [];

        return [
            'id' => (int) $one->id, 'kind' => ['value' => $one->kind, 'label' => Said::of('strategy_presence.pages.'.$one->kind)], 'address' => $one->address, 'title' => $one->found['title'] ?? null,
            'state' => $one->state, 'is_down' => SiteState::isDown($one), 'why' => $one->reason === null ? null : Said::of('strategy_fetch.why.'.$one->reason), 'status' => $one->status,
            'redirects' => $one->hops, 'led_to' => $one->led_to, 'milliseconds' => $one->milliseconds, 'bytes' => $one->bytes, 'checked_at' => $one->checked_at->toIso8601String(),
            'language' => $one->found['language'] ?? null, 'build' => $build === [] ? null : $build, 'products' => array_map(self::article(...), $one->found['products'] ?? []),
        ];
    }

    /** @param  array<string, mixed>  $one @return array<string, mixed> an article as a page shows it */
    private static function article(array $one): array
    {
        foreach (['price', 'list_price'] as $which) {
            if (($one[$which]['amount'] ?? null) !== null && ($one[$which]['currency'] ?? null) !== null) {
                $one[$which]['amount'] = Written::amount($one[$which]['amount'], $one[$which]['currency']);
            }
        }

        return array_diff_key($one, ['seen' => 1]);
    }

    /** @return array<string, mixed> */
    public static function finding(StrategyPresenceFinding $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'severity' => $one->severity, 'nature' => ['value' => $one->nature, 'label' => Said::of('strategy_presence.natures.'.$one->nature)], 'said' => Said::fromKept($one->said),
            'confidence' => Confidence::fromKept($one->confidence), 'address' => $one->address, 'offer' => $one->offer_key, 'country' => $one->country, 'place' => ['id' => (int) $one->strategy_presence_place_id, 'host' => $one->place?->host],
            'asks_the_law' => $one->asks_the_law, 'law_link' => $one->law_link, 'state' => ['value' => $one->state, 'label' => Said::of('strategy_presence.finding_states.'.$one->state)], 'first_seen_on' => $one->first_seen_on->toDateString(), 'last_seen_on' => $one->last_seen_on->toDateString(),
            'cleared_on' => $one->cleared_on?->toDateString(), 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(), 'because' => $one->because, 'answered_before' => FormerAnswers::of($one, 'strategy_presence.finding_states'), 'link' => PresenceLinks::finding((int) $one->strategy_presence_place_id, (int) $one->id),
        ];
    }

    /** @return array<string, mixed> */
    public static function channel(StrategyPresencePlace $one, ?array $rhythm): array
    {
        return [...self::place($one), 'why_not_read' => ChannelState::whyUnread($one), 'rhythm' => $rhythm];
    }

    /**
     * @param  array<string, array{value: string, seen_on: string, origin: string, currency: string|null}>  $figures  by their name, the newest of each
     * @return array<string, mixed>
     */
    public static function post(StrategySocialPost $one, array $figures): array
    {
        return [
            'id' => (int) $one->id, 'address' => $one->address, 'title' => $one->title, 'format' => ['value' => $one->format, 'label' => Said::of('strategy_presence.formats.'.$one->format)], 'language' => $one->language,
            'topics' => array_map(static fn (string $topic): array => ['value' => $topic, 'label' => Said::of('strategy_presence.topics.'.$topic)], $one->topics), 'offers' => $one->offer_keys, 'published_on' => $one->published_on?->toDateString(),
            // One that is not in the list was not shown. It is no nought.
            'figures' => $figures === [] ? new \stdClass : array_map(self::written(...), $figures),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $totals
     * @return array<string, mixed>
     */
    public static function import(StrategyChannelImport $one, array $totals = []): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'file_name' => $one->file_name, 'is_file_kept' => $one->attachment_id !== null, 'taken_from' => $one->taken_from, 'days_from' => $one->days_from?->toDateString(), 'days_to' => $one->days_to?->toDateString(),
            'rows' => $one->rows, 'taken' => $one->taken, 'left_out' => $one->left_out, 'problems' => array_map(static fn (array $row): array => ['line' => $row['line'], 'column' => $row['column'], 'said' => Said::of('strategy_presence.row_problems.'.$row['code'])], $one->problems),
            'brought_by' => $one->broughtBy?->name, 'brought_at' => $one->created_at->toIso8601String(),
            'totals' => array_map(static fn (array $row): array => ['label' => Said::of('strategy_presence.metrics.'.$row['metric']), ...self::written($row)], $totals),
        ];
    }

    /** An amount with the places of its currency, and a count without any. @param  array<string, mixed>  $row @return array<string, mixed> */
    private static function written(array $row): array
    {
        return [...$row, 'value' => $row['currency'] === null ? Written::plain((string) $row['value']) : Written::amount((string) $row['value'], $row['currency'])];
    }

    /** @return array<string, mixed> */
    public static function feedback(StrategyFeedbackSum $one): array
    {
        $share = static fn (int $some): array => ['count' => $some, 'percent' => Written::share($some, $one->sample)];

        return [
            'export_id' => (int) $one->strategy_channel_import_id, 'language' => ['value' => $one->language, 'label' => Said::of('strategy_presence.languages.'.$one->language)], 'sample' => $one->sample, 'with_rating' => $one->with_rating, 'rating' => $one->rating === null ? null : Written::plain((string) $one->rating), 'rating_of' => '5',
            'tone' => array_map(static fn (string $tone, int $count): array => ['value' => $tone, 'label' => Said::of('strategy_presence.tones.'.$tone), ...$share($count)], array_keys($one->tone), array_values($one->tone)),
            'themes' => array_map(static fn (string $theme, array $row): array => ['value' => $theme, 'label' => Said::of('strategy_presence.themes.'.$theme), ...$share($row['count']), 'bad' => $row['bad']], array_keys($one->themes), array_values($one->themes)),
            'confidence' => Confidence::fromKept($one->confidence), 'days_from' => $one->days_from?->toDateString(), 'days_to' => $one->days_to?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function mention(StrategyMention $one): array
    {
        return [
            'id' => (int) $one->id, 'address' => $one->address, 'host' => $one->host, 'title' => $one->title, 'kind' => ['value' => $one->kind, 'label' => Said::of('strategy_presence.mention_kinds.'.$one->kind)],
            'nature' => ['value' => $one->nature, 'label' => Said::of('strategy_presence.natures.'.$one->nature)], 'issue' => $one->issue === null ? null : ['value' => $one->issue, 'label' => Said::of('strategy_presence.issues.'.$one->issue)],
            'strength' => ['value' => $one->strength, 'label' => Said::of('strategy_presence.strengths.'.$one->strength)], 'signs' => Said::allFromKept($one->signs), 'next_step' => Mentions::nextStep($one),
            'names' => $one->named, 'concerns' => array_map(static fn (string $theme): array => ['value' => $theme, 'label' => Said::of('strategy_presence.themes.'.$theme)], $one->concerns),
            'rating' => $one->rating === null ? null : ['value' => Written::plain((string) $one->rating), 'of' => $one->rating_of === null ? null : Written::plain((string) $one->rating_of), 'count' => $one->rating_count],
            'price' => $one->price === null ? null : ['amount' => Written::amount((string) $one->price, $one->price_currency), 'currency' => $one->price_currency], 'country' => $one->country, 'language' => $one->language,
            'published_on' => $one->published_on?->toDateString(), 'first_seen_on' => $one->first_seen_on->toDateString(), 'last_seen_on' => $one->last_seen_on->toDateString(), 'found_by' => $one->found_by, 'added_by' => $one->addedBy?->name,
            'party' => $one->party === null ? null : ['id' => (int) $one->party->id, 'name' => $one->party->name, 'name_ar' => $one->party->name_ar, 'state' => $one->party->state],
            'state' => ['value' => $one->state, 'label' => Said::of('strategy_presence.mention_states.'.$one->state)], 'asks_the_law' => Mentions::asksTheLaw($one), 'law_link' => $one->law_link, 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(), 'because' => $one->because, 'answered_before' => FormerAnswers::of($one, 'strategy_presence.mention_states'),
        ];
    }

    /** @return array<string, mixed> */
    public static function advice(StrategyPresenceAdvice $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'area' => $one->area, 'priority' => $one->priority, 'said' => Said::fromKept($one->said), 'why' => Said::allFromKept($one->why),
            'supposed_effect' => Said::fromKept($one->supposed), 'effort' => ['value' => $one->effort, 'label' => Said::of('strategy_presence.efforts.'.$one->effort)], 'how_to_measure' => Said::fromKept($one->measure), 'steps' => Said::allFromKept($one->steps),
            'confidence' => Confidence::fromKept($one->confidence), 'place' => $one->place === null ? null : ['id' => (int) $one->place->id, 'kind' => $one->place->kind, 'host' => $one->place->host], 'offers' => $one->offer_keys, 'finding_ids' => $one->finding_ids,
            'mention_id' => $one->strategy_mention_id === null ? null : (int) $one->strategy_mention_id, 'asks_the_law' => $one->asks_the_law, 'law_link' => $one->law_link,
            'draft' => $one->draft === null ? null : ['text' => $one->draft, 'language' => $one->draft_language, 'by' => ['value' => $one->draft_by, 'label' => Said::of('strategy_presence.draft_by.'.$one->draft_by)], 'person' => $one->draftedBy?->name, 'is_published' => false],
            'state' => ['value' => $one->state, 'label' => Said::of('strategy_presence.advice_states.'.$one->state)], 'worked_on' => $one->worked_on->toDateString(), 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(), 'because' => $one->because, 'answered_before' => FormerAnswers::of($one, 'strategy_presence.advice_states'),
        ];
    }
}
