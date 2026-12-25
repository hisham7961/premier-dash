<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Evidence;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Standing;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What a record rests on goes out in one shape for both clients, and says no more than a person can read. */
final class EvidenceAnswerTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function each_kind_names_its_source_in_words_and_nothing_internal_goes_out(): void
    {
        $answer = $this->answer([
            EvidenceDraft::ofFigure($this->sales()),
            EvidenceDraft::ofObservation(new Observation(31, 9, 'price', 'Rose cream', '12.500', 'piece', 'OMR', 'OM', 'Rose cream, 12.500 OMR', 'json_ld', null, '2026-11-30', '2026-12-02')),
            new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'We sell in two countries', 'by' => $this->owner->id], Standing::OWNER_STATED),
        ], [9 => 'https://shop.example/rose-cream']);
        $of = collect($answer['rows'])->keyBy('kind');

        $figure = $of[EvidenceKind::INTERNAL_FIGURE];
        $this->assertNotEmpty($figure['source']['text_ar']);
        $this->assertSame(['120.000', 'KWD', 'money'], [$figure['value'], $figure['currency'], $figure['unit']]);

        $seen = $of[EvidenceKind::PUBLIC_OBSERVATION];
        $this->assertSame(['https://shop.example/rose-cream', 'Rose cream, 12.500 OMR', '12.500', 'OMR', '2026-11-30'], [$seen['address'], $seen['quote'], $seen['value'], $seen['currency'], $seen['published_on']]);

        $stated = $of[EvidenceKind::STATEMENT];
        $this->assertSame([$this->owner->name, 'We sell in two countries', null], [$stated['source']['text'], $stated['quote'], $stated['address']]);

        $this->assertDoesNotMatchRegularExpression('/company_ids|engine|json_ld|version_id|"needs"|digest/', json_encode($answer, JSON_THROW_ON_ERROR));
        $this->assertFalse($answer['withheld']);
    }

    #[Test]
    public function a_mark_a_page_gives_to_machines_is_no_quotation(): void
    {
        $answer = $this->answer([
            EvidenceDraft::ofObservation(new Observation(32, 9, 'availability', 'Rose cream', 'in_stock', null, null, 'OM', 'in_stock', 'json_ld', null, null, '2026-12-02')),
            EvidenceDraft::ofObservation(new Observation(33, 9, 'availability', 'Rose soap', 'out_of_stock', null, null, 'OM', 'Sold out until spring', 'text', null, null, '2026-12-02')),
        ], [9 => 'https://shop.example/rose-cream']);

        $this->assertEqualsCanonicalizing([null, 'Sold out until spring'], array_column($answer['rows'], 'quote'));
    }

    #[Test]
    public function what_its_reader_may_not_see_is_left_out_and_said_to_be_there(): void
    {
        $answer = $this->answer([
            new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'The margin fell', 'by' => $this->owner->id], Standing::OWNER_STATED, needs: [P::FINANCE_VIEW_PROFIT]),
        ]);

        $this->assertSame(['rows' => [], 'withheld' => true], $answer);
    }

    #[Test]
    public function a_figure_says_what_sort_it_is_so_that_a_share_is_not_drawn_as_a_count(): void
    {
        $this->assertSame('money', $this->sales()->jsonSerialize()['kind']);
        $this->assertNull((new Figure('no.such_figure', Metric::unavailable(Unavailable::NO_ACTIVITY), $this->days()))->jsonSerialize()['kind']);
    }

    /**
     * @param  list<EvidenceDraft>  $drafts
     * @param  array<int, string>  $addresses
     * @return array{rows: list<array<string, mixed>>, withheld: bool}
     */
    private function answer(array $drafts, array $addresses = []): array
    {
        $desk = app(EvidenceDesk::class);
        $record = $this->unattended($this->ours, function () use ($desk, $drafts): StrategyProfileVersion {
            $version = StrategyProfileVersion::make($this->ours, [], $this->owner);

            foreach ($drafts as $draft) {
                $desk->attach($version, $desk->keep($this->ours, $draft), EvidenceKind::SUPPORTS);
            }

            return $version;
        });

        return $this->readingAs($this->insider, fn (): array => EvidenceAnswer::of($desk->of($record, $this->insider), $addresses));
    }

    private function sales(): Figure
    {
        return new Figure('revenue', Metric::ok(Money::of('120.000', 'KWD')), $this->days());
    }

    private function days(): DateRange
    {
        return DateRange::of('2026-11-01', '2026-11-30');
    }
}
