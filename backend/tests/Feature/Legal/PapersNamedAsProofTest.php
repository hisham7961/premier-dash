<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Tax\TaxDomain;
use App\Http\Support\NamedAsProof;
use App\Models\AiAttachment;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * A paper belongs with the company of Odoo it arrived under, and one entity can have two of them.
 *
 * Somebody who was given one of the two shows nothing with a paper or a letter of the other, and is
 * told what they would be told of a number nobody has.
 */
final class PapersNamedAsProofTest extends TestCase
{
    use LinksALegalEntity, RefreshDatabase;

    /** What stands in a form for the company they were given, and for the place its books are in. */
    private const THEIRS = 'their company';

    private const PLACE = 'its place';

    private const NOBODYS = 987_654;

    private LegalEntity $entity;

    private Company $given;

    private Company $kept;

    private Jurisdiction $place;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        Storage::fake('local');
        $this->seedPermissions();
        [, $this->given, $this->kept] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create([
            'code' => 'ZY', 'level' => 'country', 'country_code' => 'ZY', 'name' => 'Synthetic Country', 'name_ar' => 'دولة تجريبية',
            'timezone' => 'Asia/Kuwait', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->entity = $this->legalEntity($this->given, ['jurisdiction_id' => $this->place->id, 'functional_currency' => 'KWD']);
        $this->linkCompany($this->entity, $this->kept);
        $this->clerk = $this->userWithEverything([(int) $this->given->id]);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: string}> the address, what else is said, and the field of the paper */
    public static function forms(): array
    {
        $owed = [
            'company_id' => self::THEIRS, 'jurisdiction_id' => self::PLACE, 'tax' => TaxDomain::VAT,
            'period_from' => '2026-01-01', 'period_to' => '2026-03-31', 'amount' => '30.000', 'currency' => 'KWD',
        ];

        return [
            'a payment of a tax' => ['tax-payments', [...$owed, 'paid_on' => '2026-04-20', 'reference' => 'FIX-PAY-1'], 'document_id'],
            'a penalty' => ['tax-liability-events', [...$owed, 'kind' => 'penalty', 'happened_on' => '2026-05-02', 'reason' => 'As the authority wrote.'], 'document_id'],
            'a duty of their own' => ['obligations', [
                'title' => 'Renew the lease', 'jurisdiction_id' => self::PLACE, 'topic' => 'licensing', 'basis' => 'A letter we were sent.', 'due_on' => '2026-09-01',
            ], 'legal_document_id'],
            'a fact' => ['facts', [
                'fact_key' => 'registered_address', 'value' => ['address' => 'Block 1, Street 2'], 'effective_from' => '2026-01-10', 'source_note' => 'As written',
            ], 'evidence_document_id'],
            'a related party' => ['related-parties', [
                'name' => 'Synthetic Counterparty', 'basis' => CrossBorderVocabulary::RELATED_PARTY_BASES[0], 'effective_from' => '2026-01-01', 'source_note' => 'As written',
            ], 'legal_document_id'],
            'what a contract asks for' => ['compliance-requirements', [
                'module_key' => 'privacy', 'source_class' => 'contract', 'title' => 'Tell them within two days', 'counterparty' => 'Synthetic Counterparty',
            ], 'agreement_document_id'],
        ];
    }

    /** @param  array<string, mixed>  $form */
    #[Test]
    #[DataProvider('forms')]
    public function a_paper_of_a_company_they_were_not_given_is_answered_like_a_number_nobody_has(string $address, array $form, string $field): void
    {
        $sends = fn (int $paper): TestResponse => $this->send($address, [...$form, $field => $paper]);

        $refused = $sends($this->paper('Of the one they were not given', $this->kept))->assertUnprocessable();
        self::assertSame($sends(self::NOBODYS)->assertUnprocessable()->json(), $refused->json());

        $sends($this->paper('Of the one they were given', $this->given))->assertCreated();
    }

    /** What was read of a list holds for each paper in it. */
    #[Test]
    public function one_closed_paper_in_a_list_is_missed_and_the_open_one_beside_it_is_not(): void
    {
        [$open, $closed] = [$this->paper('Payment log', $this->given), $this->paper('Bank letters', $this->kept)];
        $control = $this->send('internal-controls', [
            'control_key' => 'IC-1', 'title' => 'Two people release a payment', 'title_ar' => 'شخصان لكل دفعة', 'objective' => 'No payment by one person',
            'required_evidence' => ['Bank letters'], 'test_frequency' => 'quarterly', 'owner_user_id' => $this->clerk->id,
        ])->assertCreated()->json('data.id');
        $tested = fn (int ...$papers): TestResponse => $this->send("internal-controls/{$control}/tests", [
            'result' => 'effective', 'period_start' => '2026-04-01', 'period_end' => '2026-05-31', 'document_ids' => $papers,
        ]);

        self::assertSame($tested($open, self::NOBODYS)->assertUnprocessable()->json(), $tested($open, $closed)->assertUnprocessable()->json());
        $tested($open)->assertCreated();
    }

    #[Test]
    public function a_letter_of_a_company_they_were_not_given_is_answered_like_a_number_nobody_has(): void
    {
        $claims = fn (int $letter): TestResponse => $this->send('tax-refund-claims', [
            ...self::forms()['a payment of a tax'][1], 'basis' => 'More was paid than the return came to.', 'correspondence_id' => $letter,
        ]);

        $refused = $claims($this->letter($this->kept))->assertUnprocessable()->assertJsonPath('problems', ['unknown_letters']);
        self::assertSame($claims(self::NOBODYS)->json(), $refused->json());

        $claims($this->letter($this->given))->assertCreated();
    }

    /** A file of rows is a form as well. */
    #[Test]
    public function a_row_of_a_file_names_no_paper_they_could_not_open(): void
    {
        $says = fn (int $paper): array => $this->actingAs($this->clerk)->post('/api/v1/legal/entities/'.$this->entity->id.'/facts/from-file/look', [
            'file' => UploadedFile::fake()->createWithContent('records.csv', "Kind of record,True since,Number,Document number\nNumber of employees,2026-01-10,12,{$paper}"),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.rows.0');

        $refused = $says($this->paper('Of the one they were not given', $this->kept));
        self::assertSame('refused', $refused['state']);
        self::assertSame($says(self::NOBODYS)['problems'], $refused['problems']);

        self::assertSame('new', $says($this->paper('Of the one they were given', $this->given))['state']);
    }

    /** What is no number is for the form to refuse, and what is called alike and is no paper is left as it was sent. */
    #[Test]
    public function only_numbers_of_papers_and_letters_are_read(): void
    {
        [$open, $closed] = [$this->paper('Open', $this->given), $this->paper('Closed', $this->kept)];
        $this->actingAs($this->clerk)->getJson('/api/v1/legal/entities/'.$this->entity->id)->assertOk();

        $sent = [
            'document_id' => (string) $open, 'legal_document_id' => 'the lease', 'evidence_document_id' => null, 'amount' => $closed, 'document' => $closed,
            'lines' => [['document_id' => $closed, 'note' => 'As written'], ['document_id' => $open]],
        ];
        $read = app(NamedAsProof::class)->read($sent);
        self::assertSame(NamedAsProof::NOBODY_HAS_IT, $read['lines'][0]['document_id']);
        $read['lines'][0]['document_id'] = $closed;
        self::assertSame($sent, $read);

        self::assertSame($sent, app(NamedAsProof::class)->read($sent, ['document_id']));
        $this->send('tax-payments', [...self::forms()['a payment of a tax'][1], 'document_id' => 'the receipt'])->assertUnprocessable()->assertJsonValidationErrors(['document_id']);
    }

    /** @param  array<string, mixed>  $form */
    private function send(string $address, array $form): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/'.$address, array_map(fn (mixed $said): mixed => match ($said) {
            self::THEIRS => (int) $this->given->id,
            self::PLACE => (int) $this->place->id,
            default => $said,
        }, $form));
    }

    private function paper(string $title, Company $under): int
    {
        $by = $this->userWith([]);
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity->id, 'user_id' => $by->id, 'company_ids' => [(int) $under->id], 'original_name' => 'fixture.pdf', 'mime' => 'application/pdf',
            'extension' => 'pdf', 'bytes' => 9, 'sha256' => hash('sha256', $title), 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);

        return DB::table('legal_documents')->insertGetId([
            'legal_entity_id' => $this->entity->id, 'classification' => 'unclassified', 'title' => $title, 'title_ar' => 'ورقة '.$title,
            'ai_attachment_id' => $file->id, 'recorded_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function letter(Company $under): int
    {
        return DB::table('legal_correspondence')->insertGetId([
            'legal_entity_id' => $this->entity->id, 'company_id' => $under->id, 'direction' => 'incoming', 'classification' => 'information_request',
            'subject' => 'Fixture letter', 'subject_ar' => 'رسالة اختبارية', 'response_due_state' => 'unknown', 'state' => 'received', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
