<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Research\SourceKind;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Support\Reading\NameInText;
use App\Models\ResearchPageVersion;

/**
 * What several public pages say of the same thing, laid beside one another.
 *
 * Two that say different things are both shown, the one that is nearest to the matter first. A text that was taken
 * over from somebody else is the same source again, however many carry it. What weighs heavily and has one source
 * only stands as unconfirmed.
 *
 * @phpstan-type Source array{observation_id: int, version_id: int, address: string, host: string, kind: string, published_on: string|null, observed_on: string}
 * @phpstan-type Claim array{what: string, about: string, state: string, sources: int, copies: int, values: list<array{value: string, unit: string|null, currency: string|null, place: string|null, sources: list<Source>}>}
 */
final readonly class SourcesCompared
{
    /** At least two that do not depend on each other say the same. */
    public const AGREED = 'agreed';

    /** One says it, and nothing much hangs on it. */
    public const SINGLE = 'single';

    public const DISAGREED = 'disagreed';

    /** One says it, and it is a claim that would weigh heavily. */
    public const UNCONFIRMED = 'unconfirmed';

    public const STATES = [self::AGREED, self::SINGLE, self::DISAGREED, self::UNCONFIRMED];

    /** Whoever measures or decides, then whoever it is about, then whoever only passes it on. */
    private const NEAREST = [
        SourceKind::OFFICIAL_STATISTICS, SourceKind::OFFICIAL_BODY, SourceKind::COMPANY_SITE, SourceKind::CATALOGUE, SourceKind::APP_STORE, SourceKind::VIDEO_CHANNEL,
        SourceKind::REPORT, SourceKind::MARKETPLACE, SourceKind::DIRECTORY, SourceKind::TRENDS, SourceKind::NEWS, SourceKind::REVIEWS, SourceKind::AD_LIBRARY, SourceKind::SOCIAL, SourceKind::UNKNOWN,
    ];

    private const ENDS_THE_MATTER = [SourceKind::OFFICIAL_STATISTICS, SourceKind::OFFICIAL_BODY];

    /** Somebody says it of themselves or of a market, and it would change a decision. */
    private const HEAVY = ['amount', 'founded', 'views', 'market_size', 'share', 'growth'];

    /** What pages say in their own words by nature, where a difference is no disagreement. */
    private const NOT_COMPARED = ['title', 'path', 'also_in', 'address', 'profile', 'description', 'published', 'modified', 'image', 'seller', 'reviews', 'rating', 'addresses_listed'];

    /** So many words in a row, and so much of them in common, and one was taken from the other. */
    private const IN_A_ROW = 6;

    private const FEWEST = 40;

    public function __construct(private Observations $observations) {}

    /**
     * @param  list<ResearchPageVersion>  $versions
     * @param  string|null  $only  only what is said of the thing of this name
     * @return list<Claim>
     */
    public function of(array $versions, ?string $only = null): array
    {
        $family = $this->families($versions);
        $only = $only === null ? null : ReadWords::of($only)->text;
        $said = [];

        foreach ($versions as $version) {
            foreach ($this->observations->of($version) as $one) {
                $about = ReadWords::of($one->about)->text;

                if ($one->value === null || in_array($one->kind, self::NOT_COMPARED, true) || ($only !== null && $about !== $only)) {
                    continue;
                }

                // Two currencies or two countries are two prices and no quarrel.
                $matter = json_encode([$one->thing, $one->kind, $about, $one->unit, $one->currency, $one->place], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $said[$matter][self::compared($one)][] = [$one, $version, $family[$version->id]];
            }
        }

        $claims = array_values(array_map(self::claim(...), $said));
        usort($claims, static fn (array $a, array $b): int => array_search($a['state'], [self::DISAGREED, self::UNCONFIRMED, self::AGREED, self::SINGLE], true) <=> array_search($b['state'], [self::DISAGREED, self::UNCONFIRMED, self::AGREED, self::SINGLE], true));

        return $claims;
    }

    /**
     * Which of the pages are one source: the same site whatever stands before its name, the same company that speaks on
     * them, the same text, or a text most of which was taken over.
     *
     * @param  list<ResearchPageVersion>  $versions
     * @return array<int, int> the number of the version => the number of its source
     */
    public function families(array $versions): array
    {
        [$family, $rows, $of, $speaks] = [[], [], [], []];

        foreach ($versions as $one) {
            $of[$one->id] = [PublicPlace::of($one->page->address)->site ?? (string) $one->page->address, $one->wording_digest];
            $speaks[$one->id] = $this->whoSpeaks($one);
            $rows[$one->id] = self::rowsOf((string) $one->wording);
            $family[$one->id] = $one->id;

            foreach ($family as $other => $its) {
                if ($other !== $one->id && ($of[$other][0] === $of[$one->id][0] || $of[$other][1] === $of[$one->id][1]
                    || array_intersect($speaks[$other], $speaks[$one->id]) !== [] || self::isTakenOver($rows[$other], $rows[$one->id]))) {
                    $mine = $family[$one->id];
                    $family = array_map(static fn (int $any): int => $any === $mine ? $its : $any, $family);
                }
            }
        }

        return $family;
    }

    /** @return list<string> the company a page speaks for, as it is compared; nobody where it names several, a shop and a maker for one */
    private function whoSpeaks(ResearchPageVersion $version): array
    {
        $names = array_map(static fn (Observation $one): string => $one->thing === 'organisation' && $one->kind === 'name' ? NameInText::folded($one->about) : '', $this->observations->of($version));

        $names = array_values(array_unique(array_filter($names)));

        return count($names) === 1 ? $names : [];
    }

    /**
     * @param  array<string, non-empty-list<array{0: Observation, 1: ResearchPageVersion, 2: int}>>  $values
     * @return Claim
     */
    private static function claim(array $values): array
    {
        $first = reset($values)[0][0];
        $all = array_merge(...array_values($values));
        $sources = count(array_unique(array_column($all, 2)));
        $isEnded = array_filter($all, static fn (array $one): bool => in_array($one[1]->page->host->kind, self::ENDS_THE_MATTER, true)) !== [];
        $isHeavy = in_array($first->kind, self::HEAVY, true) || array_filter($all, static fn (array $one): bool => $one[0]->nature === Observation::ESTIMATE) !== [];
        $told = array_values(array_map(static function (array $said): array {
            usort($said, static fn (array $a, array $b): int => self::distance($a[1]) <=> self::distance($b[1]));

            return [
                'value' => (string) $said[0][0]->value, 'unit' => $said[0][0]->unit, 'currency' => $said[0][0]->currency, 'place' => $said[0][0]->place,
                'sources' => array_values(array_map(static fn (array $one): array => [
                    'observation_id' => $one[0]->id, 'version_id' => $one[0]->versionId, 'address' => (string) $one[1]->page->address, 'host' => (string) $one[1]->page->host->host,
                    'kind' => (string) $one[1]->page->host->kind, 'published_on' => $one[0]->publishedOn ?? $one[1]->published_on?->toDateString(), 'observed_on' => $one[0]->observedOn,
                ], $said)),
            ];
        }, $values));
        usort($told, static fn (array $a, array $b): int => array_search($a['sources'][0]['kind'], self::NEAREST, true) <=> array_search($b['sources'][0]['kind'], self::NEAREST, true));

        return [
            'what' => $first->kind, 'about' => $first->about,
            'state' => match (true) {
                count($told) > 1 => self::DISAGREED,
                $sources > 1 => self::AGREED,
                $isHeavy && ! $isEnded => self::UNCONFIRMED,
                default => self::SINGLE,
            },
            'sources' => $sources,
            'copies' => count(array_unique(array_map(static fn (array $one): int => (int) $one[1]->id, $all))) - $sources,
            'values' => $told,
        ];
    }

    private static function compared(Observation $one): string
    {
        return preg_match('/^-?\d+(\.\d+)?$/', (string) $one->value) === 1 ? (string) $one->value : ReadWords::of((string) $one->value)->text;
    }

    private static function distance(ResearchPageVersion $one): int
    {
        return (int) array_search($one->page->host->kind, self::NEAREST, true);
    }

    /** @return array<string, true> every run of a few words */
    private static function rowsOf(string $text): array
    {
        $words = array_slice(ReadWords::of($text)->words, 0, 3_000);
        $rows = [];

        for ($at = 0, $last = count($words) - self::IN_A_ROW; count($words) >= self::FEWEST && $at <= $last; $at++) {
            $rows[md5(implode(' ', array_slice($words, $at, self::IN_A_ROW)))] = true;
        }

        return $rows;
    }

    /**
     * @param  array<string, true>  $one
     * @param  array<string, true>  $other
     */
    private static function isTakenOver(array $one, array $other): bool
    {
        $shorter = min(count($one), count($other));

        return $shorter > 0 && count(array_intersect_key($one, $other)) * 10 >= $shorter * 7;
    }
}
