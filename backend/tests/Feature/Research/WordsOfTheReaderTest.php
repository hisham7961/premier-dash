<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Access\WhoPays;
use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Languages\Translations;
use App\Domain\Research\Observation;
use App\Domain\Research\PageRead;
use App\Domain\Research\Search\SearchWhy;
use App\Domain\Research\SourceKind;
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use App\Models\ResearchPage;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/** Whatever the reader can say has a sentence in both languages, and no sentence is left over. */
final class WordsOfTheReaderTest extends TestCase
{
    #[Test]
    public function every_code_has_its_words(): void
    {
        $constants = static fn (string $class): array => array_values(array_filter((new ReflectionClass($class))->getConstants(), is_string(...)));
        $of = $constants(Observation::class);
        $natures = [Observation::FACT, Observation::STATEMENT, Observation::CLAIM, Observation::OPINION, Observation::MEASUREMENT, Observation::ESTIMATE];
        $doubts = [Observation::SHOWS_ANOTHER_PRICE, Observation::FAR_FROM_BEFORE, Observation::SAID_TWICE_DIFFERENTLY, Observation::WITHOUT_TAX];
        self::assertCount(count($of) - 8, [...$natures, ...$doubts], 'a new nature or doubt needs a word, a new method a place in this sum');

        $codes = [
            'states' => [...$constants(PageRead::class), ResearchPage::MOVED],
            'why' => $constants(Why::class),
            'search' => [...array_diff($constants(SearchWhy::class), $constants(WhoPays::class)), ...$constants(WhoPays::class), Translations::NO_MODEL, Translations::NOTHING_LEFT, Translations::FIGURES_CHANGED],
            'used_up' => $constants(Allowance::class),
            'kinds' => SourceKind::all(),
            'limits' => array_values(array_unique(array_merge(...array_map(SourceKind::limitsOf(...), SourceKind::all())))),
            'signs' => $constants(Extracted::class),
            'doubts' => $doubts,
            'standings' => [ResearchHost::OPEN, ResearchHost::PAUSED, ResearchHost::EXCLUDED],
            'closed_because' => ResearchHost::REASONS,
            'natures' => $natures,
        ];

        foreach (['en', 'ar'] as $language) {
            $words = require lang_path($language.'/strategy_fetch.php');
            self::assertSame(array_keys($codes), array_values(array_intersect(array_keys($codes), array_keys($words))), $language);

            foreach ($codes as $group => $all) {
                self::assertEqualsCanonicalizing($all, array_keys($words[$group]), $language.' '.$group);
            }
        }
    }
}
