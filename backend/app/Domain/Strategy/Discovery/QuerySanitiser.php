<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Business\NamesInTheBooks;
use App\Domain\Research\Way\Address;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\PublicTerm;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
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

    private const MONEY = 'usd|eur|gbp|kwd|sar|aed|qar|bhd|omr|egp|jod|dollars?|dinars?|riyals?|dirhams?|دولار|دينار|ريال|درهم|جنيه|يورو|percent|million|thousand|بالمئه|بالمائه|مليون|الف';

    public function __construct(private NamesInTheBooks $books, private LegalEntityContext $entities, private CompanyContext $companies) {}

    public function whyNot(Knowledge $who, Question $question): ?string
    {
        $words = $question->words();

        if ($question->parts === [] || $words === '') {
            return self::NOTHING;
        }

        if (mb_strlen($words) > self::LONGEST) {
            return self::TOO_LONG;
        }

        foreach ($question->parts as $one) {
            $why = $this->whyNotThis($who, $one);

            if ($why !== null) {
                return $why;
            }
        }

        return null;
    }

    public function whyNotThis(Knowledge $who, AskedWord $word): ?string
    {
        return match ($word->from) {
            AskedWord::PROFILE => $this->isPublicNow($who, $word) ? null : self::NOT_PUBLIC,
            AskedWord::PLACE, AskedWord::VOCABULARY => Vocabulary::knows($word) ? null : self::NOT_PUBLIC,
            default => $this->whyNotTyped($who, $word->text),
        };
    }

    /** Words a person typed. */
    public function whyNotTyped(Knowledge $who, string $text): ?string
    {
        $read = ReadWords::of($text);

        return match (true) {
            $read->isEmpty() => self::NOTHING,
            mb_strlen($text) > self::LONGEST => self::TOO_LONG,
            preg_match('/@|https?:|www\.|\+\d/i', $text) === 1 => self::CONTACT,
            $this->holdsAFigure($who, $read->text) => self::FIGURE,
            $this->holdsAPrivateName($who, $read) => self::PRIVATE_NAME,
            default => null,
        };
    }

    /** An address somebody typed. The numbers in one are how a site counts, and a name in it leaves like a word does. */
    public function whyNotAddress(Knowledge $who, string $address): ?string
    {
        $public = Address::of($address);

        if ($public === null) {
            return 'address_not_public';
        }

        $parts = parse_url($public->url);
        $said = (string) preg_replace('/[^\p{L}\p{N}@.]+/u', ' ', rawurldecode(($parts['path'] ?? '').' '.($parts['query'] ?? '')));

        return match (true) {
            isset($parts['user']) || str_contains($said, '@') => self::CONTACT,
            $this->holdsAPrivateName($who, ReadWords::of($said)) => self::PRIVATE_NAME,
            default => null,
        };
    }

    private function isPublicNow(Knowledge $who, AskedWord $word): bool
    {
        foreach (['ar', 'en'] as $language) {
            foreach ($who->publicTerms($language) as $term) {
                if ($term->statementKey === $word->key && $term->term === $word->text) {
                    return true;
                }
            }
        }

        return false;
    }

    /** An amount, a share, a quantity or a long number. A number that belongs to a public name, or to a model such as S24, is part of a name. */
    private function holdsAFigure(Knowledge $who, string $text): bool
    {
        foreach ($this->publicNames($who) as $name) {
            $text = str_replace($name, ' ', $text);
        }

        return preg_match('/\d[\d.,]*\s*(?:%|٪|[$€£]|(?:'.self::MONEY.')\b)|(?:[$€£]|\b(?:'.self::MONEY.'))\s*\d|(?<![\p{L}\d])\d[\d.,]{2,}(?![\p{L}])/iu', $text) === 1;
    }

    private function holdsAPrivateName(Knowledge $who, ReadWords $read): bool
    {
        $public = $this->publicNames($who);

        if (in_array($read->text, $public, true)) {
            return false;
        }

        // What is public is taken out first, so that a private name inside a public one holds nobody up.
        $rest = $read->without($public);

        foreach (self::HOLD_NAMES as $section) {
            foreach ($who->section($section) as $one) {
                if (! $one->isPublic && $this->isSaidIn($rest, $one)) {
                    return true;
                }
            }
        }

        return ! $rest->isEmpty()
            && ($this->namesAnotherCompany($who, $rest) || ($this->isInTheBooks($who, $rest) && ! $this->isKnownOutside($who, $rest)));
    }

    /** Asked over every book of the company, also those whoever asks may not open: a name they do not know leaves no better for it. */
    private function isInTheBooks(Knowledge $who, ReadWords $text): bool
    {
        return $this->companies->runOver(CompanyAuthority::companiesBehind((int) $who->company->id), fn (): bool => $this->books->areIn($text->text));
    }

    private function isSaidIn(ReadWords $text, Statement $one): bool
    {
        foreach (self::textsOf($one) as $said) {
            $private = ReadWords::of($said);

            if (mb_strlen($private->text) < 3) {
                continue;
            }

            if (count($private->words) <= self::IN_A_ROW ? $text->holds($private->text) : $text->sharesARow($private, self::IN_A_ROW)) {
                return true;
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

    /** Another company of whoever asks. Unattended there is nobody, and nothing typed is sent that a person was not asked about first. */
    private function namesAnotherCompany(Knowledge $who, ReadWords $text): bool
    {
        $reader = $this->entities->user();

        return $reader !== null && $this->entities->runOverGranted($reader, static function () use ($who, $text): bool {
            foreach (LegalEntity::query()->whereKeyNot($who->company->id)->get() as $company) {
                foreach (['ar', 'en'] as $language) {
                    if ($text->holds(ReadWords::of($company->displayName($language))->text)) {
                        return true;
                    }
                }
            }

            return false;
        });
    }

    /** Somebody with an address of their own in the book of parties was found on the public web, and naming them tells nothing. */
    private function isKnownOutside(Knowledge $who, ReadWords $text): bool
    {
        return StrategyParty::query()->where('legal_entity_id', $who->company->id)->whereNotNull('address')->get(['name', 'name_ar', 'aliases'])
            ->contains(static fn (StrategyParty $one): bool => array_filter([$one->name, $one->name_ar, ...$one->aliases], static fn (?string $name): bool => $name !== null && $text->holds(ReadWords::of($name)->text)) !== []);
    }

    /** @return list<string> as they are compared, the longest first */
    private function publicNames(Knowledge $who): array
    {
        $names = array_map(static fn (PublicTerm $one): string => ReadWords::of($one->term)->text, [...$who->publicTerms('ar'), ...$who->publicTerms('en')]);
        usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return array_values(array_unique(array_filter($names)));
    }
}
