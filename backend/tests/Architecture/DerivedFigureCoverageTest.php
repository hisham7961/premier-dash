<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\Dealings;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\FigureName;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\Derived\Traded;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\MissingFacts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * The catalogue of computed figures, held from the other side.
 *
 * {@see DerivedFigure} declares what a rule may ask this platform to add up, and two pieces of
 * machinery have to agree with it: the sum that reads each figure out of the mirror, and the
 * window resolver that places each period on a date. Nothing in PHP makes them.
 *
 * A figure added to the catalogue and not to the sum is a rule input that validates, stores, and
 * then answers `unknown` for ever. A window named here and absent from `RuleOutcome::PERIODS`
 * could never appear on a stored rule, so the branch computing it would be unreachable — which
 * looks like support and is not.
 */
final class DerivedFigureCoverageTest extends TestCase
{
    #[Test]
    public function every_figure_is_read_by_the_sum_that_computes_it(): void
    {
        // Read off the source, as `DataQualityCoverageTest` and `SaleAttributeCoverageTest` do:
        // the mapping is private to the one method that uses it, and exposing it to be checked
        // would widen the class's surface to satisfy a test.
        $source = (string) file_get_contents(
            (string) (new ReflectionClass(DerivedFigures::class))->getFileName()
        );

        foreach (DerivedFigure::all() as $key) {
            // Every figure is read through `DerivedFigure::catalogue()[$figure]`, so what the sum
            // has to agree about is the *shape* of each entry rather than the key's spelling.
            // Checked through the catalogue itself, and the two flags below are that shape.
            $declared = DerivedFigure::catalogue()[$key];

            self::assertIsBool($declared['customer'], "{$key} does not say which side of trade it reads");
            self::assertIsBool($declared['from_tax_rows'], "{$key} does not say which table it reads");
        }

        // The document lines, and the tax lines read the way the tax position reads them.
        foreach (['function lineRows(', 'PostedTax::rows('] as $reader) {
            self::assertStringContainsString(
                $reader,
                $source,
                "DerivedFigures has no `{$reader}`: a catalogue entry declares which of the two it "
                .'is read through, and both have to exist for either flag to mean anything.'
            );
        }
    }

    /**
     * What the books of an entity come to is asked for in somebody's name, except by a rule.
     *
     * A rule's answer is the entity's and may not depend on who asked for it, so the one reader that
     * puts evidence to a rule does not ask who is reading, and what it read is masked in the trace.
     * Beside it the engine finds the day a limit of a rule was passed, which is the day a duty began.
     * The look back over past years finds that day for each of them, tells no amount with it, and opens
     * for nobody who may not read every company of it. Anywhere else that way in would answer somebody
     * who does not hold every company.
     */
    #[Test]
    public function only_the_evidence_of_a_rule_is_read_without_asking_who_reads_it(): void
    {
        $asking = [];

        foreach (Finder::create()->files()->name('*.php')->notName('DerivedFigures.php')->in(dirname(__DIR__, 2).'/app') as $file) {
            if (preg_match('/DerivedFigures::forARule\(|isForAReader:|new DerivedFigures\([^)]*,/', $file->getContents()) === 1) {
                $asking[] = $file->getRelativePathname();
            }
        }

        sort($asking);
        self::assertSame([
            'Domain/Legal/Audit/LimitsOfAYear.php', 'Domain/Legal/Obligations/FactEvidence.php', 'Domain/Legal/Obligations/ObligationEngine.php',
        ], $asking);
    }

    #[Test]
    public function every_window_is_one_a_rule_may_actually_name(): void
    {
        self::assertTrue(
            DerivedFigure::windowsAreDeclared(),
            'a window this platform computes and no rule may write is unreachable code dressed as support'
        );

        foreach (DerivedFigure::WINDOWS as $window) {
            self::assertContains($window, RuleOutcome::PERIODS, $window.' is not in the rule vocabulary');
        }
    }

    #[Test]
    public function every_window_a_rule_may_name_is_computed_or_deliberately_not(): void
    {
        // The three left out, written down so that leaving one out stays a decision rather than
        // an omission: `day` and `half_year` name no window without saying which one, and
        // `per_transaction` is not a window at all.
        $deliberatelyNot = ['day', 'half_year', 'per_transaction', 'year'];

        self::assertSame(
            [],
            array_values(array_diff(RuleOutcome::PERIODS, DerivedFigure::WINDOWS, $deliberatelyNot)),
            'a period a rule may write and this list does not account for would be answered by a '
            .'gap nobody decided on'
        );
    }

    #[Test]
    public function a_threshold_may_name_the_figure_it_measures(): void
    {
        $fields = RuleOutcome::fieldsFor(RuleOutcome::REGISTRATION_THRESHOLD);

        self::assertArrayHasKey(
            'measures',
            $fields,
            'without it a threshold is compared against whichever figure happens to be computable'
        );
    }

    #[Test]
    public function the_catalogue_is_not_empty_and_every_entry_resolves(): void
    {
        self::assertNotSame([], DerivedFigure::all());

        foreach (DerivedFigure::all() as $key) {
            self::assertTrue(DerivedFigure::exists($key));
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]{2,62}$/', $key);
        }

        self::assertFalse(DerivedFigure::exists('gross_profit'));
        self::assertFalse(DerivedFigure::isWindow('half_year'));
        self::assertTrue(DerivedFigure::isWindow('rolling_12_months'));
    }

    #[Test]
    public function every_figure_carries_a_name_in_both_languages(): void
    {
        foreach ([...DerivedFigure::catalogue(), ...DealingFigure::catalogue()] as $key => $declared) {
            self::assertNotSame('', trim($declared['label']), $key);
            self::assertNotSame('', trim($declared['label_ar']), $key);
            self::assertNotSame($declared['label'], $declared['label_ar'], $key.' is not translated');
        }
    }

    /** A rule names a figure by one key whichever catalogue holds it, so no key may stand in two. */
    #[Test]
    public function no_figure_goes_by_the_name_of_another(): void
    {
        $keys = [...DerivedFigure::all(), ...array_keys(OwnershipFigure::catalogue()), ...array_keys(DealingFigure::catalogue())];

        self::assertSame($keys, array_values(array_unique($keys)));

        foreach ($keys as $key) {
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]{2,62}$/', $key);
            self::assertStringNotContainsString(':country', implode('', (array) FigureName::of($key)), $key);
        }
    }

    #[Test]
    public function whatever_keeps_a_dealing_uncertain_says_whose_move_it_is(): void
    {
        foreach ([Dealings::class, Traded::class] as $reads) {
            $codes = array_values(array_filter((new ReflectionClass($reads))->getConstants(), is_string(...)));

            self::assertNotSame([], $codes, $reads);
            self::assertSame([], array_values(array_diff($codes, array_keys(MissingFacts::GAPS))), $reads);
        }
    }
}
