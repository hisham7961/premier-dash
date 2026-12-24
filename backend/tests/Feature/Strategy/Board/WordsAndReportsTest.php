<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\MarketTopic;
use App\Domain\Strategy\Ports\NumbersInWords;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\Words;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\ReportExport;
use App\Models\StrategyBoardWords;
use App\Models\StrategyFind;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use App\Models\StrategyParty;
use App\Models\StrategyRivalChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SitsWithTheBoard;
use Tests\Support\StrategyRecords\Look;
use Tests\Support\StrategyRecords\Markets;
use Tests\Support\StrategyRecords\Presence;
use Tests\Support\StrategyRecords\Rivals;
use Tests\TestCase;

/** What leaves the board as words of a model or as a file, and what is kept back. */
final class WordsAndReportsTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    private const EXPORTS = [P::STRATEGY_EXPORT, P::REPORTS_EXPORT];

    #[Test]
    public function the_words_of_a_model_are_kept_only_where_each_number_in_them_was_given_to_it(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, P::STRATEGY_USE_AI]);
        $session = $this->heard($this->opened());
        $says = function (string $text): void {
            $this->app->bind(PutsIntoWords::class, static fn (): PutsIntoWords => new readonly class($text) implements PutsIntoWords
            {
                public function __construct(private string $text) {}

                public function about(object $finished, User $reader, string $language): ?Words
                {
                    return $this->text === '' ? null : new Words($this->text, $language, 'invented', 'invented', now()->toDateTimeImmutable());
                }
            });
        };
        $ask = fn (): TestResponse => $this->callAs($this->insider, 'POST', $this->at("board-sessions/{$session->id}/words"), ['language' => 'en']);

        $says('');
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['no_words_now']);
        $says('The north leads with 71 points.');
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['words_hold_other_numbers']);
        $this->assertSame(0, StrategyBoardWords::query()->withoutGlobalScopes()->count());
        $says('The north leads with 68.5 points.');
        $ask()->assertCreated()->assertJsonPath('data.text', 'The north leads with 68.5 points.');
        $says('Something else.');
        $ask()->assertOk()->assertJsonPath('data.text', 'The north leads with 68.5 points.');
        $this->callAs($this->approver, 'POST', $this->at("board-sessions/{$session->id}/words"), ['language' => 'en'])->assertOk();
        $this->callAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'POST', $this->at("board-sessions/{$session->id}/words"), ['language' => 'en'])->assertForbidden();
    }

    #[Test]
    public function a_number_is_found_wherever_it_stands_and_however_it_is_written(): void
    {
        $given = ['key' => 'o4xk2', 'score' => '68.5', 'loss' => '-1250.75', 'most' => 5000000, 'on' => '2027-03-01', 'said' => 'At least half of the cash is left'];

        foreach (['و5000 دينار', 'بـ9000 دينار', '٩٠٠٠ دينار', 'KWD9999 of profit', 'KD7000', 'six million dinars', 'ستة ملايين دينار', 'خمسين بالمئة', 'fifty percent', '68.5 million', '68.5M', 'a loss of -68.5', '½ of it', 'o4xk3 leads'] as $text) {
            $this->assertNotSame([], NumbersInWords::strange($text, $given), $text);
        }

        foreach (['و68.5 نقطة', '٦٨٫٥', 'five million dinars', 'خمسة ملايين دينار', 'KWD5,000,000', '5M', '-1,250.75', 'a loss of 1,251', 'half of the cash', 'o4xk2 leads', 'one of them, from March 2027'] as $text) {
            $this->assertSame([], NumbersInWords::strange($text, $given), $text);
        }
    }

    /** Each text beside a record that does not hold its number, and beside one that does. */
    #[Test]
    public function thousands_parts_multiples_and_numbers_of_several_words_are_read_as_the_one_number_they_are(): void
    {
        foreach ([
            // Thousands and millions as they are written after a number, and two of them.
            ['50 orders', '50,000 dinars', 'ستجلب خمسين ألفًا من الدنانير'], ['50 orders', '50,000,000 dinars', '50 مليونًا من الدنانير'], ['50 orders', '50,000 dinars', 'ستجلب 50 الفا'],
            ['2 orders', '2,000 dinars', 'ألفا دينار'], ['2 orders', '200 orders', 'مئتا طلب'], ['200 and 50', '250,000', 'مئتين وخمسين ألفا'], ['2,000 cans', '1,000 cans', 'بعنا ألفًا من العلب'],
            // Tens with their ones, and what is said with "and a half".
            ['5 orders in 20 days', '25 customers', 'خمسة وعشرون عميلا'], ['5 orders in 20 days', '25 customers', 'twenty-five customers'], ['10 orders', '11 customers', 'أحد عشر عميلا'], ['100, 20 and 3', '123', 'مئة وثلاثة وعشرون'],
            ['1,000,000', '1,500,000', 'مليون ونصف'], ['25,000 and 500', '25,500', '25 ألفا و500'],
            // Parts, multiples, nought and two of a time.
            ['5 orders', '33.3% of the customers', 'خسرنا ثلث العملاء.'], ['3 orders', '33.3% of the customers', 'We lost a third of the customers.'], ['3 of 4', '75%', 'three quarters of them'], ['4 orders', '25% less', 'انخفضت بالربع'],
            ['2 orders', 'up 100%', 'تضاعفت المبيعات'], ['2 orders', 'doubled', 'sales doubled'], ['5 orders', '0 orders', 'zero orders'], ['5 orders', '0 orders', 'صفر طلبات'], ['5 orders', '2 months', 'خلال شهرين'],
            // Told shorter, as long as little is lost by it.
            ['500,000 dinars', '1,020,000 dinars', 'يبلغ مليون دينار'], ['0.4%', '0%', 'الهامش 0%'], ['1,434,567', '1,234,567', '1.2 million'],
            // Out of a hundred is said of what was told out of a hundred.
            ['500 lamps', '5%', 'ترتفع المبيعات 5 بالمئة.'], ['12 orders', '12%', 'ارتفعت المبيعات 12 في المئة'], ['12 orders', 'between 10 and 12%', 'من 10 إلى 12 بالمئة'], ['10 orders', '10–12%', '10%'],
        ] as [$without, $with, $text]) {
            $this->assertNotSame([], NumbersInWords::strange($text, [$without]), "{$text} | {$without}");
            $this->assertSame([], NumbersInWords::strange($text, [$with]), "{$text} | {$with}");
        }

        // Words that are written like a number and are none.
        foreach (['خلال الربع الثالث والنصف الأول من السنة', 'نقاط الضعف وضعف الطلب وإضعاف المنافس', 'يبدأ من الصفر', 'أحد العملاء', 'in the second half of the year, a third option, one of them', 'a double-check'] as $text) {
            $this->assertSame([], NumbersInWords::strange($text, ['no number']), $text);
        }
    }

    #[Test]
    public function what_research_found_leaves_as_a_file_with_what_it_does_not_say_and_asks_for_its_rights_again(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS, P::STRATEGY_VIEW_SOURCES]);
        (new Look)->makeFor($this->ours, $this->owner);
        $this->travelTo('2027-06-02 09:00:00');
        $report = $this->report()->assertCreated()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.some_are_withheld', false);
        $address = (string) $report->json('data.download_url');
        $file = $this->callAs($this->insider, 'GET', $address)->assertOk();
        $text = (string) ($file->streamedContent() ?: $file->getContent());
        $this->assertStringContainsString('A report', $text);
        $this->assertStringContainsString('news.example.test', $text);

        // The right that was taken away counts for the file that is there already.
        $this->turnFor($this->ours, false);
        $this->assertNotSame(200, $this->callAs($this->insider, 'GET', $address)->getStatusCode());
    }

    #[Test]
    public function rows_a_reader_may_not_see_are_left_out_and_said_to_be(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS]);
        (new Look)->makeFor($this->ours, $this->owner);
        $this->unattended($this->ours, fn () => StrategyFind::query()->whateverItNeeds()->update(['needs' => json_encode([P::STRATEGY_ADMINISTER])]));
        $this->travelTo('2027-06-02 09:00:00');
        $address = (string) $this->report()->assertCreated()->assertJsonPath('data.some_are_withheld', true)->json('data.download_url');
        $file = $this->callAs($this->insider, 'GET', $address)->assertOk();
        $text = (string) ($file->streamedContent() ?: $file->getContent());
        $this->assertStringNotContainsString('A report', $text);
        $this->assertStringContainsString('Rows were left out', $text);
        $this->report(['from' => '2025-01-01'])->assertUnprocessable();
        $this->callAs($this->approver, 'POST', $this->at('research-report', $this->ownBooks), ['from' => '2027-06-01', 'to' => '2027-06-02', 'format' => 'csv'])->assertCreated();
    }

    #[Test]
    public function what_changed_at_competitors_and_in_markets_leaves_with_its_source_and_the_day_it_was_read(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS]);
        (new Rivals)->makeFor($this->ours, $this->owner);
        (new Markets)->makeFor($this->ours, $this->owner);
        (new Presence)->makeFor($this->ours, $this->owner);
        // The change was read on a page, on the evening of the 30th in London and already the 31st in Kuwait.
        $this->unattended($this->ours, function (): void {
            $desk = app(EvidenceDesk::class);
            $change = StrategyRivalChange::query()->sole();
            $change->update(['said' => Said::of('strategy_guard.incident', ['title' => 'Invented soap costs more'])->toKept(), 'weight' => 'material']);
            $kept = $desk->keep($this->ours, new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'Seen', 'by' => (int) $this->owner->id, 'address' => 'https://quay.example.test/soap'], Standing::OBSERVED_PUBLIC, Said::of('strategy_guard.incident', ['title' => 'Seen']), observedAt: CarbonImmutable::parse('2027-01-30 22:00:00')));
            $desk->attach($change, $kept, EvidenceKind::SUPPORTS);
        });
        $this->travelTo('2027-06-02 09:00:00');
        $days = ['from' => '2027-01-31', 'to' => '2027-01-31'];
        $rows = $this->rowsOf((string) $this->report($days)->assertCreated()->json('data.download_url'));
        $by = array_column($rows, null, 0);

        $this->assertSame(['Changed at a competitor', '2027-01-31', 'Quay Goods', '', 'Major', 'Invented soap costs more', 'https://quay.example.test/soap', '2027-01-31'], $by['Changed at a competitor']);
        $this->assertSame(['Seen of a market', '2027-01-31', 'Invented niche', 'Demand. Invented'], [$by['Seen of a market'][0], $by['Seen of a market'][1], $by['Seen of a market'][2], $by['Seen of a market'][5]]);
        $this->assertSame(['Invented need', 'Not decided yet'], [$by['Gap in a market'][2], $by['Gap in a market'][4]]);
        $this->assertSame(['quay.example.test', 'https://quay.example.test/about', '2027-01-31'], [$by['Our name elsewhere'][2], $by['Our name elsewhere'][6], $by['Our name elsewhere'][7]]);

        // Whoever was said to be no competitor leaves no line, and another company's file has none of this.
        $this->unattended($this->ours, fn () => StrategyParty::query()->where('name', 'Quay Goods')->update(['state' => StrategyParty::REJECTED, 'decided_because' => 'Not one']));
        $this->assertNotContains('Changed at a competitor', array_column($this->rowsOf((string) $this->report($days)->json('data.download_url')), 0));
    }

    #[Test]
    public function the_name_of_a_competitor_takes_its_own_right_when_the_file_is_made_and_when_it_is_opened(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS, P::STRATEGY_VIEW_SOURCES]);
        (new Rivals)->makeFor($this->ours, $this->owner);
        $this->unattended($this->ours, static fn () => StrategyParty::query()->where('name', 'Quay Goods')->update(['needs' => json_encode([P::STRATEGY_VIEW_SOURCES])]));
        $this->travelTo('2027-06-02 09:00:00');
        $days = ['from' => '2027-01-31', 'to' => '2027-01-31'];
        $made = $this->report($days)->assertCreated()->assertJsonPath('data.some_are_withheld', false);
        $address = (string) $made->json('data.download_url');
        $this->assertContains('Quay Goods', array_column($this->rowsOf($address), 2));
        $this->assertContains(P::STRATEGY_VIEW_SOURCES, ReportExport::query()->withoutGlobalScopes()->findOrFail($made->json('data.id'))->filters['relies_on']);

        // Whoever does not hold it gets no line of that competitor, neither its name nor its address, and is told so.
        $this->unattended($this->ours, static fn () => StrategyParty::query()->whateverItNeeds()->where('name', 'Quay Goods')->update(['needs' => json_encode([P::STRATEGY_ADMINISTER])]));
        $rows = $this->rowsOf((string) $this->report($days)->assertCreated()->assertJsonPath('data.some_are_withheld', true)->json('data.download_url'));
        $this->assertNotContains('Changed at a competitor', array_column($rows, 0));
        $this->assertStringContainsString('Rows were left out', implode(' ', array_column($rows, 0)));
    }

    #[Test]
    public function a_line_says_how_sure_it_is_for_which_year_and_on_which_day_its_page_was_last_read(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS]);
        (new Rivals)->makeFor($this->ours, $this->owner);
        (new Markets)->makeFor($this->ours, $this->owner);
        $this->travelTo('2027-06-02 09:00:00');
        $this->unattended($this->ours, function (): void {
            StrategyParty::query()->where('name', 'Quay Goods')->update(['state' => StrategyParty::SUGGESTED, 'decided_by' => null, 'decided_at' => null]);
            $desk = app(EvidenceDesk::class);

            foreach (['2026-12-01 08:00:00', '2027-01-31 08:00:00'] as $at) {
                $desk->attach(StrategyRivalChange::query()->sole(), $desk->keep($this->ours, new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'Seen '.$at, 'by' => (int) $this->owner->id, 'address' => 'https://quay.example.test/soap'], Standing::OBSERVED_PUBLIC, Said::of('strategy_guard.incident', ['title' => 'Seen']), observedAt: CarbonImmutable::parse($at))), EvidenceKind::SUPPORTS);
            }

            $enter = fn (array $with): StrategyMarketFact => app(MarketFacts::class)->enter(app(CompanyKnowledge::class)->of($this->ours), StrategyMarket::query()->firstOrFail(), ['measure' => array_key_first(MarketTopic::MEASURES), 'currency' => 'KWD', 'seen_on' => '2027-06-01', 'basis' => 'assumed', 'nature' => 'estimate', 'about_from' => '2031-01-01', 'about_to' => '2031-12-31', 'definition' => 'Our own guess', ...$with], $this->owner);
            $enter(['value' => '400000', 'instead_of' => $enter(['value' => '9000000'])->id]);
        });

        $moved = array_column($this->rowsOf((string) $this->report(['from' => '2027-01-31', 'to' => '2027-01-31'])->json('data.download_url')), null, 0)['Changed at a competitor'];
        $this->assertSame(['Minor. Not decided yet', 'https://quay.example.test/soap', '2027-01-31'], [$moved[4], $moved[6], $moved[7]]);
        $seen = array_values(array_filter($this->rowsOf((string) $this->report()->json('data.download_url')), static fn (array $row): bool => $row[0] === 'Seen of a market'));
        $this->assertSame([
            ['Assumed. Estimate. Another number has taken its place', 'Market size: 9000000 KWD. For 2031', 'No page is named', ''],
            ['Assumed. Estimate', 'Market size: 400000 KWD. For 2031', 'No page is named', ''],
        ], array_map(static fn (array $row): array => array_slice($row, 4), $seen));
    }

    /** @return list<list<string>> the lines of a file, as a table reads them */
    private function rowsOf(string $address): array
    {
        $file = $this->callAs($this->insider, 'GET', $address)->assertOk();
        $held = fopen('php://memory', 'r+b');
        fwrite($held, (string) ($file->streamedContent() ?: $file->getContent()));
        rewind($held);
        $rows = [];

        while (($row = fgetcsv($held, escape: '')) !== false) {
            $rows[] = array_map(strval(...), $row);
        }

        return $rows;
    }

    /** @param  array<string, string>  $with */
    private function report(array $with = []): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->at('research-report'), ['from' => '2027-06-01', 'to' => '2027-06-02', 'format' => 'csv', ...$with]);
    }
}
