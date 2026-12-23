<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HandlesLetters;
use Tests\TestCase;

/** An amount of money read in a paper: proposed with its words, counted by nobody before a person records it. */
final class AmountInAPaperTest extends TestCase
{
    use HandlesLetters;
    use RefreshDatabase;

    private const FINE = 'A late filing fine of KWD 1,250.500 has been imposed on the company.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->handleLetters();
    }

    #[Test]
    public function an_amount_a_letter_gives_waits_with_its_words_and_is_counted_once_somebody_records_it(): void
    {
        $letter = $this->fined($this->reader());

        self::assertNull($letter['stated_amount'], 'an amount that was read is not an amount that was recorded');
        self::assertFalse($letter['severity_inputs']['amount_stated']);
        [$fine, $fee] = $letter['paper']['amounts'];
        self::assertSame(['penalty', '1250.500', 'KWD', 'proposed'], [$fine['kind'], $fine['value']['amount'], $fine['value']['currency'], $fine['state']]);
        self::assertStringContainsString(self::FINE, (string) $fine['quote']);
        self::assertSame(1, $fine['cited_page']);
        self::assertSame(['fee', '20.000'], [$fee['kind'], $fee['value']['amount']]);

        $this->settle($letter['id'], ['saw_value' => $fee['value_sha256'], 'none' => true])->assertOk()->assertJsonPath('data.stated_amount', null);
        $after = $this->settle($letter['id'], ['saw_value' => $fine['value_sha256']])->assertOk()->json('data');

        self::assertSame(['1250.500', 'KWD'], [$after['stated_amount']['amount'], $after['stated_amount']['currency']]);
        self::assertTrue($after['severity_inputs']['amount_stated']);
        self::assertSame(['confirmed'], array_column($after['paper']['amounts'], 'state'), 'the one that was turned down is offered to nobody again');

        $this->settle($letter['id'], ['saw_value' => $fine['value_sha256'], 'none' => true])->assertStatus(422);
    }

    #[Test]
    public function an_amount_somebody_recorded_by_hand_is_not_written_over_from_the_paper(): void
    {
        $letter = $this->fined($this->reader());
        $this->onLetter($letter['id'], '', ['stated_amount' => '900', 'stated_currency' => 'KWD'], $this->reader(), 'PATCH')->assertOk();

        $this->settle($letter['id'], ['saw_value' => $letter['paper']['amounts'][0]['value_sha256']])->assertStatus(422);

        self::assertSame('900.000', $this->letter($letter['id'], $this->reader())['stated_amount']['amount']);
    }

    #[Test]
    public function a_limit_the_letter_names_is_no_amount_it_asks_for(): void
    {
        $letter = $this->letterArrives($this->noticePaper("The fine shall not exceed KWD 10,000.\nThe maximum fine is KWD 25,000 for each day."), [], $this->reader());

        self::assertSame([], $letter['paper']['amounts']);
    }

    #[Test]
    public function whoever_may_not_see_what_a_letter_puts_a_figure_on_sees_no_figure_in_its_paper_and_settles_none(): void
    {
        $shown = $this->fined($this->reader());
        $hash = $shown['paper']['amounts'][0]['value_sha256'];

        $letter = $this->letter($shown['id'], $this->clerk());
        $said = (string) json_encode($letter);

        self::assertCount(2, $letter['paper']['amounts'], 'that amounts were read is said');
        self::assertStringContainsString('View estimated liability and exposure', $letter['paper']['amounts'][0]['withheld_because']['en']);
        self::assertStringNotContainsString('1250', $said);
        self::assertStringNotContainsString('1,250', $said);
        self::assertStringNotContainsString($hash, $said);

        // Not by a hash that reached them some other way either, on the letter or on its paper.
        $this->settle($shown['id'], ['saw_value' => $hash], $this->clerk())->assertStatus(422);
        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl()."/{$shown['legal_document_id']}/values/{$shown['paper']['amounts'][0]['id']}/confirmation", ['value_sha256' => $hash])
            ->assertStatus(422);
        self::assertNull($this->letter($shown['id'], $this->reader())['stated_amount']);
    }

    #[Test]
    public function what_a_tax_assessment_says_is_owed_is_an_amount_of_tax_in_its_paper_as_well(): void
    {
        $assessment = $this->fined($this->reader(), ['classification' => 'tax_assessment']);

        self::assertNull($assessment['paper']['amounts'][0]['value']);
        self::assertStringContainsString('View amounts of tax', $assessment['paper']['amounts'][0]['withheld_because']['en']);

        $seen = $this->letter($assessment['id'], $this->reader([Permissions::TAX_VIEW_EXPOSURE]));
        self::assertSame('1250.500', $seen['paper']['amounts'][0]['value']['amount']);
    }

    #[Test]
    public function the_value_of_a_contract_waits_in_its_entry_for_a_person_who_may_see_it(): void
    {
        $keeper = $this->reader([Permissions::FINANCE_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $paper = $this->file($this->pdf(["SERVICE AGREEMENT\nThe contract value is USD 1.2 million.\nThis agreement expires on 31 January 2029."]), 'contract.pdf', ['classification' => 'contract'], $keeper);
        $entries = "/api/v1/legal/entities/{$this->cedar->id}/compliance-records";

        $entry = $this->actingAs($keeper)->postJson($entries, [
            'kind' => 'contract', 'label' => 'Services', 'legal_document_id' => $paper['id'], 'retain_until' => '2035-01-01',
            'fields' => ['contract_type' => 'service', 'parties' => ['Cedarline Trading', 'Sample Services FZE']],
        ])->assertCreated()->json('data');
        $read = collect($entry['from_its_paper']['readings'])->firstWhere('about', 'value');

        self::assertSame(['waits', null], [$read['state'], $read['held']]);
        self::assertSame('USD', $read['value']['currency']);
        self::assertEquals('1200000', $read['value']['amount']);

        $told = $this->actingAs($this->reader([Permissions::LEGAL_MANAGE_OBLIGATIONS]))->getJson("{$entries}/{$entry['id']}")->assertOk();
        $told->assertJsonPath('data.from_its_paper.amounts_withheld', 1);
        self::assertStringNotContainsString('1200000', (string) $told->getContent());
        self::assertStringNotContainsString('1.2 million', (string) $told->getContent());
    }

    #[Test]
    public function a_corrected_amount_is_kept_as_a_figure_and_the_reading_beside_it(): void
    {
        $letter = $this->fined($this->reader());
        $fine = $letter['paper']['amounts'][0];
        $confirm = fn (array $corrected) => $this->actingAs($this->reader())
            ->postJson($this->documentsUrl()."/{$letter['legal_document_id']}/values/{$fine['id']}/confirmation", ['value_sha256' => $fine['value_sha256'], 'corrected' => $corrected]);

        $confirm(['amount' => '0', 'currency' => 'KWD'])->assertStatus(422);
        $confirm(['amount' => '1,250.5', 'currency' => 'KWD'])->assertStatus(422);
        $confirm(['amount' => '1350.5', 'currency' => 'kwd'])->assertOk();

        $kept = $this->letter($letter['id'], $this->reader())['paper']['amounts'][0];
        self::assertSame(['confirmed', '1350.500', 'KWD'], [$kept['state'], $kept['value']['amount'], $kept['value']['currency']]);
        self::assertSame(LegalFactKey::DOCUMENT_AMOUNT, $kept['key']);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function fined(User $by, array $fields = []): array
    {
        return $this->letterArrives(
            $this->pdf(["SYNTHETIC TAX OFFICE\nLetter No: STO/2027/0500\nDate: 14 January 2027\n".self::FINE."\nFees of KD 20 are also payable.\nPlease pay within 21 days of receipt."]),
            $fields + ['classification' => 'penalty_notice'],
            $by,
        );
    }

    /** @param  array<string, mixed>  $body */
    private function settle(int $letter, array $body, ?User $by = null): TestResponse
    {
        return $this->onLetter($letter, 'extraction-review', ['field' => 'stated_amount'] + $body, $by ?? $this->reader());
    }

    /**
     * Somebody who files papers and may see what a letter puts a figure on.
     *
     * @param  list<string>  $more
     */
    private function reader(array $more = []): User
    {
        return $this->person([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_MANAGE_DOCUMENTS, ...$more,
        ]);
    }
}
