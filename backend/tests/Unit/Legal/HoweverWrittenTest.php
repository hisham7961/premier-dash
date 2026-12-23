<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Documents\Reading\HoweverWritten;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Where a passage stands in the words of a paper, whichever way the paper writes it.
 *
 * The web and the phone mark the same places before a copy is made: `redaction.test.mjs` and
 * `redaction_test.dart` read the same list.
 */
final class HoweverWrittenTest extends TestCase
{
    /**
     * @param  list<string>  $passages
     * @param  list<int>  $found  how often each stands there
     */
    #[Test]
    #[DataProvider('cases')]
    public function a_passage_is_found_however_the_paper_writes_it(string $words, array $passages, array $found, string $left): void
    {
        $read = HoweverWritten::of($words);
        $places = array_map($read->placesOf(...), $passages);

        self::assertSame($found, array_map(count(...), $places));
        self::assertSame($left, $read->without(array_merge(...$places)));
        self::assertSame(array_sum($found) > 0, $read->says($passages));
        self::assertFalse(HoweverWritten::of($left)->says($passages), 'what is left says none of them');
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: list<int>, 3: string}> */
    public static function cases(): array
    {
        return array_column(array_map(
            static fn (array $case): array => ['name' => $case['name'], 'given' => [$case['words'], $case['passages'], $case['found'], $case['left']]],
            self::given()['cases'],
        ), 'given', 'name');
    }

    /** A letter drawn in a circle, at full width or as it stands within an Arabic word is that letter. */
    #[Test]
    public function every_other_form_of_a_letter_is_the_plain_one(): void
    {
        $wrong = [];

        foreach (self::given()['letters'] as $first => $forms) {
            $code = (int) hexdec((string) $first);

            foreach (explode(' ', $forms) as $form) {
                [$plain, $times] = preg_match('/^(.+)\*(\d+)$/u', $form, $said) === 1 ? [$said[1], (int) $said[2]] : [$form, 1];
                $plain = $plain === '∅' ? '' : str_replace('␣', ' ', $plain);

                for ($last = $code + $times; $code < $last; $code++) {
                    $one = mb_chr($code);
                    // Two of them, because one letter is too few to be looked for. One that is no letter stands between two.
                    [$words, $passage] = $plain === '' ? ['a'.$one.'b', 'ab'] : [$one.$one, $plain.$plain];

                    if (! HoweverWritten::of($words)->says([$passage]) || ($plain !== '' && ! HoweverWritten::of($passage)->says([$words]))) {
                        $wrong[] = sprintf('U+%04X is not read as "%s"', $code, $plain);
                    }
                }
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    public function what_would_stand_everywhere_is_too_short(): void
    {
        self::assertSame(
            [true, true, true, false, false],
            array_map(HoweverWritten::isTooShort(...), [' a ', 'مُ', "\u{AD}\u{200B}ـ", 'من', '§1']),
        );
    }

    /**
     * What is read out of a printed file is not what was put in it, letter for letter: Arabic comes in the
     * order it was drawn, and a line ends wherever two letters were moved together.
     */
    #[Test]
    public function a_printed_file_is_asked_for_what_was_taken_out_whichever_way_it_reads(): void
    {
        $given = HoweverWritten::of("Made for █████ and T. Rade. There are a number of men.\nإلى █████ من شركة أخرى");
        $passages = ['Example Trading', 'area', 'شركة أمثلة', 'علي'];
        $kept = "Made for █████ and T\n. Rade. Ther\ne are a number of men.\nىﺮﺧأ ﺔﻛﺮﺷ ﻦﻣ █████ ﻰﻟإ";

        self::assertFalse(HoweverWritten::of($kept)->saysMoreOf($passages, $given));

        foreach (["Ex\nample T\nrading", 'E.X.A.M.P.L.E trading', 'an a-r-e-a', 'ﺔﻠﺜﻣأ ﺔﻛﺮﺷ', 'شركة أمثلة', 'ﻲﻠﻋ'] as $more) {
            self::assertTrue(HoweverWritten::of($kept."\n".$more)->saysMoreOf($passages, $given), $more);
        }
    }

    /** @return array{letters: array<string, string>, cases: list<array{name: string, words: string, passages: list<string>, found: list<int>, left: string}>} */
    private static function given(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/passages.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
