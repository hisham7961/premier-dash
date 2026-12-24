<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Business\NamesInTheBooks;
use App\Domain\Research\Way\Address;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Ports\KnowsWhoIsNamed;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\PublicTerm;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Profile\WorkingProfile;
use App\Domain\Strategy\Standing;
use App\Domain\Support\Reading\NameInText;
use App\Models\LegalEntity;
use App\Models\StrategyParty;

/**
 * The one door through which words leave the center for a search, and addresses for a read.
 *
 * A word goes out because the profile marks it as public, because everybody uses it, or because a person typed it
 * and nothing in it is known only inside. It is asked when a search is planned and again right before it is sent,
 * because what was public then may not be any more. A name that is held back is not said to be a customer, a supplier
 * or a plan: whoever typed it would learn from the difference.
 */
final readonly class QuerySanitiser
{
    public const TOO_LONG = 'words_too_long';

    public const CONTACT = 'words_name_a_contact';

    public const FIGURE = 'words_hold_a_figure';

    public const PRIVATE_NAME = 'words_hold_a_private_name';

    public const NOT_PUBLIC = 'words_not_marked_public';

    public const NOTHING = 'words_missing';

    /** A search of more is a text, and a text is not for a search. */
    private const LONGEST = 160;

    /** Sections whose statements are names or intentions of the company. The others hold words everybody uses. */
    private const HOLD_NAMES = [
        Section::IDENTITY, Section::BRANDS, Section::OFFERS, Section::POSITIONING, Section::GOALS, Section::LIMITS, Section::ASSETS, Section::ALIASES,
    ];

    /** So many words in a row out of a plan are the plan. */
    private const IN_A_ROW = 4;

    /** How a site calls what it counts by. A number under such a name is its own, and one under any other is somebody's. */
    private const COUNTS_BY = '/(?:^|[^a-z])(?:id|ids|pid|cid|sid|gid|nid|vid|uid|sku|asin|ean|gtin|upc|isbn|variants?|variations?|items?|products?|prod|articles?|posts?|cat|category|categories|collections?|brands?|tags?|pages?|paged|p|pg|start|offset|limit|per|size|rows|width|height|w|h|v|ver|version|rev|t|ts|time|year|sort|order|view|tab|lang|locale|store|shop|node|ref|list|index|colou?r)$/i';

    /** An address that is still written in signs after so many turns is written to hide something. */
    private const TURNS = 6;

    public function __construct(private NamesInTheBooks $books, private LegalEntityContext $entities, private CompanyContext $companies, private WorkingProfile $today, private KnowsWhoIsNamed $registers) {}

    /** @param  \ArrayObject<string, string|null>  $asked  what was found out of the words of other questions in the same moment, for many that share them */
    public function whyNot(Knowledge $who, Question $question, \ArrayObject $asked = new \ArrayObject): ?string
    {
        $words = $question->words();

        if ($question->parts === [] || $words === '') {
            return self::NOTHING;
        }

        if (mb_strlen($words) > self::LONGEST) {
            return self::TOO_LONG;
        }

        foreach ($question->parts as $one) {
            $its = implode('|', [$one->from, $one->key, $one->text]);

            if (! $asked->offsetExists($its)) {
                $asked[$its] = $this->whyNotThis($who, $one);
            }

            if ($asked[$its] !== null) {
                return $asked[$its];
            }
        }

        return null;
    }

    public function whyNotThis(Knowledge $who, AskedWord $word): ?string
    {
        return match ($word->from) {
            AskedWord::PROFILE => $this->isPublicNow($who, $word) ? null : self::NOT_PUBLIC,
            AskedWord::PLACE => Vocabulary::knows($word) ? $this->whyNotPlace($who, (string) $word->key) : self::NOT_PUBLIC,
            AskedWord::VOCABULARY => Vocabulary::knows($word) ? null : self::NOT_PUBLIC,
            default => $this->whyNotTyped($who, $word->text),
        };
    }

    /** Words a person typed. */
    public function whyNotTyped(Knowledge $who, string $text): ?string
    {
        $since = $this->today->of($who->company);
        $public = array_map(static fn (PublicTerm $one): string => $one->term, self::publicTerms($who, $since));

        return match (true) {
            ReadWords::of($text)->isEmpty() => self::NOTHING,
            mb_strlen($text) > self::LONGEST => self::TOO_LONG,
            FigureInWords::saysWhereToWrite($text) => self::CONTACT,
            FigureInWords::holds($text, array_map(static fn (string $one): string => ReadWords::of($one)->text, $public)) => self::FIGURE,
            $this->holdsAPrivateName($who, $since, NameInText::folded($text), self::folded($public)) => self::PRIVATE_NAME,
            default => null,
        };
    }

    /** A market that is planned and not marked as public is a plan, also where somebody picks it from a list. */
    public function whyNotPlace(Knowledge $who, string $country): ?string
    {
        return in_array($country, self::plannedPlaces($who, $this->today->of($who->company)), true) ? self::NOT_PUBLIC : null;
    }

    /**
     * An address somebody typed. Its host and its path are what the site calls itself and its pages, and what stands
     * behind the question mark was put there by whoever asks: that is held against the same rules as words.
     */
    public function whyNotAddress(Knowledge $who, string $address): ?string
    {
        $public = Address::of($address);

        if ($public === null) {
            return 'address_not_public';
        }

        [$path, $query] = array_pad(explode('?', $public->path, 2), 2, '');
        $host = idn_to_utf8($public->host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $public->host;
        $path = self::decoded($path);
        $asked = [];

        foreach (array_filter(preg_split('/[&;]/', $query) ?: [], static fn (string $one): bool => $one !== '') as $one) {
            [$name, $value] = array_map(self::decoded(...), array_pad(explode('=', strtr($one, '+', ' '), 2), 2, ''));
            $asked[] = [$name, $value];
        }

        $since = $this->today->of($who->company);
        $public = self::folded(array_map(static fn (PublicTerm $one): string => $one->term, self::publicTerms($who, $since)));
        $said = implode(' | ', array_map(static fn (array $one): string => implode(' ', $one), $asked));

        return match (true) {
            preg_match('/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]/u', $path) === 1, array_any($asked, static fn (array $one): bool => FigureInWords::saysWhereToWrite($one[1])) => self::CONTACT,
            array_any($asked, self::saysAFigure(...)) => self::FIGURE,
            $this->holdsAPrivateName($who, $since, NameInText::folded($said), $public), $this->namesSomebody($who, $since, $host, $path, $public) => self::PRIVATE_NAME,
            default => null,
        };
    }

    /** What an address says once every sign in it is read. Some are written in signs of signs. */
    private static function decoded(string $written): string
    {
        for ($turn = 0; $turn < self::TURNS && ($read = rawurldecode($written)) !== $written; $turn++) {
            $written = $read;
        }

        return mb_scrub($written, 'UTF-8');
    }

    /** @param  array{0: string, 1: string}  $asked  a name and its value */
    private static function saysAFigure(array $asked): bool
    {
        return preg_match(self::COUNTS_BY, trim($asked[0], ' []')) === 1 && ! str_contains(trim($asked[1]), ' ')
            ? FigureInWords::holdsAnAmount($asked[1])
            : FigureInWords::holds(implode(' ', $asked));
    }

    private function isPublicNow(Knowledge $who, AskedWord $word): bool
    {
        return array_any(self::publicTerms($who, $this->today->of($who->company)), static fn (PublicTerm $one): bool => $one->statementKey === $word->key && $one->term === $word->text);
    }

    /**
     * What was typed stops where it holds a name that is not public, is in the books or on record, or is another company of the owner.
     *
     * @param  array<string, list<Statement>>  $since
     * @param  list<string>  $public  folded
     */
    private function holdsAPrivateName(Knowledge $who, array $since, string $text, array $public): bool
    {
        if ($text === '') {
            return false;
        }

        if ($this->holdsAPrivateStatement($who, $since, $text, $public) || self::holdsAPlannedPlace($who, $since, $text) || $this->namesAnotherCompany($who, $text, $public)) {
            return true;
        }

        [$open, $common] = [[...$public, ...$this->namesKnownOutside($who)], [...Vocabulary::everyWord(), ...explode(' ', implode(' ', $public))]];

        return $this->isInTheBooks($who, fn (): bool => $this->books->areIn($text, $open, $common) || $this->books->arePeopleIn($text, $open)) || $this->registers->isNamedIn($who->company, $text, $open, $common);
    }

    /**
     * The same of what a site calls itself and its pages.
     *
     * @param  array<string, list<Statement>>  $since
     * @param  list<string>  $public
     */
    private function namesSomebody(Knowledge $who, array $since, string $host, string $path, array $public): bool
    {
        $text = NameInText::folded($host.' '.$path);

        if ($this->holdsAPrivateStatement($who, $since, $text, $public) || $this->namesAnotherCompany($who, $text, $public)) {
            return true;
        }

        $open = [...$public, ...$this->namesKnownOutside($who)];

        return $this->isInTheBooks($who, fn (): bool => $this->books->areInAddress($text, PublicPlace::of('https://'.$host)->site ?? $host, $open) || $this->books->arePeopleIn($text, $open)) || $this->registers->isAPersonNamedIn($who->company, $text, $open);
    }

    /**
     * Asked over every book of the company, also those whoever asks may not open: a name they do not know leaves no better for it.
     *
     * @param  \Closure(): bool  $ask
     */
    private function isInTheBooks(Knowledge $who, \Closure $ask): bool
    {
        return $this->companies->runOver(CompanyAuthority::companiesBehind((int) $who->company->id), $ask);
    }

    /**
     * @param  array<string, list<Statement>>  $since
     * @param  list<string>  $public
     */
    private function holdsAPrivateStatement(Knowledge $who, array $since, string $text, array $public): bool
    {
        foreach (self::HOLD_NAMES as $section) {
            foreach ([...$who->section($section), ...$since[$section] ?? []] as $one) {
                if (! $one->isPublic && self::isSaidIn($text, $one, $public)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param  list<string>  $public */
    private static function isSaidIn(string $text, Statement $one, array $public): bool
    {
        foreach (self::textsOf($one) as $said) {
            $private = NameInText::folded($said);
            $words = explode(' ', $private);

            if (mb_strlen($private) < 3) {
                continue;
            }

            for ($at = 0; $at === 0 || $at + self::IN_A_ROW <= count($words); $at++) {
                if (NameInText::stands($text, count($words) <= self::IN_A_ROW ? $private : implode(' ', array_slice($words, $at, self::IN_A_ROW)), $public)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> the names and sentences of a statement, not its codes */
    private static function textsOf(Statement $one): array
    {
        if (is_string($one->value)) {
            // `identity` holds codes as well: a country, a currency, a form.
            return str_starts_with($one->key, 'country') || mb_strlen($one->value) < 4 ? [] : [$one->value];
        }

        return is_array($one->value) ? array_values(array_filter(array_map(static fn (string $key): mixed => $one->value[$key] ?? null, ['name', 'name_ar', 'text']), is_string(...))) : [];
    }

    /** @param  array<string, list<Statement>>  $since */
    private static function holdsAPlannedPlace(Knowledge $who, array $since, string $text): bool
    {
        return array_any(self::plannedPlaces($who, $since), static fn (string $country): bool => array_any(Vocabulary::namesOfPlace($country), static fn (string $name): bool => NameInText::stands($text, $name)));
    }

    /**
     * @param  array<string, list<Statement>>  $since
     * @return list<string> countries the company plans to go to and has said so to nobody
     */
    private static function plannedPlaces(Knowledge $who, array $since): array
    {
        [$open, $planned] = [[], []];

        foreach ([...$who->section(Section::MARKETS), ...$since[Section::MARKETS] ?? []] as $one) {
            $country = is_array($one->value) && is_string($one->value['country'] ?? null) ? strtoupper($one->value['country']) : null;

            if ($country !== null) {
                $isPlan = ! $one->isPublic && ($one->value['state'] ?? null) === 'planned';
                [$open, $planned] = $isPlan ? [$open, [...$planned, $country]] : [[...$open, $country], $planned];
            }
        }

        return array_values(array_diff(array_unique($planned), $open));
    }

    /**
     * What the approved version marks as public and nobody has taken back since.
     *
     * @param  array<string, list<Statement>>  $since  what the company says of itself today, which the version approved last may not say yet
     * @return list<PublicTerm>
     */
    private static function publicTerms(Knowledge $who, array $since): array
    {
        return array_values(array_filter([...$who->publicTerms('ar'), ...$who->publicTerms('en')], static fn (PublicTerm $term): bool => ! array_any(
            $since[$term->section] ?? [], static fn (Statement $one): bool => ! $one->isPublic && $one->standing !== Standing::CONFLICTING && $one->key === $term->statementKey && $one->market === $term->market,
        )));
    }

    /**
     * Another company of the owner. It is asked over all of them, because whoever does not hold one must not learn from
     * its name that it is there, and lets it out as easily as somebody who does. Yes or no comes out.
     *
     * @param  list<string>  $public
     */
    private function namesAnotherCompany(Knowledge $who, string $text, array $public): bool
    {
        return $this->entities->runUnscoped(static fn (): bool => LegalEntity::query()->whereKeyNot($who->company->id)->get(['id', 'name', 'name_ar', 'short_name'])
            ->contains(static fn (LegalEntity $one): bool => array_any(array_filter([$one->name, $one->name_ar, $one->short_name]), static fn (string $name): bool => array_any(
                NameInText::formsOf($name), static fn (string $form): bool => mb_strlen($form) > 3 && NameInText::stands($text, $form, $public),
            ))));
    }

    /**
     * Somebody with an address of their own in the book of parties was found on the public web, and naming them tells nothing.
     *
     * @return list<string>
     */
    private function namesKnownOutside(Knowledge $who): array
    {
        return self::folded(StrategyParty::query()->where('legal_entity_id', $who->company->id)->whereNotNull('address')->get(['name', 'name_ar', 'aliases'])
            ->flatMap(static fn (StrategyParty $one): array => array_values(array_filter([$one->name, $one->name_ar, ...$one->aliases], is_string(...))))->all());
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function folded(array $names): array
    {
        return array_values(array_unique(array_filter(array_map(NameInText::folded(...), $names))));
    }
}
