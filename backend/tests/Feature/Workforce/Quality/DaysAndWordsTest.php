<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Workforce\Quality\Checks\IsFreshEnough;
use App\Domain\Workforce\Quality\Checks\WordsKeepToTheFigures;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Gates;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Piece;
use App\Domain\Workforce\Quality\Rule;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\WorkforceDeliverable;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** How old each figure of a result is, and what its text says in words. The office is content with books three days old. */
final class DaysAndWordsTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    #[Test]
    public function a_figure_of_yesterday_does_not_make_an_old_one_fresh(): void
    {
        $look = static fn (array $pieces, array $expects = []): array => [($found = (new IsFreshEnough)->look(self::seen($pieces, $expects)))->state, $found->why, $found->saw];
        $sales = self::figure('net_sales', '2027-07-04');

        self::assertSame([Found::NOTED, 'the_books_are_old', ['latest' => '2027-07-04', 'days' => 3, 'oldest' => '2026-09-01', 'old' => 1]], $look([[$sales, self::figure('stock_value', '2026-09-01')]]));
        // Nor does one part of it do so for another, where both give a figure of the same name.
        self::assertSame([Found::NOTED, 2], [$look([[$sales], [self::figure('net_sales', '2027-06-01'), self::figure('cost', '2027-06-01')]])[0], $look([[$sales], [self::figure('net_sales', '2027-06-01'), self::figure('cost', '2027-06-01')]])[2]['old']]);

        // One month after the other is as recent as the last of them, and a period that is over stands on its last day.
        self::assertSame(Found::PASSED, $look([[self::figure('net_sales', '2027-05-31'), self::figure('net_sales', '2027-06-30'), $sales]])[0]);
        // So is one beside the days before it: they are over, and a comparison is not old for that.
        self::assertSame(Found::PASSED, $look([[self::figure('net_sales.before', '2027-05-31'), $sales]])[0]);
        self::assertSame(Found::NOTED, $look([[self::figure('net_sales.before', '2027-05-31'), self::figure('net_sales', '2027-06-30')]])[0]);
        self::assertSame([Found::PASSED, Found::NOTED], [$look([[self::figure('net_sales', '2026-12-31')]], ['until' => '2026-12-31'])[0], $look([[self::figure('net_sales', '2026-12-31'), self::figure('cost', '2026-11-30')]], ['until' => '2026-12-31'])[0]]);
    }

    #[Test]
    public function an_amount_that_is_written_in_words_is_left_to_a_reader_in_both_languages(): void
    {
        $said = static fn (string $words): array => [($found = (new WordsKeepToTheFigures)->look(self::seen([[self::figure('net_sales', '2027-07-04')]], words: $words)))->state, $found->why];

        foreach ([
            'Sales came to half a million dinars.', 'It rose by forty to fifty per cent.', 'Sales doubled.', 'Half of the stock is old.', 'Costs were three times as high.', 'A quarter of the orders came back.', 'We sold twelve units.',
            'بلغت المبيعات نصف مليون دينار.', 'ارتفعت بنسبة أربعين أو خمسين بالمئة.', 'تضاعفت المبيعات.', 'نصف المخزون قديم.', 'بلغت التكلفة بين مئة ومئتي دينار.', 'بيعت خمس عشرة قطعة.', 'تجاوزت مليون ونصف مليون دينار.', 'وصلت إلى ضعف العام الماضي.',
        ] as $words) {
            self::assertSame([Found::NOTED, 'an_amount_in_words'], $said($words), $words);
        }

        foreach ([
            'Sales came to 100 KWD.', 'Three branches sold most of it.', 'The first half of the year was calm.', 'One of the reasons is the season.', 'It is a double-entry book.',
            'بلغت المبيعات ١٠٠ دينار.', 'ثلاثة فروع باعت أكثرها.', 'كان النصف الأول من السنة هادئاً.', 'هذا أحد الأسباب.', 'تقرير نصف سنوي.',
        ] as $words) {
            self::assertSame([Found::PASSED, null], $said($words), $words);
        }

        // What has one meaning is read as its digits: right where it was measured, and wrong where nobody did.
        foreach (['Sales came to one hundred dinars.', 'Sales came to a hundred KWD.', 'بلغت المبيعات مئة دينار.'] as $words) {
            self::assertSame([Found::PASSED, null], $said($words), $words);
        }

        foreach (['Sales came to five thousand dinars.', 'It rose by twenty five per cent.', 'بلغت المبيعات خمسة آلاف دينار.', 'بلغت المبيعات أربعون ألف دينار.', 'ارتفعت بنسبة عشرين بالمئة.', 'بلغت التكلفة مئتي دينار.', 'تجاوزت مليوني دينار.'] as $words) {
            self::assertSame([Found::FAILED, 'a_number_nobody_measured'], $said($words), $words);
        }

        self::assertSame([Found::FAILED, 'a_number_in_another_currency'], $said('Sales came to one hundred dollars.'));

        // A number nobody measured is still a fault, whatever else is said in words.
        self::assertSame([Found::FAILED, 'a_number_nobody_measured'], $said('Sales doubled to 500 KWD.'));
    }

    #[Test]
    public function routine_work_whose_text_gives_an_amount_in_words_does_not_count_by_the_checks_alone(): void
    {
        $this->openTheQuality();
        $order = $this->done(self::found());
        $made = $this->results($order)->sole();
        $asks = fn (string $words): string => $this->inOffice($this->oursOffice, $this->insider, function () use ($made, $words): string {
            $content = ['words' => ['text' => $words, 'language' => 'en', 'model' => 'invented', 'provider' => 'invented', 'at' => '2027-07-05T00:00:00Z']] + ['figures' => [], 'findings' => [['part' => $made->content['parts'][0]['key'], 'key' => 'calm', 'words' => ['en' => 'It was calm.', 'ar' => 'كان هادئاً.'], 'severity' => 'informational', 'rests_on' => []]]] + $made->content;
            // A result as it was handed over stays: this is another beside it, of which the text alone is looked at.
            $id = DB::table('workforce_deliverables')->insertGetId(['content' => json_encode($content, JSON_THROW_ON_ERROR), 'digest' => WorkResult::read($content)->digest(), 'number' => 1 + (int) WorkforceDeliverable::query()->max('number'), 'state' => 'made', 'settled_at' => null, 'review_id' => null, 'run_id' => null]
                + array_diff_key($made->getRawOriginal(), ['id' => 0]));
            $checked = app(Gates::class)->after($id);
            self::assertTrue($checked->passed, json_encode($checked->checks, JSON_THROW_ON_ERROR));

            return $checked->review;
        });

        self::assertSame(['none', 'person'], [$asks('Sales are told below.'), $asks('Sales came to half a million dinars.')]);
    }

    private static function figure(string $key, string $day): Figure
    {
        return new Figure($key, ['en' => $key, 'ar' => $key], '100.000', 'money', 'KWD', null, $day, 'odoo', null);
    }

    /** @param  list<list<Figure>>  $pieces */
    private static function seen(array $pieces, array $expects = [], ?string $words = null): Inspected
    {
        $both = ['en' => 'Sales', 'ar' => 'المبيعات'];
        $is = new SkillDefinition('sales', 1, $both, $both, ['finance'], [], [], ['reports.view'], 'internal', cost: 'none');

        return new Inspected(array_map(static fn (array $figures): Piece => new Piece('sales', new SkillResult('done', figures: $figures), $is), $pieces), $expects, CarbonImmutable::parse('2027-07-05'), new Rule([], [], 20, 3, 180),
            currencies: ['KWD'], words: $words === null ? null : ['text' => $words, 'language' => 'en']);
    }
}
