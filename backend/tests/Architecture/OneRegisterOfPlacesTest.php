<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ResourceBundle;

/**
 * There is one register of places, and the screens keep none of their own.
 *
 * A place that has law on record is a row somebody set up, with its authorities, and every record of the
 * centre names it by its number: `JurisdictionRetentionTest` holds that the database knows no other
 * number, and `NoHardcodedCountryRuleTest` that the server compares no country. This holds the two
 * clients to the same. A screen that asks whether a company is in a certain country shows something for
 * that country for ever, whatever the register and the approved rules say of it.
 *
 * What a country is called is another thing. The names of all of them stand in one file of each client
 * for whoever has to choose one, and say nothing about whether anybody looked at its law.
 */
final class OneRegisterOfPlacesTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    private const CLIENTS = [
        'backend/resources/js' => ['js', 'vue'],
        'mobile/lib' => ['dart'],
    ];

    /** Where countries are named so that one can be chosen or read. */
    private const NAMES_OF_COUNTRIES = [
        'backend/resources/js/lib/countries.js',
        'mobile/lib/l10n/countries.dart',
        'mobile/lib/l10n/country_names.dart',
    ];

    /** As many countries as one file may name before it is a list of them. */
    private const A_FEW = 5;

    #[Test]
    public function no_screen_asks_which_country_it_is(): void
    {
        $asks = [];

        foreach (self::screens() as $path => $source) {
            foreach (self::comparisonsIn($source) as $one) {
                $asks[] = $path.': '.$one;
            }
        }

        self::assertSame([], $asks, "A screen compares a country. Have the server say what it stands for:\n".implode("\n", $asks));
    }

    #[Test]
    public function the_countries_of_the_world_are_listed_in_one_place_of_each_client(): void
    {
        $lists = [];

        foreach (self::screens() as $path => $source) {
            if (count(self::countriesIn($source)) > self::A_FEW) {
                $lists[] = $path;
            }
        }

        sort($lists);
        self::assertSame(self::NAMES_OF_COUNTRIES, $lists, 'A screen keeps a list of countries of its own. The places the centre knows come from the register, and the names of countries from here.');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function written(): iterable
    {
        yield 'one country, compared' => ["entity.country_code === 'US'", true];
        yield 'the other way round' => ["'KW' == place.code", true];
        yield 'one of several' => ["['AE', 'SA'].includes(entity.country_code)", true];
        yield 'a case of a switch' => ["switch (country) { case 'AE': return rows; }", true];
        yield 'on the phone' => ["if (desk.subject.entity['country_code'] == 'US')", true];

        yield 'two countries of the record itself' => ['partner.country_code === company.country_code', false];
        yield 'nothing chosen yet' => ["form.country_code === ''", false];
        yield 'a word of two letters' => ["row.status === 'OK'", false];
    }

    #[Test]
    #[DataProvider('written')]
    public function a_comparison_is_told_from_a_name(string $source, bool $compares): void
    {
        self::assertSame($compares, self::comparisonsIn($source) !== []);
    }

    // ------------------------------------------------------------------ the reading

    /** @return list<string> */
    private static function comparisonsIn(string $source): array
    {
        $codes = self::codes();
        $of = '[^\n;]{0,60}?(?i:country|jurisdiction|place)[^\n;]{0,60}?';
        $quoted = "['\"](?:{$codes})['\"]";

        preg_match_all("/{$of}[!=]==?\\s*{$quoted}|{$quoted}\\s*[!=]==?{$of}|\\[(?:\\s*{$quoted},?)+\\s*\\]\\.(?:includes|contains){$of}|switch\\s*\\({$of}\\)[^}]*?case\\s+{$quoted}/", $source, $found);

        return array_map(trim(...), $found[0]);
    }

    /** @return list<string> the countries a file writes down, each once */
    private static function countriesIn(string $source): array
    {
        // One in its quotation marks, or a string that is nothing but such codes.
        preg_match_all('/[\'"]((?:'.self::codes().')(?:[ ,]+(?:'.self::codes().'))*)[\'"]/', $source, $found);

        return array_values(array_unique(preg_split('/[ ,]+/', implode(' ', $found[1]), flags: PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** The codes of the countries of the world, from the language data of the server, as part of a pattern. */
    private static function codes(): string
    {
        static $codes = null;

        if ($codes === null) {
            $codes = [];

            foreach (ResourceBundle::create('en', 'ICUDATA-region', true)?->get('Countries') ?? [] as $code => $name) {
                if (preg_match('/^[A-Z]{2}$/', (string) $code) === 1) {
                    $codes[] = (string) $code;
                }
            }

            self::assertGreaterThan(200, count($codes), 'the language data was not found, so this knows no country');
        }

        return implode('|', $codes);
    }

    /** @return array<string, string> */
    private static function screens(): array
    {
        static $found = null;

        if ($found !== null) {
            return $found;
        }

        $found = [];

        foreach (self::CLIENTS as $folder => $kinds) {
            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT.'/'.$folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (in_array($file->getExtension(), $kinds, true)) {
                    $found[substr($file->getPathname(), strlen(self::ROOT) + 1)] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        self::assertGreaterThan(1000, count($found), 'the screens were not found, so this is reading nothing');

        return $found;
    }
}
