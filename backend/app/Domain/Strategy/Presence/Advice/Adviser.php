<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Advice;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Presence\Channels\ChannelState;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Domain\Strategy\Presence\Sites\SiteWords;
use App\Domain\Strategy\Presence\Written;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\StrategyChannelFigure;
use App\Models\StrategyFeedbackSum;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceAdvice as Advice;
use App\Models\StrategyPresenceFinding as Finding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What people could do, put together from what was found: what to do first, what it may change, how much work
 * it is and how to see whether it helped.
 *
 * What it may change is a supposition with a direction and never a number, because nobody measured it. A draft
 * is a beginning for somebody who writes. Nothing leaves the platform from here.
 */
final readonly class Adviser
{
    /** Which advice answers which finding, how much work it is, and whether the compliance center is asked first. */
    private const FOR_A_SITE = [
        'keep_the_site_open' => [['site_does_not_answer', 'certificate_not_accepted', 'certificate_ends'], 'small', false],
        'say_one_price' => [['price_differs', 'price_is_out_of_date'], 'small', false],
        'repair_pages' => [['page_is_gone', 'page_fails', 'leads_to_another_site'], 'small', false],
        'let_search_in' => [['kept_from_search', 'names_another_site'], 'small', false],
        'fit_phones' => [['pages_not_for_phones'], 'large', false],
        'say_the_right_language' => [['says_another_language', 'not_in_its_language', 'no_arabic_seen'], 'medium', false],
        'ask_about_claims' => [['claim_for_the_law', 'claims_a_role_the_profile_has_not'], 'small', true],
        'show_the_rules' => [['rule_not_seen'], 'medium', true],
        'ease_buying' => [['no_way_to_buy_seen', 'price_behind_login', 'price_on_request', 'account_needed'], 'medium', false],
        'add_product_data' => [['no_product_data'], 'medium', false],
        'describe_pages' => [['pages_without_description', 'pages_share_a_title'], 'medium', false],
        'open_to_everybody' => [['images_without_words', 'fields_without_label', 'pages_without_language', 'pages_without_heading'], 'medium', false],
        'make_pages_light' => [['pages_come_slowly'], 'large', false],
        'say_what_sets_apart' => [['says_nothing_of_what_sets_it_apart'], 'small', false],
        'check_the_range' => [['article_not_seen', 'shown_as_sold_out'], 'small', false],
    ];

    private const PRIORITY = [Severity::CRITICAL => 1, Severity::HIGH => 1, Severity::MEDIUM => 2, Severity::LOW => 3];

    /** After so many days something that was done and is still seen is proposed again. */
    private const SEEN_AGAIN_AFTER = 14;

    private const SILENT_DAYS = 60;

    private const MOST_OFFERS = 5;

    /** So many posts with a figure before a day of the week is even supposed to be better. */
    private const ENOUGH_FOR_A_DAY = 12;

    public function __construct(private ChannelState $channels, private EntityClock $clock) {}

    /** @return int how many are new */
    public function advise(Knowledge $who): int
    {
        $places = PresencePlaces::ours()->whateverItNeeds()->get()->keyBy('id');
        $all = [...$this->forSites($who, $places), ...$this->forContent($who, $places), ...$this->forTheName($who)];
        $today = $this->clock->today($who->company)->toDateString();
        [$seen, $new] = [[], 0];

        foreach ($all as $one) {
            $digest = hash('sha256', implode("\n", [$one['kind'], $one['strategy_presence_place_id'] ?? '', $one['strategy_mention_id'] ?? '', $one['subject'] ?? '']));
            unset($one['subject']);
            // What is said of a place is read by whoever may read that place.
            $one['needs'] = array_values(array_unique([...$one['needs'], ...$places[$one['strategy_presence_place_id'] ?? 0]->needs ?? []]));
            $draft = array_intersect_key($one, ['draft' => 1, 'draft_language' => 1, 'draft_by' => 1]);
            $row = [...array_diff_key($one, $draft), 'worked_on' => $today, 'profile_version_id' => $who->versionId];
            $kept = Advice::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'digest' => $digest], [...$row, ...$draft, 'state' => Advice::PROPOSED]);

            if ($kept->wasRecentlyCreated) {
                $new++;
            } else {
                $isBack = $kept->state === Advice::PAST || ($kept->state === Advice::DONE && $kept->decided_at?->isBefore(now()->subDays(self::SEEN_AGAIN_AFTER)) === true);
                // Its reasons are those of today. The words somebody works from stay as they are, and so does the mark for the law on them.
                $isTaken = $kept->state === Advice::TAKEN;
                $stays = $isTaken || $kept->draft_by !== 'pattern' ? $kept->draft : null;
                $row['asks_the_law'] = $row['asks_the_law'] || ($isTaken && $kept->asks_the_law) || ($stays !== null && SiteWords::claims($stays) !== []);
                $kept->update([...$row, ...$isBack ? ['state' => Advice::PROPOSED, 'because' => null, 'decided_by' => null, 'decided_at' => null] : [], ...$stays === null ? $draft : []]);
                $new += $isBack ? 1 : 0;
            }

            $seen[] = $kept->id;
        }

        // What nobody took up and is not so any more is past. What somebody decided stays with them.
        Advice::query()->whateverItNeeds()->where('state', Advice::PROPOSED)->whereNotIn('id', $seen)->update(['state' => Advice::PAST]);

        return $new;
    }

    /**
     * @param  Collection<int, StrategyPresencePlace>  $places
     * @return list<array<string, mixed>>
     */
    private function forSites(Knowledge $who, Collection $places): array
    {
        $open = Finding::query()->whateverItNeeds()->where('state', Finding::OPEN)->whereIn('strategy_presence_place_id', $places->keys())->orderBy('id')->get();
        $ours = OurSide::of($who);
        $all = [];

        foreach ($open->groupBy('strategy_presence_place_id') as $placeId => $its) {
            $place = $places[$placeId];

            foreach (self::FOR_A_SITE as $kind => [$answers, $effort, $asksTheLaw]) {
                $found = $its->whereIn('kind', $answers)->sortBy(static fn (Finding $one): int => (int) array_search($one->severity, Severity::ALL, true))->values();

                if ($found->isEmpty()) {
                    continue;
                }

                $offers = $found->pluck('offer_key')->filter()->unique()->values()->all();
                $draft = in_array($kind, ['describe_pages', 'say_what_sets_apart'], true) ? $this->draftOf($kind, $who, $ours, $offers === [] ? array_slice(self::openTo($ours), 0, 1) : $offers, $place->language) : [];
                $all[] = self::advice($kind, 'site', self::PRIORITY[$found->first()->severity], $effort, ['site' => $place->host, 'count' => $found->count()], [
                    'strategy_presence_place_id' => $place->id, 'finding_ids' => $found->modelKeys(), 'offer_keys' => $offers, 'asks_the_law' => $asksTheLaw,
                    'why' => $found->take(6)->pluck('said')->all(), 'confidence' => $found->sortByDesc(static fn (Finding $one): int => (int) array_search($one->confidence['level'], Confidence::ALL, true))->first()->confidence,
                    ...$draft, 'needs' => array_values(array_unique([...$found->flatMap(static fn (Finding $one): array => $one->needs)->all(), ...$draft['needs'] ?? []])),
                ]);
            }
        }

        return $all;
    }

    /**
     * @param  Collection<int, StrategyPresencePlace>  $places
     * @return list<array<string, mixed>>
     */
    private function forContent(Knowledge $who, Collection $places): array
    {
        $ours = OurSide::of($who);
        $today = $this->clock->today($who->company);
        $all = [];
        $channels = $places->whereIn('kind', StrategyPresencePlace::CHANNELS)->filter(static fn (StrategyPresencePlace $one): bool => ChannelState::whyUnread($one) === null);
        $posts = $this->channels->postsOf($channels->modelKeys());
        $known = $this->channels->knownOf($channels->modelKeys());
        $needs = array_values(array_unique($channels->flatMap(static fn (StrategyPresencePlace $one): array => $one->needs)->all()));
        $tone = array_find($who->positioning(), static fn (Statement $one): bool => $one->saysSomething() && $one->needs === [] && is_array($one->value) && is_string($one->value['text'] ?? null));
        $steps = $tone === null ? [] : [Said::of('strategy_presence.advice.in_the_tone', ['text' => mb_substr($tone->value['text'], 0, 200)])];

        foreach ($channels as $channel) {
            $rhythm = $this->channels->rhythm($who, $channel);

            if ($rhythm !== null && $rhythm['weeks'] >= 4 && 2 * $rhythm['weeks_with_a_post'] <= $rhythm['weeks']) {
                $all[] = self::advice('publish_steadily', 'content', 2, 'medium', ['channel' => $channel->host, 'some' => $rhythm['weeks_with_a_post'], 'of' => $rhythm['weeks']], ['strategy_presence_place_id' => $channel->id, 'why' => [$rhythm['said']->toKept()]], $steps);
            }

            $day = $this->betterDay($channel, $posts);

            if ($day !== null) {
                $all[] = self::advice('try_a_day', 'content', 3, 'small', ['channel' => $channel->host, 'day' => Said::of('strategy_presence.weekdays.'.$day['day']), 'count' => $day['of']], [
                    'strategy_presence_place_id' => $channel->id, 'confidence' => Confidence::of(Confidence::LOW, Said::of('strategy_presence.sure.one_of_many_reasons', ['count' => $day['of']]))->toKept(),
                ]);
            }
        }

        if ($known->isNotEmpty()) {
            // Of the days before the oldest post a channel shows nothing is known, so nothing is said of them.
            $since = max($today->subDays(self::SILENT_DAYS)->toDateString(), $known->groupBy('strategy_presence_place_id')->map(static fn (Collection $its): string => $its->last()->published_on->toDateString())->max());
            $days = (int) CarbonImmutable::parse($since)->diffInDays(CarbonImmutable::parse($today->toDateString()));
            $shown = $known->filter(static fn (StrategySocialPost $one): bool => $one->published_on->toDateString() >= $since)->flatMap(static fn (StrategySocialPost $one): array => $one->offer_keys)->unique()->all();
            $silent = array_slice(array_diff(self::openTo($ours), $shown), 0, self::MOST_OFFERS);

            if ($silent !== []) {
                $all[] = self::advice('show_offers', 'content', 2, 'medium', ['count' => count($silent), 'days' => $days, 'first' => self::called($ours->offers[$silent[0]])], [
                    'needs' => $needs, 'offer_keys' => $silent, 'why' => array_map(static fn (string $one): array => Said::of('strategy_presence.advice.not_shown_lately', ['what' => self::called($ours->offers[$one])])->toKept(), $silent),
                    ...$this->draftOf('show_offers', $who, $ours, [$silent[0]], null),
                ], $steps);
            }

            foreach ($this->channels->topicsOnlyOfPeers($who) as $topic) {
                $all[] = self::advice('cover_a_topic', 'content', 3, 'medium', ['topic' => Said::of('strategy_presence.topics.'.$topic)], ['subject' => $topic, 'needs' => $needs], $steps);
            }

            $goal = array_find($who->goals(), static fn (Statement $one): bool => $one->saysSomething() && $one->needs === [] && is_array($one->value) && ($one->name('en') ?? $one->name('ar') ?? $one->value['text'] ?? null) !== null);

            if ($goal !== null) {
                $name = ['en' => (string) ($goal->name('en') ?? $goal->value['text'] ?? $goal->name('ar')), 'ar' => (string) ($goal->name('ar') ?? $goal->value['text'] ?? $goal->name('en'))];
                $all[] = self::advice('campaign_for_a_goal', 'content', 3, 'large', ['goal' => $name], ['subject' => $goal->key, 'offer_keys' => array_slice($silent, 0, 3)], $steps);
            }
        }

        return [...$all, ...$this->forWhatPeopleWrite($who, $ours, $places)];
    }

    /**
     * @param  Collection<int, StrategyPresencePlace>  $places
     * @return list<array<string, mixed>>
     */
    private function forWhatPeopleWrite(Knowledge $who, OurSide $ours, Collection $places): array
    {
        $themes = [];

        foreach (StrategyFeedbackSum::query()->whateverItNeeds()->whereIn('strategy_presence_place_id', $places->keys())->orderByDesc('strategy_channel_import_id')->get()->groupBy('strategy_presence_place_id') as $same) {
            foreach ($same->where('strategy_channel_import_id', $same->first()->strategy_channel_import_id) as $sum) {
                foreach ($sum->themes as $theme => $one) {
                    $themes[$theme] = ['count' => ($themes[$theme]['count'] ?? 0) + $one['count'], 'bad' => ($themes[$theme]['bad'] ?? 0) + $one['bad'], 'sure' => $sum->confidence, 'needs' => array_values(array_unique([...$themes[$theme]['needs'] ?? [], ...$sum->needs]))];
                }
            }
        }

        $all = [];

        foreach ($themes as $theme => $one) {
            $says = ['theme' => Said::of('strategy_presence.themes.'.$theme), 'count' => $one['count'], 'bad' => $one['bad']];

            if ($one['bad'] >= 3) {
                $all[] = self::advice('answer_a_concern', 'reputation', $theme === 'effect' || $theme === 'genuine' ? 1 : 2, 'small', $says, [
                    'subject' => $theme, 'needs' => $one['needs'], 'confidence' => $one['sure'], 'asks_the_law' => $theme === 'effect' || $theme === 'genuine', ...$this->draftOf('answer_a_concern', $who, $ours, [], null, $theme),
                ]);
            } elseif ($one['count'] >= 5 && in_array($theme, ['how_to_use', 'delivery', 'returns', 'availability'], true)) {
                $all[] = self::advice('answer_questions_once', 'content', 2, 'small', $says, ['subject' => $theme, 'needs' => $one['needs'], 'confidence' => $one['sure']]);
            }
        }

        return $all;
    }

    /** @return list<array<string, mixed>> */
    private function forTheName(Knowledge $who): array
    {
        return StrategyMention::query()->whateverItNeeds()->where('state', StrategyMention::OPEN)->whereNotNull('issue')->orderBy('id')->limit(50)->get()
            ->map(static fn (StrategyMention $one): array => self::advice('look_into_a_mention', 'reputation', $one->strength === 'strong' ? 1 : 2, 'small', ['where' => $one->host, 'issue' => Said::of('strategy_presence.issues.'.$one->issue)], [
                'strategy_mention_id' => $one->id, 'why' => $one->signs, 'asks_the_law' => Mentions::asksTheLaw($one), 'needs' => $one->needs,
                'confidence' => Confidence::of(['strong' => Confidence::MEDIUM][$one->strength] ?? Confidence::LOW, Said::of('strategy_presence.strengths.'.$one->strength))->toKept(),
            ]))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>  $row
     * @param  list<Said>  $steps  beside the ones that belong to the advice
     * @return array<string, mixed>
     */
    private static function advice(string $kind, string $area, int $priority, string $effort, array $with, array $row, array $steps = []): array
    {
        $of = 'strategy_presence.advice.'.$kind;

        return [
            'kind' => $kind, 'area' => $area, 'priority' => $priority, 'effort' => $effort, 'said' => Said::of($of.'.said', $with)->toKept(), 'supposed' => Said::of($of.'.supposed')->toKept(), 'measure' => Said::of($of.'.measure')->toKept(),
            'steps' => Said::allToKept([Said::of($of.'.step_1'), Said::of($of.'.step_2'), ...$steps]), 'why' => [], 'finding_ids' => [], 'offer_keys' => [], 'asks_the_law' => false, 'needs' => [],
            'confidence' => Confidence::of(Confidence::LOW, Said::of('strategy_presence.sure.a_supposition'))->toKept(), ...$row,
        ];
    }

    /**
     * A beginning for whoever writes, from what the profile says and nothing else. One in which a word stands that
     * the compliance center has to look at is marked for it.
     *
     * @param  list<string>  $offers
     * @return array<string, mixed>
     */
    private function draftOf(string $kind, Knowledge $who, OurSide $ours, array $offers, ?string $language, ?string $theme = null): array
    {
        $language = $language !== null && ! str_starts_with($language, 'ar') ? 'en' : 'ar';
        $offer = $offers === [] ? null : $ours->offers[$offers[0]] ?? null;

        if ($offer === null && $theme === null) {
            return [];
        }

        $company = $language === 'ar' ? ($who->company->name_ar ?? $who->company->name) : $who->company->name;
        $features = $offer === null ? [] : array_slice($offer['features'], 0, 3);
        $text = Said::of('strategy_presence.drafts.'.$kind.($offer !== null && $features === [] ? '_plain' : ''), array_filter([
            'what' => $offer === null ? null : self::called($offer), 'features' => implode($language === 'ar' ? '، ' : ', ', $features), 'who' => $company, 'theme' => $theme === null ? null : Said::of('strategy_presence.themes.'.$theme),
        ]))->in($language);

        return ['draft' => $text, 'draft_language' => $language, 'draft_by' => 'pattern', ...$offer === null || $offer['needs'] === [] ? [] : ['needs' => $offer['needs']], ...SiteWords::claims($text) === [] ? [] : ['asks_the_law' => true]];
    }

    /**
     * The day of the week on which posts were seen most, where there are enough of them to suppose anything.
     *
     * @param  Collection<int, StrategySocialPost>  $posts
     * @return array{day: int, of: int}|null
     */
    private function betterDay(StrategyPresencePlace $channel, Collection $posts): ?array
    {
        $its = $posts->where('strategy_presence_place_id', $channel->id)->keyBy('id');
        $views = StrategyChannelFigure::query()->whateverItNeeds()->whereIn('strategy_social_post_id', $its->keys())->where('metric', 'views')->orderByDesc('seen_on')->orderByDesc('id')->get()->unique('strategy_social_post_id');

        if ($views->count() < self::ENOUGH_FOR_A_DAY) {
            return null;
        }

        $all = (int) Written::middle($views->map(static fn (StrategyChannelFigure $one): int => (int) $one->value)->values()->all());
        $best = $views->groupBy(static fn (StrategyChannelFigure $one): int => $its[$one->strategy_social_post_id]->published_on->dayOfWeekIso)
            ->filter(static fn (Collection $same): bool => $same->count() >= 3)
            ->map(static fn (Collection $same): int => (int) Written::middle($same->map(static fn (StrategyChannelFigure $one): int => (int) $one->value)->values()->all()))->sortDesc();

        // Half as many again as the middle of all days, or it is told by nothing.
        return $best->isEmpty() || 2 * $best->first() < 3 * $all ? null : ['day' => (int) $best->keys()->first(), 'of' => $views->count()];
    }

    /** @return list<string> the articles of which everybody who may be here may read */
    private static function openTo(OurSide $ours): array
    {
        return array_keys(array_filter($ours->offers, static fn (array $one): bool => $one['needs'] === []));
    }

    /** @param  array<string, mixed>  $offer @return array{en: string, ar: string} */
    private static function called(array $offer): array
    {
        return ['en' => $offer['name'], 'ar' => $offer['name_ar'] ?? $offer['name']];
    }
}
