<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\LooksForAFigure;

/**
 * A test that looks for a short figure in an answer leaves the ids of the records out of the search.
 *
 * The ids of a run go on from one test to the next. One of them spells any figure of three or four digits
 * sooner or later, and then a test that passes alone fails beside the others for a reason nobody finds.
 */
final class ShortFiguresInAnswersTest extends TestCase
{
    use LooksForAFigure;

    /** Searched as they stand: a sentence, a title or a file for people, and no id in it. */
    private const WITHOUT_IDS = [
        '$notice->title.$notice->body',
        '$file)',
        "implode(' ', \$answer->unverifiedFigures)",
        '$scrubbed)',
        '(string) $group->title',
        "(string) \$diagnosis['odoo_message']",
    ];

    #[Test]
    public function no_test_takes_an_id_for_the_figure_it_looks_for(): void
    {
        $byChance = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/Feature', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            foreach (self::searches((string) file_get_contents($file->getPathname())) as [$line, $figure]) {
                $byChance[] = $file->getFilename().':'.$line.' looks for '.$figure;
            }
        }

        self::assertSame([], $byChance, 'Ask `assertFigureNowhere()` instead, or name what is searched in WITHOUT_IDS.');
    }

    #[Test]
    public function the_check_sees_a_search_through_a_whole_answer(): void
    {
        self::assertSame([[1, '750']], self::searches('<?php self::assertStringNotContainsString(\'750\', $answer->getContent());'));
        self::assertSame([[2, '15']], self::searches("<?php\n\$this->assertStringNotContainsString('15', (string) json_encode(\$row), 'said');"));
        self::assertSame([], self::searches('<?php self::assertStringNotContainsString(\'750.000\', $answer->getContent());'), 'An id has no decimals.');
        self::assertSame([[1, '4321|777']], self::searches('<?php self::assertDoesNotMatchRegularExpression(\'/4321|777/\', (string) $answer->getContent(), $address);'));
        self::assertSame([], self::searches('<?php self::assertDoesNotMatchRegularExpression(\'/75\d/\', $answer->getContent());'), 'A pattern of more than figures says itself what it leaves out.');
        self::assertSame([], self::searches('<?php self::assertStringNotContainsString(\'4821\', (string) $group->title);'));
    }

    /** @return iterable<string, array{string}> */
    public static function whereAFigureCanStand(): iterable
    {
        yield 'as a value' => ['{"amount": {"value": "750.000"}}'];
        yield 'as a number' => ['{"amount": 750}'];
        yield 'with an id in its name but its end' => ['{"paid": "750", "idle": 1}'];
        yield 'inside a sentence' => ['{"detail": "750 KWD is owed on case 12."}'];
        yield 'in a list' => ['[["KWD", "750"]]'];
        yield 'in a column of JSON' => ['[{"changes": "{\"amount\": {\"from\": null, \"to\": \"750\"}}"}]'];
        yield 'in the number of a document' => ['{"document": "INV/750"}'];
        yield 'beside the address of a person' => ['{"detail": "test1@premier-dash.test wrote 750 KWD."}'];
        yield 'beside the name of a person' => ['{"detail": "Test User 12 wrote 750 KWD."}'];
        yield 'behind a hyphen in the number of a document' => ['{"document": "inv-750"}'];
        yield 'behind a word in an address' => ['{"link": "/enterprise/search?amount-750"}'];
        yield 'behind the name of a matter' => ['{"detail": "enterprise.account: 750 KWD"}'];
        yield 'from one figure to another' => ['{"between": "paid:750-900"}'];
        yield 'in text' => ['Amount;750'];
    }

    #[Test]
    #[DataProvider('whereAFigureCanStand')]
    public function a_figure_is_still_found_wherever_it_can_stand(string $answer): void
    {
        self::assertStringContainsString('750', self::withoutRecordNumbers($answer));
        self::assertStringContainsString('750', self::withoutRecordNumbers(json_decode($answer, true) ?? $answer));
    }

    #[Test]
    public function what_tells_records_apart_is_not_searched(): void
    {
        self::assertFigureNowhere('750', [
            'id' => 1750, 'company_id' => '27501', 'company_ids' => [7500, 7501], 'source' => ['type' => 'invoice', 'id' => 750],
            'link' => '/legal/entities/1750/books?company=7502', 'url' => 'https://files.example/exports/750',
            'seal' => '1750/27501/0d8f269d:'.str_repeat('750a', 16),
            'digest' => str_repeat('750a', 16), 'token' => '75075075-7507-4750-8750-750750750750', 'subject' => 'case:1750',
            'by_entity' => ['1750' => ['name' => 'Synthetic One'], '1751' => ['name' => 'Synthetic Two']],
            'context' => '{"legal_entity_id": 1750, "governance_act_id": 7503}',
            'actor_label' => 'test1750@premier-dash.test', 'said' => 'Asked by test750@premier-dash.test.',
            'key' => 'enterprise.account:750-2750', 'opens' => '/enterprise/tower/alerts/enterprise.account-750?entity=1750',
            'requested_by' => 'Test User 1750', 'asked' => 'Asked by Test User 7502 on the first day.',
        ]);
    }

    /** @return list<array{0: int, 1: string}> the line and the figure of each search that an id could answer */
    private static function searches(string $code): array
    {
        // Looked for by itself, or as one of several in a pattern of nothing but figures.
        $ways = "/assertStringNotContainsString\\(\\s*'(\\d{1,4})',\\s*(.*)|assertDoesNotMatchRegularExpression\\(\\s*'\\/(\\d{1,4}(?:\\|\\d{1,4})*)\\/',\\s*(.*)/";
        preg_match_all($ways, $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $searches = [];

        foreach ($found as $one) {
            [$figure, $through] = ($one[3][0] ?? '') !== '' ? [$one[3][0], $one[4][0]] : [$one[1][0], $one[2][0]];
            $named = array_filter(self::WITHOUT_IDS, static fn (string $name): bool => str_starts_with($through, $name));

            if ($named === []) {
                $searches[] = [substr_count($code, "\n", 0, $one[0][1]) + 1, $figure];
            }
        }

        return $searches;
    }
}
