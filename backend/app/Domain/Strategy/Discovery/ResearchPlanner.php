<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\Way\Address;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\PublicTerm;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;

/**
 * Turns what somebody wants to know into the searches to ask and the addresses to begin with.
 *
 * The words come from three places and no other: what the profile marks as public, what the person typed, and the words
 * everybody uses for the kind of thing. A word that may not leave stops the whole plan and is told.
 */
final readonly class ResearchPlanner
{
    /** Further countries would each get a search too few to find anything. */
    private const MOST_COUNTRIES = 6;

    public function __construct(private QuerySanitiser $words) {}

    public function plan(Knowledge $who, Aim $aim): ResearchPlan
    {
        $readiness = $who->isReadyFor(Purpose::RESEARCH);
        [$seeds, $stopped] = $this->seeds($who, $aim);

        foreach ($aim->words as $typed) {
            $why = $this->words->whyNotTyped($who, $typed);

            if ($why !== null) {
                $stopped[] = ['text' => $typed, 'why' => $why];
            }
        }

        foreach (array_unique(array_map(strtoupper(...), $aim->countries)) as $country) {
            $why = $this->words->whyNotPlace($who, $country);

            if ($why !== null) {
                $stopped[] = ['text' => Vocabulary::place($country, app()->getLocale()), 'why' => $why];
            }
        }

        $questions = $stopped === [] ? $this->questions($who, $aim) : [];
        [$seeds, $beyond] = [array_slice($seeds, 0, $aim->limits['sites']), array_slice($seeds, $aim->limits['sites'])];

        return new ResearchPlan($aim, $readiness, $questions, $seeds, $stopped, match (true) {
            $stopped !== [] => array_values(array_unique(array_column($stopped, 'why'))),
            $questions !== [] || $seeds !== [] => [],
            default => [$readiness->mayBegin() ? 'nothing_is_public' : 'profile_says_too_little'],
        }, $beyond);
    }

    /** @return array{0: list<string>, 1: list<array{text: string, why: string}>} */
    private function seeds(Knowledge $who, Aim $aim): array
    {
        [$seeds, $stopped] = [[], []];

        foreach ($aim->seeds as $typed) {
            $why = $this->words->whyNotAddress($who, $typed);

            if ($why !== null) {
                $stopped[] = ['text' => $typed, 'why' => $why];

                continue;
            }

            $seeds[] = (string) Address::of($typed)?->url;
        }

        return [array_values(array_unique($seeds)), $stopped];
    }

    /**
     * One subject after the other over every place and language, so that a small limit still sees each of them once.
     *
     * @return list<Question>
     */
    private function questions(Knowledge $who, Aim $aim): array
    {
        $most = $aim->limits['searches'];
        $places = $this->places($who, $aim);
        $kind = AimKind::placesToSearch($aim->kind);
        $all = [];

        foreach ($aim->words as $typed) {
            $language = preg_match('/\p{Arabic}/u', $typed) === 1 ? 'ar' : 'en';

            foreach ($places as $country) {
                $all[] = new Question([new AskedWord(trim($typed), AskedWord::TYPED), ...self::in($country, $language)], $kind, $language, $country);
            }
        }

        $subjects = array_combine($aim->languages, array_map(fn (string $language): array => $this->subjects($who, $aim, $language), $aim->languages));

        for ($round = 0, $last = max([0, ...array_map(count(...), $subjects)]); $round < $last && count($all) < $most * 2; $round++) {
            foreach ($places as $country) {
                foreach ($subjects as $language => $terms) {
                    $term = $terms[$round] ?? null;

                    if ($term === null || ($term->market !== null && $country !== null && $term->market !== $country)) {
                        continue;
                    }

                    $asking = Vocabulary::askingFor($aim->kind, $language);
                    $all[] = new Question([
                        new AskedWord($term->term, AskedWord::PROFILE, $term->statementKey),
                        ...$asking === [] ? [] : [new AskedWord($asking[$round % count($asking)], AskedWord::VOCABULARY)],
                        ...self::in($country, $language),
                    ], $kind, $language, $country);
                }
            }
        }

        [$once, $asked] = [[], new \ArrayObject];

        foreach ($all as $one) {
            // Nothing that was typed is left in here that may not leave, and what is public was read a moment ago.
            if ($this->words->whyNot($who, $one, $asked) === null) {
                $once[mb_strtolower($one->words())] ??= $one;
            }
        }

        return array_slice(array_values($once), 0, $most);
    }

    /**
     * What is looked for beside the kind: what the company does, then what it sells. A brand of somebody else that
     * it carries leads to whoever else carries it; one of its own leads to itself.
     *
     * @return list<PublicTerm>
     */
    private function subjects(Knowledge $who, Aim $aim, string $language): array
    {
        $terms = $who->publicTerms($language);

        if ($aim->about !== []) {
            return array_values(array_filter($terms, static fn (PublicTerm $one): bool => in_array($one->statementKey, $aim->about, true)));
        }

        $ours = array_column(array_filter($who->brands(), static fn (Statement $one): bool => is_array($one->value) && ($one->value['role'] ?? null) === 'owner'), 'key');
        $of = static fn (string $section): array => array_values(array_filter($terms, static fn (PublicTerm $one): bool => $one->section === $section));
        $carried = in_array($aim->kind, [PartyRole::COMPETITOR, PartyRole::DISTRIBUTOR, PartyRole::SUPPLIER], true)
            ? array_values(array_filter($of(Section::BRANDS), static fn (PublicTerm $one): bool => ! in_array($one->statementKey, $ours, true)))
            : [];

        return [...$of(Section::ACTIVITIES), ...$of(Section::OFFERS), ...$carried];
    }

    /** @return non-empty-list<string|null> */
    private function places(Knowledge $who, Aim $aim): array
    {
        $places = $aim->countries;

        if ($places === [] && $aim->kind !== AimKind::MARKET) {
            foreach ($who->markets() as $one) {
                $country = is_array($one->value) ? ($one->value['country'] ?? null) : null;

                // A market somebody plans and has not marked as public is a plan.
                if (is_string($country) && ($one->isPublic || ($one->value['state'] ?? null) === 'present') && $one->needs === []) {
                    $places[] = strtoupper($country);
                }
            }
        }

        $leftOut = array_map(static fn (Statement $one): string => is_array($one->value) && ($one->value['kind'] ?? null) === 'market' ? ReadWords::of((string) ($one->value['name'] ?? ''))->text : '', $who->exclusions());
        $places = array_filter(array_unique(array_map(strtoupper(...), $places)), static fn (string $one): bool => array_intersect(
            array_filter($leftOut), array_map(static fn (string $name): string => ReadWords::of($name)->text, [$one, Vocabulary::place($one, 'en'), Vocabulary::place($one, 'ar')]),
        ) === []);

        return $places === [] ? [null] : array_slice(array_values($places), 0, self::MOST_COUNTRIES);
    }

    /** @return list<AskedWord> */
    private static function in(?string $country, string $language): array
    {
        return $country === null ? [] : [new AskedWord(Vocabulary::place($country, $language), AskedWord::PLACE, $country)];
    }
}
