<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\Reorder\LeadTime;
use App\Domain\Intelligence\Reorder\LeadTimeReader;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two documents and one engine, on the question of which supplier wait governs.
 *
 * `docs/v3/REQUIREMENTS.md` §34 said the supplier wait *is* the entered lead time, "because the
 * owner has not said whether the measured one should replace it". `docs/v3/SMART_REORDER.md` §3
 * says "A measured wait always beats an entered one: the owner's figure is a stand-in for evidence,
 * not an override of it." `LeadTimeReader` agrees with the second: it returns a measured lead time
 * as soon as a product has enough paired observations, and reaches the entered figure only after
 * both measured sets come back empty.
 *
 * So the completion row described a state the code had already left, and the document it cited for
 * authority said the reverse. A reader could take either sentence as the answer, which means the
 * repository had no answer.
 *
 * `LeadTimeTest::a_measured_wait_beats_an_entered_one()` pins the behaviour. This pins the two
 * documents to it, so changing the precedence means changing all three and a prose edit cannot
 * quietly disagree with the engine again.
 */
final class ReorderDocumentConsistencyTest extends TestCase
{
    #[Test]
    public function the_engine_prefers_a_measured_wait_to_an_entered_one(): void
    {
        // Read from the source rather than from a seeded fixture, because what is being held here
        // is the ORDER of the branches, which is the thing the two sentences disagreed about.
        // `LeadTimeTest` seeds the fixture and asserts the figure.
        $source = (string) File::get((new \ReflectionClass(LeadTimeReader::class))->getFileName());

        $measured = strpos($source, 'LeadTime::MEASURED_PRODUCT');
        $configured = strpos($source, 'LeadTime::configured(');

        $this->assertIsInt($measured, 'LeadTimeReader no longer returns a measured lead time');
        $this->assertIsInt($configured, 'LeadTimeReader no longer falls back to an entered one');

        $this->assertLessThan(
            $configured,
            $measured,
            'LeadTimeReader reaches the entered lead time before the measured one. If that is the '
            .'intended precedence it is a behavioural change, and both REQUIREMENTS.md §34 and '
            .'SMART_REORDER.md §3 have to say so.',
        );

        // And the vocabulary the two documents talk about still exists.
        $this->assertSame('measured_for_this_product', LeadTime::MEASURED_PRODUCT);
    }

    #[Test]
    public function both_documents_say_the_measured_wait_governs(): void
    {
        $reorder = (string) File::get(base_path('../docs/v3/SMART_REORDER.md'));
        $requirements = (string) File::get(base_path('../docs/v3/REQUIREMENTS.md'));

        $this->assertStringContainsString(
            'A measured wait always beats an entered one',
            $reorder,
            'SMART_REORDER.md §3 no longer states the precedence the engine implements.',
        );

        $row = $this->rowFor($requirements, '| 34 |');

        $this->assertStringContainsString(
            'measured wait beats an entered one',
            $row,
            "REQUIREMENTS.md §34 does not state the precedence SMART_REORDER.md §3 and\n"
            .'`LeadTimeReader` both implement.',
        );

        // The sentence that was there, which said the opposite of both.
        $this->assertStringNotContainsString(
            'supplier wait is the entered lead time, because the owner has not said',
            $requirements,
            'REQUIREMENTS.md §34 has gone back to claiming the entered lead time governs.',
        );
    }

    /** One row of a markdown table, found by its leading cell. */
    private function rowFor(string $document, string $leading): string
    {
        foreach (explode("\n", $document) as $line) {
            if (str_starts_with($line, $leading)) {
                return $line;
            }
        }

        self::fail('no row beginning "'.$leading.'" in the document');
    }
}
