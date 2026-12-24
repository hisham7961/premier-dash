<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\Observation;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Support\Reading\Folded;
use App\Models\StrategyFind;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How much something on the public web has to do with this company.
 *
 * It is held against what the profile says the company does, sells, for whom, through which channel, where and at
 * which price. A name that is alike says nothing. What the pages that were read do not show is not known, and never a no.
 * Only statements every reader of the center may read are asked, so that no reason tells one of them more.
 */
final readonly class Relevance
{
    public const MODEL = 'look.relevance';

    /** From here on it is worth somebody's time, where enough of it is known. */
    private const STRONG = 60;

    private const KNOWN_FOR_STRONG = 50;

    /** How something of ours is sold. A package can be sold either way and says nothing. */
    private const SOLD_AS = ['product' => 'product', 'family' => 'product', 'service' => 'service', 'plan' => 'plan', 'app' => 'plan'];

    /** Half and twice the price of ours is the same shelf. */
    private const SAME_SHELF = ['0.5', '2'];

    private const SIZE = '/(?<![\p{L}\d])(\d+(?:[.,]\d+)?)\s*(ml|l|kg|g|مل|لتر|كغ|كجم|غ|جم)(?!\p{L})/iu';

    /** For these it is enough that they speak of what the company does. */
    private const ONLY_SPEAKS = [AimKind::MARKET, AimKind::REPORT, AimKind::TREND, AimKind::SOURCE];

    public function __construct(private ScoreDesk $scores) {}

    public static function model(): ScoreModel
    {
        return new ScoreModel(self::MODEL, [
            'activity' => '3', 'offer' => '3', 'model' => '2', 'role' => '2', 'place' => '2', 'brand' => '1', 'customers' => '1', 'channel' => '1', 'price_band' => '1',
        ], '35', 'strategy_look.relevance.parts', 'strategy_look.relevance.name');
    }

    public function of(Knowledge $who, SiteSeen $site, string $kind, bool $isExploratory): Fit
    {
        $activity = $this->named($who, Section::ACTIVITIES, $site);
        $offer = $this->named($who, Section::OFFERS, $site);
        $brand = $this->named($who, Section::BRANDS, $site);
        $customers = $this->named($who, Section::SEGMENTS, $site);
        $channel = $this->named($who, Section::CHANNELS, $site);
        [$place, $where] = $this->place($who, $site);
        [$price, $shelf] = $this->price($who, $site);

        $inputs = [
            'activity' => $this->share($activity, Section::ACTIVITIES, $who, [100, 100]),
            'offer' => $this->share($offer, Section::OFFERS, $who, [60, 80, 100]),
            'model' => $this->sameWayOfSelling($who, $site),
            'role' => $this->isWhatWasAskedFor($site, $kind),
            'place' => $place,
            'brand' => $brand === [] ? self::notKnown('not_seen_on_its_pages') : '100',
            'customers' => $customers === [] ? self::notKnown('not_seen_on_its_pages') : '100',
            'channel' => $channel === [] ? self::notKnown('not_seen_on_its_pages') : '100',
            'price_band' => $price,
        ];
        $names = static fn (array $found): array => [
            'en' => implode(', ', array_map(static fn (Statement $one): string => (string) ($one->name('en') ?? $one->name('ar')), array_slice($found, 0, 3))),
            'ar' => implode('، ', array_map(static fn (Statement $one): string => (string) ($one->name('ar') ?? $one->name('en')), array_slice($found, 0, 3))),
        ];
        $why = array_values(array_filter([
            $activity === [] ? null : Said::of('strategy_look.why.activity', ['names' => $names($activity)]),
            $offer === [] ? null : Said::of('strategy_look.why.offer', ['names' => $names($offer)]),
            $brand === [] ? null : Said::of('strategy_look.why.brand', ['names' => $names($brand)]),
            $where === [] ? null : Said::of('strategy_look.why.place', ['names' => self::places($where)]),
            $customers === [] ? null : Said::of('strategy_look.why.customers', ['names' => $names($customers)]),
            $channel === [] ? null : Said::of('strategy_look.why.channel', ['names' => $names($channel)]),
            $shelf === true ? Said::of('strategy_look.why.price') : null,
            $inputs['role'] === '100' && in_array($kind, PartyRole::ALL, true) && $kind !== PartyRole::COMPETITOR ? Said::of('strategy_look.why.role', ['role' => Said::of('strategy_look.kinds.'.$kind)]) : null,
        ]));
        $onlyTheName = $activity === [] && $offer === [] && $this->hasOurName($who, $site);
        $against = array_values(array_filter([
            $onlyTheName ? Said::of('strategy_look.against.only_the_name') : null,
            $inputs['activity'] === '0' && $offer === [] && ! $onlyTheName ? Said::of('strategy_look.against.other_activity') : null,
            $inputs['model'] === '0' ? Said::of('strategy_look.against.other_way_of_selling') : null,
            $inputs['role'] === '0' ? Said::of('strategy_look.against.other_role', ['role' => Said::of('strategy_look.kinds.'.$kind)]) : null,
            $place === '0' ? Said::of('strategy_look.against.other_place', ['names' => self::places($site->countries())]) : null,
            $shelf === false ? Said::of('strategy_look.against.other_shelf') : null,
            count($site->versions) === 1 ? Said::of('strategy_look.against.one_page_only') : null,
            $site->name()[1] === 'domain' ? Said::of('strategy_look.against.does_not_say_its_name') : null,
        ]));
        $score = $this->scores->work(self::MODEL, $inputs, $who->company, $onlyTheName ? [Said::of('strategy_look.against.only_the_name')] : []);
        $strength = $this->strength($score, $inputs, $kind, $isExploratory);

        return new Fit(
            $score, $strength, $kind === PartyRole::COMPETITOR ? self::closeness($inputs) : null, $why, $against,
            match ($strength) {
                StrategyFind::STRONG => Confidence::of(Confidence::MEDIUM, Said::of('strategy_core.because.one_source')),
                default => Confidence::of(Confidence::LOW, $score->value === null ? Said::of('strategy_core.because.inputs_missing') : Said::of('strategy_look.weak_lead')),
            },
            array_values(array_unique(array_map(static fn (Statement $one): string => $one->key, [...$activity, ...$offer, ...$brand, ...$customers, ...$channel]))),
        );
    }

    /** @param  array<string, string|Said>  $inputs */
    private function strength(Score $score, array $inputs, string $kind, bool $isExploratory): string
    {
        $speaksOfIt = $inputs['activity'] === '100' || (is_string($inputs['offer']) && $inputs['offer'] !== '0');
        // Nobody wrote down what the company does, so nothing can be said to have nothing to do with it.
        $nothingToHoldItAgainst = $inputs['activity'] instanceof Said && $inputs['offer'] instanceof Said;

        return match (true) {
            ! $speaksOfIt && ! $nothingToHoldItAgainst => StrategyFind::SET_ASIDE,
            $inputs['model'] === '0' && ! in_array($kind, self::ONLY_SPEAKS, true) => StrategyFind::SET_ASIDE,
            $isExploratory, $inputs['role'] === '0', $score->value === null => StrategyFind::WEAK,
            in_array($kind, self::ONLY_SPEAKS, true) && $inputs['activity'] === '100' => StrategyFind::STRONG,
            BigDecimal::of($score->value)->isGreaterThanOrEqualTo(self::STRONG) && BigDecimal::of($score->coverage)->isGreaterThanOrEqualTo(self::KNOWN_FOR_STRONG) => StrategyFind::STRONG,
            default => StrategyFind::WEAK,
        };
    }

    /**
     * The same offer in a place of ours, another offer for the same need there, or the same offer somewhere we are not.
     *
     * @param  array<string, string|Said>  $inputs
     */
    private static function closeness(array $inputs): string
    {
        $sameOffer = is_string($inputs['offer']) && (int) $inputs['offer'] >= self::STRONG;

        return match (true) {
            $inputs['place'] instanceof Said => 'unknown',
            $sameOffer && $inputs['place'] === '100' => 'direct',
            $sameOffer => 'aspirational',
            $inputs['activity'] === '100' && $inputs['place'] === '100' => 'indirect',
            default => 'unknown',
        };
    }

    /** @return list<Statement> the statements of a section that the pages speak of */
    private function named(Knowledge $who, string $section, SiteSeen $site): array
    {
        $inText = array_flip($site->text->roots());
        $inHeadings = array_flip($site->headings->roots());
        $repeated = array_flip($site->text->repeated());
        // Selling, trading and serving is what everybody does. Of a shop for lamps it is the lamps that tell.
        $ofAnyBusiness = $section === Section::ACTIVITIES ? ReadWords::of(implode(' ', Vocabulary::signsOf('any_business')))->roots() : [];

        return array_values(array_filter(self::open($who, $section), static function (Statement $one) use ($who, $inText, $inHeadings, $repeated, $ofAnyBusiness): bool {
            foreach (self::namesOf($who, $one) as $name) {
                $all = ReadWords::of($name)->roots();
                $roots = array_values(array_diff($all, $ofAnyBusiness)) ?: $all;

                if ($roots === [] || array_diff_key(array_flip($roots), $inText) !== []) {
                    continue;
                }

                // Once in a sentence can be anything. In a heading, or again and again, it is what the page is about.
                if (array_intersect_key(array_flip($roots), $inHeadings + $repeated) !== []) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<Statement>  $found
     * @param  non-empty-list<int>  $steps  what one, two and more of them are worth
     */
    private function share(array $found, string $section, Knowledge $who, array $steps): string|Said
    {
        return match (true) {
            self::open($who, $section) === [] => self::notKnown('profile_does_not_say', ['section' => Said::of('strategy_core.sections.'.$section)]),
            $found === [] => '0',
            default => (string) $steps[min(count($found), count($steps)) - 1],
        };
    }

    private function sameWayOfSelling(Knowledge $who, SiteSeen $site): string|Said
    {
        $ours = array_unique(array_filter(array_map(static fn (Statement $one): ?string => is_array($one->value) ? (self::SOLD_AS[$one->value['kind'] ?? ''] ?? null) : null, self::open($who, Section::OFFERS))));
        $theirs = $site->sells();

        return match (true) {
            $ours === [] => self::notKnown('profile_does_not_say', ['section' => Said::of('strategy_core.sections.offers')]),
            $theirs === [] => self::notKnown('not_seen_on_its_pages'),
            default => array_intersect($ours, $theirs) === [] ? '0' : '100',
        };
    }

    /** Whether it is what was looked for: a shop and not somebody who writes about shops. */
    private function isWhatWasAskedFor(SiteSeen $site, string $kind): string|Said
    {
        $isIt = match ($kind) {
            PartyRole::COMPETITOR, AimKind::PRODUCT => $site->sells() !== [],
            default => Vocabulary::signsOf($kind) === [] ? null : $site->showsSigns($kind),
        };
        $onlyWrites = array_filter($site->facts, static fn (Observation $one): bool => $one->thing === 'article') !== [] && $site->sells() === [];

        return match (true) {
            $isIt === true => '100',
            $onlyWrites && in_array($kind, PartyRole::ALL, true) => '0',
            default => self::notKnown('not_seen_on_its_pages'),
        };
    }

    /** @return array{0: string|Said, 1: list<string>} */
    private function place(Knowledge $who, SiteSeen $site): array
    {
        $ours = array_values(array_unique(array_filter(array_map(
            static fn (Statement $one): ?string => is_array($one->value) && is_string($one->value['country'] ?? null) ? strtoupper($one->value['country']) : null,
            self::open($who, Section::MARKETS),
        ))));

        if ($ours === []) {
            return [self::notKnown('profile_does_not_say', ['section' => Said::of('strategy_core.sections.markets')]), []];
        }

        $theirs = $site->countries();
        $both = array_values(array_filter($ours, static fn (string $one): bool => in_array($one, $theirs, true)
            || $site->text->holds(ReadWords::of(Vocabulary::place($one, 'en'))->text) || $site->text->holds(ReadWords::of(Vocabulary::place($one, 'ar'))->text)));

        return match (true) {
            $both !== [] => ['100', $both],
            $theirs !== [] => ['0', []],
            default => [self::notKnown('does_not_say_where'), []],
        };
    }

    /**
     * What a page asks for something, beside what the company asks for the same thing. A price of anything else says
     * nothing about the shelf, so without such a pair it is not known.
     *
     * @return array{0: string|Said, 1: bool|null}
     */
    private function price(Knowledge $who, SiteSeen $site): array
    {
        $times = [];

        foreach (self::open($who, Section::OFFERS) as $offer) {
            foreach (self::pricesOf($offer) as [$price, $currency]) {
                foreach ($site->pricesIn($currency) as $seen) {
                    $what = $site->calls($seen);
                    $ratio = self::speaksOf($who, $offer, $what) ? self::timesOurs($price, $offer, BigDecimal::of((string) $seen->value), $what) : null;
                    $times = $ratio === null ? $times : [...$times, $ratio];
                }
            }
        }

        if ($times === []) {
            return [self::notKnown('no_price_to_compare'), null];
        }

        usort($times, static fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));
        $middle = $times[intdiv(count($times), 2)];
        $isSame = $middle->isGreaterThanOrEqualTo(self::SAME_SHELF[0]) && $middle->isLessThanOrEqualTo(self::SAME_SHELF[1]);

        return [$isSame ? '100' : '0', $isSame];
    }

    /** Whether something on a page is what an offer of ours is, by its name or by the kind of thing it is. */
    private static function speaksOf(Knowledge $who, Statement $offer, string $what): bool
    {
        $said = ReadWords::of($what)->roots();

        return array_any(self::namesOf($who, $offer), static function (string $name) use ($said): bool {
            // A size in our name says how much of it there is and not what it is.
            $ours = ReadWords::of((string) preg_replace(self::SIZE, ' ', $name))->roots();

            return $ours !== [] && array_diff($ours, $said) === [];
        });
    }

    /** Their price as so many times ours, for as much of it where both say how much there is. */
    private static function timesOurs(BigDecimal $ours, Statement $offer, BigDecimal $theirs, string $what): ?BigDecimal
    {
        [$mine, $their] = [self::sizeIn(implode(' ', array_filter([$offer->name('en'), $offer->name('ar'), $offer->value['pack'] ?? null], is_scalar(...)))), self::sizeIn($what)];

        if ($mine !== null && $their !== null) {
            // A litre beside a kilogram, or one of either beside a piece, is no pair.
            if ($mine[1] !== $their[1]) {
                return null;
            }

            [$ours, $theirs] = [$ours->multipliedBy($their[0]), $theirs->multipliedBy($mine[0])];
        }

        return $theirs->dividedBy($ours, 6, RoundingMode::HalfUp);
    }

    /** @return array{0: BigDecimal, 1: string}|null how much, and of what: grams or millilitres */
    private static function sizeIn(string $said): ?array
    {
        if (preg_match(self::SIZE, mb_strtolower(Folded::text($said)), $found) !== 1) {
            return null;
        }

        [$times, $of] = match ($found[2]) {
            'l', 'لتر' => [1_000, 'ml'], 'ml', 'مل' => [1, 'ml'], 'kg', 'كغ', 'كجم' => [1_000, 'g'], default => [1, 'g'],
        };
        $much = BigDecimal::of(str_replace(',', '.', $found[1]))->multipliedBy($times);

        return $much->isZero() ? null : [$much, $of];
    }

    /** @return list<array{0: BigDecimal, 1: string}> what the company itself asks for an offer in public, each once */
    private static function pricesOf(Statement $offer): array
    {
        $prices = [];

        foreach (is_array($offer->value) ? [$offer->value, ...is_array($offer->value['published'] ?? null) ? $offer->value['published'] : []] : [] as $said) {
            [$price, $currency] = is_array($said) ? [$said['price'] ?? null, $said['currency'] ?? null] : [null, null];

            if (is_string($currency) && (is_string($price) || is_int($price)) && preg_match('/^\d+(\.\d+)?$/', (string) $price) === 1 && ! BigDecimal::of($price)->isZero()) {
                $prices[$currency.' '.BigDecimal::of($price)->strippedOfTrailingZeros()] = [BigDecimal::of($price), $currency];
            }
        }

        return array_values($prices);
    }

    private function hasOurName(Knowledge $who, SiteSeen $site): bool
    {
        foreach ([...$who->brands(), ...$who->identity()] as $one) {
            foreach (self::namesOf($who, $one) as $name) {
                if (mb_strlen($name) > 3 && $site->headings->holds(ReadWords::of($name)->text)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<Statement> what is known and open to every reader of the center */
    private static function open(Knowledge $who, string $section): array
    {
        return array_values(array_filter($who->section($section), static fn (Statement $one): bool => $one->saysSomething() && $one->needs === []));
    }

    /** @return list<string> in both languages, with the other names it goes by */
    private static function namesOf(Knowledge $who, Statement $one): array
    {
        $names = [$one->name('en'), $one->name('ar'), is_array($one->value) ? ($one->value['category'] ?? null) : null];

        foreach (self::open($who, Section::ALIASES) as $alias) {
            if (is_array($alias->value) && ($alias->value['of'] ?? null) === $one->key) {
                $names = [...$names, $alias->name('en'), $alias->name('ar')];
            }
        }

        return array_values(array_unique(array_filter($names, static fn (mixed $name): bool => is_string($name) && trim($name) !== '')));
    }

    /** @param  array<string, Said>  $with */
    private static function notKnown(string $why, array $with = []): Said
    {
        return Said::of('strategy_look.not_known.'.$why, $with);
    }

    /**
     * @param  list<string>  $countries
     * @return array{en: string, ar: string}
     */
    private static function places(array $countries): array
    {
        $countries = array_slice($countries, 0, 4);

        return [
            'en' => implode(', ', array_map(static fn (string $one): string => Vocabulary::place($one, 'en'), $countries)),
            'ar' => implode('، ', array_map(static fn (string $one): string => Vocabulary::place($one, 'ar'), $countries)),
        ];
    }
}
