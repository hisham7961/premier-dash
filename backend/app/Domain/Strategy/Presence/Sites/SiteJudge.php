<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Sites;

use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Observation;
use App\Domain\Research\PageRead;
use App\Domain\Research\Why;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Presence\FindingDraft;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\Written;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\StrategyPresenceFinding as Finding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What stands out on a site of ours after one walk through it: by itself, and held against the profile.
 *
 * What was not read says nothing. That an article or a rule is missing is therefore only asked, and only
 * where everything the site shows was read; that a price differs is a fact of two numbers and two days.
 */
final readonly class SiteJudge
{
    private const CERTIFICATE_DAYS = 14;

    /** In milliseconds, over the middle of at least so many pages. */
    private const SLOW = 4_000;

    private const ENOUGH_TIMED = 3;

    /** Of a hundred pages or pictures, from how many on it is told. */
    private const A_PART_OF = 20;

    /**
     * @param  Collection<int, StrategySiteCheck>  $checks  of the walk
     * @param  Collection<int, StrategySiteCheck>  $before  earlier looks at the first page, the newest first
     * @return list<FindingDraft>
     */
    public function judge(Knowledge $who, StrategyPresencePlace $place, Collection $checks, Collection $before): array
    {
        $ours = OurSide::of($who);
        $read = $checks->filter(static fn (StrategySiteCheck $one): bool => $one->found !== []);
        $products = $read->where('kind', PageKinds::PRODUCT);

        return array_values(array_filter([
            ...$this->whetherItAnswers($place, $checks, $before),
            ...$this->prices($ours, $place, $products),
            ...$this->articles($ours, $place, $products),
            ...$this->languages($ours, $place, $read),
            ...$this->rules($place, $read),
            ...$this->howItIsMade($read, $products),
            ...$this->words($who, $ours, $read),
            ...$this->wayToBuy($place, $read, $products),
        ]));
    }

    /** What a look at the first page alone can say. */
    public const AT_THE_DOOR = ['site_does_not_answer', 'certificate_not_accepted', 'certificate_ends', 'leads_to_another_site'];

    /** Which of these a look at the first page can tell, seen or not seen. @return list<string> */
    public static function toldAtTheDoor(StrategySiteCheck $home): array
    {
        return match (true) {
            // The day on which a certificate ends does not wait for a visit.
            SiteState::isNotKnown($home) => ['certificate_ends'],
            // A site that never came as far as its certificate says nothing about it.
            SiteState::isDown($home) && ! in_array($home->reason, [Why::CERTIFICATE, Why::SERVER_ERROR, Why::NOT_FOUND, Why::TAKEN_DOWN], true) => ['site_does_not_answer', 'certificate_ends'],
            $home->research_version_id === null => ['site_does_not_answer', 'certificate_not_accepted', 'certificate_ends'],
            default => self::AT_THE_DOOR,
        };
    }

    /**
     * Which articles of ours and which rules stand on some page of a walk. Whatever was not read, these are there.
     *
     * @param  Collection<int, StrategySiteCheck>  $checks
     * @return list<string>
     */
    public function seenIn(Knowledge $who, Collection $checks): array
    {
        $ours = OurSide::of($who);
        $read = $checks->filter(static fn (StrategySiteCheck $one): bool => $one->found !== []);

        return [...$read->flatMap(static fn (StrategySiteCheck $one): array => array_filter(array_map($ours->offerOf(...), $one->found['products'] ?? [])))->unique()->values()->all(), ...self::rulesIn($read)];
    }

    /**
     * @param  Collection<int, StrategySiteCheck>  $checks
     * @param  Collection<int, StrategySiteCheck>  $before
     * @return list<FindingDraft>
     */
    public function whetherItAnswers(StrategyPresencePlace $place, Collection $checks, Collection $before): array
    {
        $home = $checks->firstWhere('kind', PageKinds::HOME);
        $all = [];

        if ($home !== null && SiteState::isDown($home)) {
            $isAgain = $before->isNotEmpty() && SiteState::isDown($before->first());
            $all[] = $this->draft('site_does_not_answer', $isAgain ? Severity::CRITICAL : Severity::HIGH, Finding::FACT, ['why' => Said::of('strategy_fetch.why.'.$home->reason), 'time' => $home->checked_at->utc()->format('Y-m-d H:i')], check: $home);
        }

        if ($home !== null && $home->reason === Why::CERTIFICATE) {
            $all[] = $this->draft('certificate_not_accepted', Severity::CRITICAL, Finding::FACT, [], check: $home);
        } elseif ($place->certificate_until !== null) {
            $days = (int) floor(CarbonImmutable::now()->diffInDays($place->certificate_until, false));
            $days < self::CERTIFICATE_DAYS && $all[] = $this->draft('certificate_ends', $days < 3 ? Severity::CRITICAL : Severity::HIGH, Finding::FACT, ['on' => $place->certificate_until->toDateString()], check: $home, about: $place->certificate_until->toDateString());
        }

        if ($home?->led_to !== null && parse_url($home->led_to, PHP_URL_HOST) !== parse_url($home->address, PHP_URL_HOST) && preg_replace('/^www\./', '', (string) parse_url($home->led_to, PHP_URL_HOST)) !== $place->host) {
            $all[] = $this->draft('leads_to_another_site', Severity::MEDIUM, Finding::QUESTION, ['where' => (string) parse_url($home->led_to, PHP_URL_HOST)], check: $home, about: (string) parse_url($home->led_to, PHP_URL_HOST));
        }

        foreach ($checks as $one) {
            if ($one->kind === PageKinds::HOME) {
                continue;
            }

            if ($one->state === PageRead::GONE) {
                $all[] = $this->draft('page_is_gone', $one->kind === PageKinds::PRODUCT || $one->kind === PageKinds::POLICY ? Severity::MEDIUM : Severity::LOW, Finding::FACT, ['address' => self::short($one->address)], check: $one);
            } elseif (SiteState::isDown($one)) {
                $all[] = $this->draft('page_fails', Severity::MEDIUM, Finding::FACT, ['address' => self::short($one->address), 'why' => Said::of('strategy_fetch.why.'.$one->reason)], check: $one);
            }
        }

        $timed = $checks->pluck('milliseconds')->filter()->map(intval(...))->values()->all();
        $middle = count($timed) < self::ENOUGH_TIMED ? null : Written::middle($timed);

        if ($middle !== null && $middle > self::SLOW) {
            $all[] = $this->draft('pages_come_slowly', Severity::MEDIUM, Finding::POSSIBLE_ISSUE, ['seconds' => Written::plain(bcdiv((string) $middle, '1000', 3), 1), 'count' => count($timed)], Confidence::LOW, 'one_reader');
        }

        return $all;
    }

    /** @return list<FindingDraft|null> */
    private function prices(OurSide $ours, StrategyPresencePlace $place, Collection $products): array
    {
        $all = [];

        foreach ($products as $check) {
            foreach ($check->found['products'] ?? [] as $product) {
                $price = $product['price'] ?? null;
                $key = $ours->offerOf($product);

                if ($price === null || $price['amount'] === null || $price['currency'] === null) {
                    continue;
                }

                $seen = array_values(array_intersect_key($product['seen'], array_flip(['price', 'list_price'])));

                if ($price['until'] !== null && $price['until'] < $check->checked_on->toDateString()) {
                    $all[] = $this->draft('price_is_out_of_date', Severity::MEDIUM, Finding::FACT, ['what' => (string) ($product['name'] ?? self::short($check->address)), 'until' => $price['until']], check: $check, offer: $ours->offers[$key] ?? null, seen: $seen, about: $price['until']);
                }

                if ($key === null) {
                    continue;
                }

                $where = $price['place'] ?? $place->country;
                $said = array_values(array_filter($ours->offers[$key]['prices'], static fn (array $one): bool => $one['currency'] === $price['currency'] && ($one['country'] === null || $where === null || $one['country'] === $where)));
                $shown = array_filter([$price['amount'], $product['list_price']['amount'] ?? null]);

                if ($said === [] || array_any($said, static fn (array $one): bool => array_any($shown, static fn (string $amount): bool => BigDecimal::of($one['amount'])->isEqualTo($amount)))) {
                    continue;
                }

                $doubts = $price['doubts'] ?? [];
                $because = match (true) {
                    in_array(Observation::WITHOUT_TAX, $doubts, true) => 'page_leaves_the_tax_out',
                    $doubts !== [] => 'page_is_in_doubt',
                    default => 'both_were_read',
                };
                $isSure = $because === 'both_were_read';
                $all[] = $this->draft('price_differs', Severity::HIGH, $isSure ? Finding::FACT : Finding::POSSIBLE_ISSUE, [
                    'what' => self::called($ours->offers[$key]), 'shown' => Written::money($price['amount'], $price['currency']), 'ours' => Written::money($said[0]['amount'], $said[0]['currency']), 'on' => (string) $said[0]['on'],
                ], $isSure ? Confidence::HIGH : Confidence::LOW, $because, $check, $ours->offers[$key], $seen, about: self::amounts([['amount' => $price['amount'], 'currency' => $price['currency']], $said[0]]));
            }
        }

        return $all;
    }

    /** @return list<FindingDraft|null> */
    private function articles(OurSide $ours, StrategyPresencePlace $place, Collection $products): array
    {
        $all = [];
        $there = [];
        $plain = 0;

        foreach ($products as $check) {
            $its = $check->found['products'] ?? [];
            $plain += $its === [] ? 1 : 0;

            foreach ($its as $product) {
                $key = $ours->offerOf($product);
                $key !== null && $there[$key] = true;

                if (in_array($product['availability'] ?? null, ['out_of_stock', 'discontinued'], true) && $key !== null) {
                    $all[] = $this->draft('shown_as_sold_out', Severity::LOW, Finding::FACT, ['what' => self::called($ours->offers[$key])], check: $check, offer: $ours->offers[$key], seen: array_filter([$product['seen']['availability'] ?? null]));
                }

                $features = $key === null ? [] : $ours->offers[$key]['features'];

                if ($features !== [] && ($check->found['features_seen'] ?? null) === []) {
                    $all[] = $this->draft('says_nothing_of_what_sets_it_apart', Severity::LOW, Finding::QUESTION, ['what' => self::called($ours->offers[$key]), 'features' => ['en' => implode(', ', array_slice($features, 0, 3)), 'ar' => implode('، ', array_slice($features, 0, 3))]], Confidence::MEDIUM, 'words_were_compared', $check, $ours->offers[$key], about: implode("\n", $features));
                }
            }

            if (($check->found['build']['may_be_listed'] ?? true) === false) {
                $all[] = $this->draft('kept_from_search', Severity::HIGH, Finding::FACT, ['address' => self::short($check->address)], check: $check);
            }
        }

        if ($plain > 0 && Written::share($plain, $products->count()) >= self::A_PART_OF) {
            $all[] = $this->draft('no_product_data', Severity::MEDIUM, Finding::FACT, ['count' => $plain, 'of' => $products->count()], confidence: Confidence::HIGH, check: $products->first());
        }

        // Only a shop of which every article was read can be said to lack one, and then it is still asked.
        if (($place->walked['shop']['is_all'] ?? false) !== true || $products->isEmpty() || $plain > 0) {
            return $all;
        }

        $brand = $place->brand_key;

        foreach ($ours->offers as $key => $offer) {
            if (! isset($there[$key]) && in_array($offer['kind'], ['product', null], true) && ($brand === null || $offer['brand'] === null || $offer['brand'] === $brand) && $offer['prices'] !== []) {
                $all[] = $this->draft('article_not_seen', Severity::LOW, Finding::QUESTION, ['what' => self::called($offer), 'count' => $products->count()], Confidence::LOW, 'by_number_or_whole_name', offer: $offer, subject: $key);
            }
        }

        return $all;
    }

    /** @return list<FindingDraft|null> */
    private function languages(OurSide $ours, StrategyPresencePlace $place, Collection $read): array
    {
        $all = [];

        foreach ($read as $one) {
            $says = strtok((string) ($one->found['language'] ?? ''), '-') ?: null;
            $is = $one->found['written_in'] ?? null;

            if ($says !== null && $is !== null && ($says === 'ar') !== ($is === 'ar')) {
                $all[] = $this->draft('says_another_language', Severity::MEDIUM, Finding::FACT, ['address' => self::short($one->address), 'says' => self::language((string) $says)], check: $one, about: $says);
            } elseif ($place->language !== null && $is !== null && $one->kind === PageKinds::HOME && (strtok($place->language, '-') === 'ar') !== ($is === 'ar')) {
                $all[] = $this->draft('not_in_its_language', Severity::MEDIUM, Finding::POSSIBLE_ISSUE, ['language' => self::language((string) $place->language)], Confidence::MEDIUM, 'counted_letters', $one);
            }
        }

        $has = $read->pluck('found.written_in')->filter()->unique()->all();
        $offered = $read->flatMap(static fn (StrategySiteCheck $one): array => array_map(static fn (string $tag): string => (string) strtok($tag, '-'), $one->found['build']['other_languages'] ?? []))->unique()->all();

        // The languages people of a market read are not decided here. Arabic is asked for where a page of ours is Arabic nowhere and somebody said that the brand speaks it.
        if ($has !== [] && ! in_array('ar', $has, true) && ! in_array('ar', $offered, true) && array_any($ours->offers, static fn (array $one): bool => $one['name_ar'] !== null)) {
            $all[] = $this->draft('no_arabic_seen', Severity::MEDIUM, Finding::QUESTION, ['count' => $read->count()], Confidence::MEDIUM, 'only_what_was_read', $read->first());
        }

        return $all;
    }

    /** @return list<FindingDraft|null> */
    private function rules(StrategyPresencePlace $place, Collection $read): array
    {
        $home = $read->firstWhere('kind', PageKinds::HOME);

        // A site whose links were not kept says nothing about where it leads.
        if ($home === null || $read->where('kind', PageKinds::PRODUCT)->isEmpty()) {
            return [];
        }

        $seen = self::rulesIn($read);

        return array_map(fn (string $one): FindingDraft => $this->draft('rule_not_seen', $one === 'terms' ? Severity::LOW : Severity::MEDIUM, Finding::QUESTION,
            ['rule' => Said::of('strategy_presence.policies.'.$one), 'count' => $read->count()], Confidence::MEDIUM, 'only_what_was_read', $home, subject: $one), array_values(array_diff(PageKinds::policies(), $seen)));
    }

    /** @return list<string> */
    private static function rulesIn(Collection $read): array
    {
        return $read->flatMap(static fn (StrategySiteCheck $one): array => [...$one->found['policies'] ?? [], ...PageKinds::policiesIn((string) parse_url($one->address, PHP_URL_PATH), null)])->unique()->values()->all();
    }

    /** @return list<FindingDraft|null> */
    private function howItIsMade(Collection $read, Collection $products): array
    {
        $pages = $read->filter(static fn (StrategySiteCheck $one): bool => ($one->found['build'] ?? []) !== []);
        $all = [];

        foreach ([
            'pages_without_description' => [static fn (array $one): bool => ($one['build']['description'] ?? null) === null, Severity::MEDIUM],
            'pages_without_heading' => [static fn (array $one): bool => ($one['build']['main_headings'] ?? 0) === 0, Severity::LOW],
            'pages_without_language' => [static fn (array $one): bool => ($one['build']['names_its_language'] ?? true) === false, Severity::MEDIUM],
            'pages_not_for_phones' => [static fn (array $one): bool => ($one['build']['fits_small_screens'] ?? true) === false, Severity::HIGH],
        ] as $kind => [$lacks, $severity]) {
            $lacking = $pages->filter(static fn (StrategySiteCheck $one): bool => $lacks($one->found));

            if ($lacking->isNotEmpty() && Written::share($lacking->count(), $pages->count()) >= self::A_PART_OF) {
                $all[] = $this->draft($kind, $severity, Finding::FACT, ['count' => $lacking->count(), 'of' => $pages->count()], check: $lacking->first(), subject: $kind);
            }
        }

        foreach (['images_without_words' => 'images', 'fields_without_label' => 'fields'] as $lacking => $of) {
            [$some, $every] = [$pages->sum('found.build.'.$lacking), $pages->sum('found.build.'.$of)];

            if ($some > 0 && Written::share((int) $some, (int) $every) >= self::A_PART_OF) {
                $all[] = $this->draft($lacking, Severity::MEDIUM, Finding::FACT, ['count' => (int) $some, 'of' => (int) $every], check: $pages->first(static fn (StrategySiteCheck $one): bool => ($one->found['build'][$lacking] ?? 0) > 0), subject: $lacking);
            }
        }

        foreach ($products->groupBy(static fn (StrategySiteCheck $one): string => (string) ($one->found['title'] ?? ''))->filter(static fn (Collection $same, string $title): bool => $title !== '' && $same->count() > 1) as $title => $same) {
            $all[] = $this->draft('pages_share_a_title', Severity::LOW, Finding::FACT, ['count' => $same->count(), 'title' => mb_substr((string) $title, 0, 120)], check: $same->first(), subject: mb_substr((string) $title, 0, 200));
        }

        foreach ($read as $one) {
            if (in_array(Extracted::CANONICAL_ELSEWHERE, $one->found['signs'] ?? [], true)) {
                $all[] = $this->draft('names_another_site', Severity::HIGH, Finding::POSSIBLE_ISSUE, ['address' => self::short($one->address)], Confidence::HIGH, 'page_says_so', $one);
            }
        }

        return $all;
    }

    /** What our own pages say of themselves. Whether they may is for the compliance center. @return list<FindingDraft|null> */
    private function words(Knowledge $who, OurSide $ours, Collection $read): array
    {
        $all = [];
        $exclusive = array_any($who->brands(), static fn (Statement $one): bool => is_array($one->value) && (($one->value['role'] ?? null) === 'exclusive_distributor' || in_array('exclusive_distributor', array_column((array) ($one->value['roles'] ?? []), 'role'), true)));

        // That the profile says no such thing rests on every brand in it, also on one that not everybody may read.
        $needs = array_values(array_unique(array_merge([], ...array_map(static fn (Statement $one): array => $one->needs, $who->brands()))));

        foreach ($read as $one) {
            foreach ($one->found['claims'] ?? [] as $claim) {
                $all[] = $this->draft('claim_for_the_law', Severity::MEDIUM, Finding::QUESTION, ['topic' => Said::of('strategy_presence.claims.'.$claim['topic']), ...$claim['words'] === null ? ['address' => self::short($one->address)] : ['words' => $claim['words']]],
                    Confidence::MEDIUM, $claim['words'] === null ? 'somebody_may_speak_there' : 'words_were_found', $one, subject: $claim['topic'], asksTheLaw: true, country: $one->found['market'] ?? null, about: $claim['gist'] ?? null, isUnquoted: $claim['words'] === null);
            }

            foreach ($one->found['roles'] ?? [] as $role) {
                if ($role['topic'] === 'exclusive_distributor' && ! $exclusive && $who->brands() !== []) {
                    $all[] = $this->draft('claims_a_role_the_profile_has_not', Severity::HIGH, Finding::QUESTION, $role['words'] === null ? ['address' => self::short($one->address)] : ['words' => $role['words']], Confidence::MEDIUM, 'words_were_found', $one, subject: $role['topic'], asksTheLaw: true, needs: $needs, about: $role['gist'] ?? null, isUnquoted: $role['words'] === null);
                }
            }
        }

        return $all;
    }

    /** @return list<FindingDraft|null> */
    private function wayToBuy(StrategyPresencePlace $place, Collection $read, Collection $products): array
    {
        $all = [];

        foreach ($read as $one) {
            foreach ($one->found['hindrances'] ?? [] as $hindrance) {
                $all[$hindrance['topic']] ??= $this->draft($hindrance['topic'], Severity::MEDIUM, Finding::FACT, ['address' => self::short($one->address)], check: $one, subject: $hindrance['topic']);
            }
        }

        $without = $products->filter(static fn (StrategySiteCheck $one): bool => ($one->found['has_wording'] ?? false) && ! ($one->found['has_a_way_to_buy'] ?? false));

        if ($without->isNotEmpty() && Written::share($without->count(), $products->count()) >= self::A_PART_OF) {
            $all[] = $this->draft('no_way_to_buy_seen', Severity::MEDIUM, Finding::QUESTION, ['count' => $without->count(), 'of' => $products->count()], Confidence::LOW, 'a_script_may_add_it', $without->first(), subject: 'buying');
        }

        return array_values($all);
    }

    /**
     * What is held against an article of ours can be read by whoever may read that article: its needs come with it.
     *
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>|null  $offer  one of {@see OurSide::$offers}
     * @param  array<int>  $seen
     * @param  list<string>  $needs
     * @param  string|null  $about  see {@see FindingDraft}
     * @param  bool  $isUnquoted  the words of the page are not repeated, because they can be those of a person
     */
    private function draft(string $kind, string $severity, string $nature, array $with, string $confidence = Confidence::HIGH, string $because = 'it_was_read', ?StrategySiteCheck $check = null, ?array $offer = null, array $seen = [], ?string $subject = null, bool $asksTheLaw = false, ?string $country = null, array $needs = [], ?string $about = null, bool $isUnquoted = false): FindingDraft
    {
        return new FindingDraft($kind, $severity, $nature, Said::of('strategy_presence.found.'.$kind.($isUnquoted ? '_unquoted' : ''), $with), Confidence::of($confidence, Said::of('strategy_presence.sure.'.$because)),
            $subject !== null && ! $asksTheLaw ? null : $check?->address, $subject ?? $offer['key'] ?? null, $offer['key'] ?? null, $country, array_values(array_map(intval(...), $seen)), $check?->id, $asksTheLaw, array_values(array_unique([...$needs, ...$offer['needs'] ?? []])), $about);
    }

    /** @param  list<array{amount: string, currency: string}>  $all */
    private static function amounts(array $all): string
    {
        return implode(' ', array_map(static fn (array $one): string => Written::money($one['amount'], $one['currency']), $all));
    }

    /** @param  array<string, mixed>  $offer @return array{en: string, ar: string} */
    private static function called(array $offer): array
    {
        return ['en' => $offer['name'], 'ar' => $offer['name_ar'] ?? $offer['name']];
    }

    /** A language by its name and not by its mark. @return array{en: string, ar: string} */
    private static function language(string $mark): array
    {
        return ['en' => (string) \Locale::getDisplayLanguage($mark, 'en'), 'ar' => (string) \Locale::getDisplayLanguage($mark, 'ar')];
    }

    private static function short(string $address): string
    {
        return mb_strimwidth(rawurldecode((string) preg_replace('#^https?://#', '', $address)), 0, 120, '…');
    }
}
