<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Domain\Legal\Documents\Reading\ValueReader;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\Modules\Due\DueNotice;
use App\Domain\Legal\Modules\Due\DueNotices;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\NotificationTypes;
use App\Models\ComplianceRecord;
use App\Models\LegalDocument;
use App\Models\User;
use App\Providers\Legal\DatedNotices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/** What was read in the paper of a contract, and what its entry and its duties keep of it. */
final class ContractFromItsPaperTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    private const PAYS = 'The Distributor shall pay each invoice within 45 days of its date.';

    private User $keeper;

    private User $counter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-02-01 09:00:00');
        $this->keepLegalDocuments();
        $this->keeper = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        // Somebody who keeps the registers and may not read the names in a paper.
        $this->counter = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
    }

    #[Test]
    public function nothing_read_in_the_paper_is_in_the_entry_until_somebody_takes_it_over(): void
    {
        [$entry, $read] = $this->contract();

        $this->assertSame('waits', $read['ends_on']['state']);
        $this->assertSame('2029-03-31', $read['ends_on']['value']);
        $this->assertStringContainsString('valid until 31 March 2029', (string) $read['ends_on']['quote']);
        // Ninety days before the end the paper gives, because the entry has none yet.
        $this->assertSame(['count' => 90, 'unit' => 'days', 'from' => '2029-03-31', 'from_is' => 'paper'], $read['due_on']['counted']);
        $this->assertSame('2028-12-31', $read['due_on']['value']);
        $this->assertNull(ComplianceRecord::query()->withoutGlobalScopes()->findOrFail($entry)->ends_on);

        $taken = $this->compare($entry, $read['ends_on'], 'taken')->assertOk();

        $this->assertSame('2029-03-31', $taken->json('data.ends_on'));
        $this->assertSame('same', $this->readings($taken)['ends_on']['state']);

        $left = $this->compare($entry, $read['renewal'], 'left')->assertOk();

        $this->assertSame('left', $this->readings($left)['renewal']['state']);
        $this->assertNull(collect($left->json('data.fields'))->firstWhere('key', 'renewal')['value']);
    }

    #[Test]
    public function an_end_read_in_a_contract_waits_for_a_person_and_is_then_told_of_once(): void
    {
        [$entry, , $paper] = $this->contract();
        $filed = "/api/v1/legal/entities/{$this->cedar->id}/documents/{$paper}";

        $this->actingAs($this->keeper)->getJson($filed)->assertOk()
            ->assertJsonPath('data.expires_on', '2029-03-31')->assertJsonPath('data.expiry_provenance', LegalDocument::AI_PROPOSED);
        $this->travelTo('2029-03-01 09:00:00');
        $this->assertSame([], $this->endsToldOf(), 'a day nobody has confirmed is told to nobody');

        $this->actingAs($this->keeper)->postJson($filed.'/expiry-verification', ['expires_on' => '2029-03-31'])->assertOk();
        $this->assertSame(['document'], $this->endsToldOf());

        $read = $this->readings($this->actingAs($this->keeper)->getJson($this->entries($entry))->assertOk());
        $this->compare($entry, $read['ends_on'], 'taken')->assertOk();
        $this->assertSame([DueItem::RECORD], $this->endsToldOf(), 'the contract and its paper end together, and the contract says so');
    }

    #[Test]
    public function a_reading_that_is_not_the_one_on_screen_any_more_is_taken_over_by_nobody(): void
    {
        [$entry, $read] = $this->contract();

        $this->compare($entry, ['reading' => str_repeat('a', 64)] + $read['ends_on'], 'taken')->assertStatus(422);

        $this->assertNull(ComplianceRecord::query()->withoutGlobalScopes()->findOrFail($entry)->ends_on);
    }

    #[Test]
    public function a_duty_taken_over_keeps_the_words_it_was_read_from_through_every_version(): void
    {
        [$entry, $read] = $this->contract();
        $duty = collect($read)->firstWhere('clause', 'obligation');

        $this->compare($entry, $duty, 'taken')->assertStatus(422);

        $made = $this->compare($entry, $duty, 'taken', [
            'label' => 'Pay invoices',
            'fields' => ['obligation_type' => 'payment', 'owed_by' => 'them', 'wording' => self::PAYS],
        ])->assertOk()->json('data.under_it.0');

        $this->assertStringContainsString(self::PAYS, (string) $made['citation']);
        $this->assertSame(2, $made['cited_page']);

        // Changing something else leaves the words where they are.
        $this->actingAs($this->keeper)->patchJson($this->entries($made['id']), ['fields' => ['due_on' => '2028-01-01']])
            ->assertOk()->assertJsonPath('data.citation', $made['citation']);
    }

    #[Test]
    public function a_passage_typed_by_hand_is_kept_and_shown_only_to_whoever_may_read_the_names_in_it(): void
    {
        [$entry] = $this->contract();
        $typed = $this->actingAs($this->keeper)->postJson($this->entries(), [
            'kind' => 'contract_obligation', 'parent_record_id' => $entry, 'label' => 'Keep it to ourselves', 'citation' => 'Clause 9: keep it secret.',
            'fields' => ['obligation_type' => 'confidentiality', 'owed_by' => 'both', 'wording' => 'Keep it secret'],
        ])->assertCreated()->assertJsonPath('data.citation', 'Clause 9: keep it secret.');
        $id = (int) $typed->json('data.id');

        $this->actingAs($this->counter)->getJson($this->entries($id))->assertOk()
            ->assertJsonPath('data.citation', null)->assertJsonPath('data.citation_withheld', true)
            ->assertDontSee('keep it secret');
        $this->actingAs($this->counter)->patchJson($this->entries($id), ['citation' => 'Something else'])->assertStatus(422);

        $this->assertSame('Clause 9: keep it secret.', ComplianceRecord::query()->withoutGlobalScopes()->findOrFail($id)->citation);
    }

    #[Test]
    public function whoever_may_not_read_the_names_is_told_how_much_waits_and_not_what(): void
    {
        [$entry, $read] = $this->contract();

        $seen = $this->actingAs($this->counter)->getJson($this->entries($entry))->assertOk();

        $seen->assertJsonPath('data.from_its_paper.withheld', true)->assertJsonPath('data.from_its_paper.readings', []);
        $this->assertGreaterThan(0, $seen->json('data.from_its_paper.waiting'));
        $seen->assertDontSee('Distributor shall');
        $this->compare($entry, $read['ends_on'], 'taken', by: $this->counter)->assertStatus(422);
    }

    #[Test]
    public function a_contract_of_another_company_is_not_there_to_be_compared_or_begun_from(): void
    {
        [$entry, $read, $paper] = $this->contract();
        $stranger = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_OBLIGATIONS], $this->harbour, $this->harbourBooks);
        $theirs = "/api/v1/legal/entities/{$this->harbour->id}";

        $this->actingAs($stranger)->postJson("{$theirs}/compliance-records/{$entry}/readings", ['about' => 'ends_on', 'reading' => $read['ends_on']['reading'], 'outcome' => 'taken'])->assertNotFound();
        $this->actingAs($stranger)->getJson("{$theirs}/documents/{$paper}/contract-entry")->assertNotFound();
        $this->compare($entry, $read['ends_on'], 'taken', by: $stranger)->assertNotFound();
    }

    #[Test]
    public function an_end_is_read_in_the_words_contracts_use_for_it_and_a_year_of_accounts_ends_no_contract(): void
    {
        $end = static function (string $sentence): ?string {
            foreach (app(ValueReader::class)->read(new DocumentText('extracted', hash('sha256', $sentence), $sentence, paged: true), 'contract') as $one) {
                if (($one->value['kind'] ?? null) === 'expires') {
                    return $one->value['date'];
                }
            }

            return null;
        };

        foreach ([
            'This Agreement ends on 31 March 2029 unless it is renewed.',
            'The term begins on 1 April 2027 and ends on 31 March 2029.',
            'This Agreement shall remain in full force and effect until 31 March 2029.',
            'تنتهي هذه الاتفاقية في ٣١ مارس ٢٠٢٩ ما لم تُجدَّد.',
            'مدة العقد سنتان تبدأ من 1 أبريل 2027 وتنتهي في 31 مارس 2029.',
            'هذا العقد ساري المفعول حتى 31/03/2029.',
            'The financial year ends on 31 December. This contract expires on 31 March 2029.',
        ] as $sentence) {
            $this->assertSame('2029-03-31', $end($sentence), $sentence);
        }

        foreach ([
            'The financial year of the Distributor begins on 1 January 2027 and ends on 31 December 2027.',
            'The trial period expires on 30 June 2027.',
            'تبدأ السنة المالية في 1 يناير 2027 وتنتهي في 31 ديسمبر 2027.',
            'تنتهي الفترة التجريبية في 30 يونيو 2027.',
        ] as $sentence) {
            $this->assertNull($end($sentence), $sentence);
        }
    }

    /** @return list<string> what told of a last day: the paper's own date, or the entry of a register */
    private function endsToldOf(): array
    {
        $papers = app(LegalEntityContext::class)->runOnly((int) $this->cedar->id, fn (): array => app(DatedNotices::class)->of($this->cedar, NotificationTypes::LEGAL_RENEWAL_DUE));

        return [
            ...array_map(static fn (Candidate $one): string => (string) $one->data['kind'], $papers),
            ...array_map(static fn (DueNotice $one): string => $one->item->subject, app(DueNotices::class)->worthSaying(CarbonImmutable::now())),
        ];
    }

    /** @return array{0: int, 1: array<string|int, array<string, mixed>>, 2: int} the entry, what was read by what it is about, and the paper */
    private function contract(): array
    {
        $paper = $this->pdf([
            "DISTRIBUTION AGREEMENT\nThis Agreement is made between:\nFirst party: Cedarline Trading\nSecond party: Sample Distribution FZE\n1. Term\n"
            ."1.1 This Agreement commences on 1 April 2027 and is valid until 31 March 2029.\n"
            .'1.2 This Agreement shall automatically renew for successive periods of one year unless either party gives ninety (90) days written notice before the end of the term.',
            "2. Duties of the Distributor\n2.1 ".self::PAYS,
        ]);
        $document = (int) $this->file($paper, 'agreement.pdf', ['classification' => 'contract'], $this->keeper)['id'];

        $entry = $this->actingAs($this->keeper)->postJson($this->entries(), [
            'kind' => 'contract', 'label' => 'Distribution', 'legal_document_id' => $document, 'retain_until' => '2035-01-01',
            'fields' => ['contract_type' => 'distribution', 'parties' => ['Cedarline Trading', 'Sample Distribution FZE']],
        ])->assertCreated();

        return [(int) $entry->json('data.id'), $this->readings($entry), $document];
    }

    /** @return array<string|int, array<string, mixed>> */
    private function readings(TestResponse $answer): array
    {
        $by = [];

        foreach ($answer->json('data.from_its_paper.readings') as $one) {
            // A paper gives one end and any number of duties.
            $one['about'] === 'contract_obligation' ? $by[] = $one : $by[$one['about']] = $one;
        }

        return $by;
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $more
     */
    private function compare(int $entry, array $one, string $outcome, array $more = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->keeper)->postJson($this->entries($entry).'/readings', ['about' => $one['about'], 'reading' => $one['reading'], 'outcome' => $outcome] + $more);
    }

    private function entries(?int $entry = null): string
    {
        return "/api/v1/legal/entities/{$this->cedar->id}/compliance-records".($entry === null ? '' : '/'.$entry);
    }
}
