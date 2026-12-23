<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Rules\RecordAttribute;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Everything the cross-border code can say has a sentence in both languages, and nothing is worded
 * that no code says. A reason shown as its own key is a reason nobody can act on.
 */
final class CrossBorderSentencesTest extends TestCase
{
    #[Test]
    public function the_two_languages_say_the_same_things(): void
    {
        self::assertSame([], $this->differences(
            require lang_path('en/legal_cross_border.php'), require lang_path('ar/legal_cross_border.php'),
        ));
    }

    #[Test]
    public function every_reason_has_a_sentence_and_every_sentence_a_reason(): void
    {
        $said = require lang_path('en/legal_cross_border.php');
        $code = $this->code();

        // A question left open hands back `['key' => 'the_reason']`.
        preg_match_all("/'key' => '([a-z_]+)'/", $code, $open);

        // A refusal is a key of the list that is filtered, or a list handed back beside a null.
        preg_match_all("/^\\s*'([a-z_]+)' => (?:!|\\\$|\\(|array_|in_array|trim|str_|count|self::|\\w+::)/m", $this->problemLists($code), $listed);
        preg_match_all("/(?:Refusal::because\\(|\\[null, )\\['([a-z_]+)'\\]|\\? \\[\\] : \\['([a-z_]+)'\\]|\\\$problems\\[\\] = '([a-z_]+)'/", $code, $direct);

        $reasons = array_values(array_unique($open[1]));
        $problems = array_values(array_unique(array_filter([...$listed[1], ...$direct[1], ...$direct[2], ...$direct[3]])));

        self::assertGreaterThan(15, count($reasons));
        self::assertGreaterThan(20, count($problems));
        self::assertSame([], array_values(array_diff($reasons, array_keys($said['reasons']))), 'a reason has no sentence');
        self::assertSame([], array_values(array_diff($problems, array_keys($said['problems']))), 'a refusal has no sentence');

        foreach (['reasons', 'problems', 'notes', 'ledgers'] as $group) {
            foreach (array_keys($said[$group]) as $key) {
                // What is said of either side is put together from the side and the rest of the key.
                $word = (string) preg_replace('/^(ours|theirs)_/', '_', (string) $key);

                self::assertMatchesRegularExpression("/['.]{$word}'/", $code, "nothing says {$group}.{$key}");
            }
        }
    }

    /** A field a rule may ask about is named in a sentence whenever it is missing. */
    #[Test]
    public function everything_a_rule_may_ask_about_a_crossing_can_be_named(): void
    {
        $asked = [RecordAttribute::CROSSING, RecordAttribute::PRESENCE, RecordAttribute::PAYMENT];
        $fields = array_filter(RecordAttribute::all(), static fn (string $key): bool => in_array(RecordAttribute::subjectOf($key), $asked, true));

        self::assertNotSame([], $fields);
        self::assertSame([], array_values(array_diff($fields, array_keys((require lang_path('en/legal_cross_border.php'))['fields']))));
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     * @return list<string>
     */
    private function differences(array $one, array $other, string $at = ''): array
    {
        $found = [];

        foreach (array_keys($one + $other) as $key) {
            $path = ltrim($at.'.'.$key, '.');

            if (! isset($one[$key], $other[$key])) {
                $found[] = $path;
            } elseif (is_array($one[$key])) {
                $found = [...$found, ...$this->differences($one[$key], $other[$key], $path)];
            } elseif (substr_count($one[$key], ':names') !== substr_count($other[$key], ':names')) {
                $found[] = $path.' names something in one language only';
            }
        }

        return $found;
    }

    /** Less the matcher, whose words are labels beside a row and are worded by each client. */
    private function code(): string
    {
        $files = [
            ...array_diff(glob(app_path('Domain/Legal/CrossBorder/*.php')) ?: [], [app_path('Domain/Legal/CrossBorder/IntercompanyMatching.php')]),
            // Asks three of the same questions, and is answered in the same sentences.
            app_path('Domain/Legal/Tax/TaxStanding.php'),
            // What the books say of the same dealings.
            app_path('Domain/Legal/Derived/DealingsShown.php'),
            ...glob(app_path('Http/Controllers/Api/V1/Legal/Legal{Crossing,Dealing,Presence,RelatedParty,Intercompany,Arrangement,Treaty,TransferPricing,GroupComparison}Controller.php'), GLOB_BRACE) ?: [],
        ];

        return implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), $files));
    }

    /** The lists of refusals: every `array_keys(array_filter([ … ]))`. */
    private function problemLists(string $code): string
    {
        preg_match_all('/array_keys\(array_filter\(\[(.*?)\n\s*\]\)\)/s', $code, $lists);

        return implode("\n", $lists[1]);
    }
}
