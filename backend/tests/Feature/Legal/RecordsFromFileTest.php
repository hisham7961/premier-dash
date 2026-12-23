<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * Facts, duties and evidence of a company brought in from a file: looked at first, taken in whole,
 * once, and never into anybody else's record.
 */
final class RecordsFromFileTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const EVERYTHING = [
        Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_ENTITIES,
        Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_MANAGE_DOCUMENTS,
    ];

    private LegalEntity $entity;

    private LegalEntity $second;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedPermissions();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting']);
        $this->second = $this->entityOf(null, ['name' => 'Example Components']);
        $this->clerk = $this->granted(self::EVERYTHING, $this->entity, $this->second);
    }

    #[Test]
    public function looking_at_a_file_tells_everything_that_is_wrong_with_every_row_and_writes_nothing(): void
    {
        $said = $this->look('facts', implode("\n", [
            'Kind of record,True since,Name,Percentage,Country,Number,Company',
            'Shareholders,2024-03-01,Invented Holder One,80%,AE,,',
            'Shareholders,2024-03-01,Invented Holder Two,70%,AE,,',
            'Shareholders,2024-13-01,Invented Holder Three,0.4,Emirates,,',
            'Number of employees,2024-03-01,Stray,,,many,'.$this->second->id,
            'Something else,2024-03-01,,,,,',
            'Licences,2024-03-01,Trade licence,,,L-1,Nobody has heard of it',
        ]))->assertOk()->json('data');

        $this->assertSame(['read' => 6, 'new' => 1, 'already_here' => 0, 'refused' => 5], $said['counts']);
        $this->assertFalse($said['may_be_taken_in']);
        $this->assertSame([
            2 => [], 3 => ['over_one_hundred'], 4 => ['not_a_date', 'could_be_two_shares', 'not_a_country_code'],
            5 => ['not_of_this_kind', 'not_this_company', 'not_a_whole_number'], 6 => ['no_such_kind'], 7 => ['not_this_company'],
        ], array_map(static fn (array $row): array => array_column($row['problems'], 'code'), array_column($said['rows'], null, 'line')));

        // A company the clerk may open and one that does not exist are refused in one sentence.
        $about = static fn (int $line): array => collect($said['rows'])->firstWhere('line', $line)['problems'];
        $this->assertSame(collect($about(5))->firstWhere('code', 'not_this_company'), collect($about(7))->firstWhere('code', 'not_this_company'));

        $this->assertSame([0, 0, 0], [$this->factsOf($this->entity)->count(), LegalDocument::query()->withoutGlobalScopes()->count(), AuditLog::query()->where('action', 'like', 'legal.%')->count()]);
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    #[Test]
    public function a_file_is_taken_in_whole_and_every_row_names_it(): void
    {
        $file = implode("\n", [
            'نوع السجل;بداية السريان;الاسم;النسبة المئوية;الدولة;المصدر',
            'المساهمون;2024-03-01;مساهم مخترع;60%;ae;من السجل',
            '',
            'Shareholders;2024-03-01;Invented Holder Two;40;AE;',
        ]);
        $looked = $this->look('facts', $file)->assertOk()->assertJsonPath('data.may_be_taken_in', true)->json('data');

        // Not without looking, and not another file than the one that was looked at.
        $this->take('facts', $file)->assertUnprocessable()->assertJsonPath('problems', ['look_at_it_first:file']);
        $this->take('facts', $file."\n", $looked['file_sha256'])->assertUnprocessable()->assertJsonPath('problems', ['not_the_file_you_looked_at:file']);

        $taken = $this->take('facts', $file, $looked['file_sha256'])->assertCreated()->json('data');
        $this->assertSame(['read' => 2, 'new' => 2, 'already_here' => 0, 'refused' => 0], $taken['counts']);

        $facts = $this->factsOf($this->entity)->orderBy('id')->get();
        $this->assertSame([$taken['document']['id'], $taken['document']['id']], $facts->pluck('evidence_document_id')->all());
        $this->assertSame([['مساهم مخترع', '60', 'AE'], ['Invented Holder Two', '40', 'AE']], $facts->map(static fn (LegalEntityFact $fact): array => [$fact->value['name'], $fact->value['percentage'], $fact->value['country']])->all());
        // The line a person finds it on, with the blank one counted.
        $this->assertStringContainsString('Row 4 of document '.$taken['document']['id'], (string) $facts[1]->source_note);

        $paper = LegalDocument::query()->withoutGlobalScopes()->findOrFail($taken['document']['id']);
        $this->assertSame(['shareholder_document', $looked['file_sha256'], null], [$paper->classification, $paper->attachment->sha256, $paper->attachment->text]);

        // Once. The file is not filed again, whatever is sent.
        $this->take('facts', $file, $looked['file_sha256'])->assertUnprocessable()->assertJsonPath('problems', ['nothing_new_in_it:file']);
        $this->assertSame([2, 1], [$this->factsOf($this->entity)->count(), LegalDocument::query()->withoutGlobalScopes()->count()]);

        $entry = AuditLog::query()->where('action', 'legal.records.brought_in')->sole();
        $this->assertSame([2, 0, ['shareholder' => 2]], [$entry->context['rows_new'], $entry->context['rows_already_here'], $entry->context['kinds']]);
        $this->assertStringNotContainsString('Invented Holder', (string) json_encode($entry->toArray()));
    }

    #[Test]
    public function one_row_that_cannot_be_recorded_keeps_the_whole_file_out(): void
    {
        $file = "Kind of record,True since,Name\nLicences,2024-03-01,Trade licence\nLicences,,Another\n";
        $digest = $this->look('facts', $file)->json('data.file_sha256');

        $this->take('facts', $file, $digest)->assertUnprocessable()->assertJsonPath('problems', ['some_rows_cannot_be_taken_in:file']);

        $this->assertSame([0, 0], [$this->factsOf($this->entity)->count(), LegalDocument::query()->withoutGlobalScopes()->count()]);
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    #[Test]
    public function what_is_on_record_already_is_recognised_and_not_said_twice_from_two_days(): void
    {
        $this->factOn($this->entity, 'licence', ['label' => 'Trade licence', 'number' => 'L-1'], '2024-01-01');

        $rows = $this->look('facts', implode("\n", [
            'fact,effective_from,label,number', 'licence,2024-01-01,trade  LICENCE,L-1', 'licence,2025-01-01,Trade licence,L-1', 'licence,2025-01-01,Trade licence,L-2',
        ]))->assertOk()->json('data.rows');

        $this->assertSame(['already_here', 'refused', 'new'], array_column($rows, 'state'));
        $this->assertSame(['on_record_from_another_day'], array_column($rows[1]['problems'], 'code'));
    }

    #[Test]
    public function names_and_accounts_are_taken_in_only_by_somebody_who_may_see_them(): void
    {
        $this->clerk = $this->granted(array_diff(self::EVERYTHING, [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), $this->entity);
        $this->factOn($this->entity, 'shareholder', ['name' => 'Invented Holder One', 'percentage' => '60'], '2024-03-01');

        // One that is on record and one that is not are answered alike.
        $rows = $this->look('facts', "fact,effective_from,name,percentage\nshareholder,2024-03-01,Invented Holder One,60\nshareholder,2024-03-01,Invented Holder Nine,30\n")->assertOk()->json('data.rows');

        $this->assertSame([['refused', null], ['refused', null]], array_map(static fn (array $row): array => [$row['state'], $row['shown']], $rows));
        $this->assertSame($rows[0]['problems'], $rows[1]['problems']);
        $this->assertSame(['names_people_or_accounts'], array_column($rows[0]['problems'], 'code'));
    }

    #[Test]
    public function a_company_out_of_reach_is_not_there_and_each_kind_of_file_costs_its_own_permission(): void
    {
        $stranger = $this->entityOf(null, ['name' => 'Example Stranger']);

        foreach (['facts', 'evidence', 'obligations'] as $holds) {
            foreach (['look' => $this->look(...), 'take' => $this->take(...)] as $act) {
                $act($holds, 'nothing', of: $stranger)->assertNotFound();
            }

            $this->actingAs($this->clerk)->getJson($this->entityUrl($stranger, $holds.'/from-file'))->assertNotFound();
        }

        $this->clerk = $this->granted(array_diff(self::EVERYTHING, [Permissions::LEGAL_MANAGE_DOCUMENTS]), $this->entity);
        $this->look('facts', 'nothing')->assertForbidden();

        $this->clerk = $this->granted(array_diff(self::EVERYTHING, [Permissions::LEGAL_MANAGE_OBLIGATIONS]), $this->entity);
        $this->look('evidence', 'nothing')->assertForbidden();
        $this->look('obligations', 'nothing')->assertForbidden();
        $this->look('facts', 'nothing')->assertOk()->assertJsonPath('data.may_be_taken_in', false);
    }

    #[Test]
    public function evidence_from_a_file_waits_to_be_accepted_like_any_other(): void
    {
        $place = $this->placeOnTheMap('AE');
        $march = $this->duty($this->entity, $place, null, '2026-03-31');
        $june = $this->duty($this->entity, $place, null, '2026-06-30');
        $other = $this->duty($this->second, $place, null, '2026-06-30');
        $name = $march->manualTitle()['en'];

        $looked = $this->look('evidence', implode("\n", [
            'Duty,Due on,Kind of evidence,Reference,Date on it',
            "{$name},2026-03-31,Filing receipt,R-1,2026-03-20",
            "#{$march->id},,إيصال تقديم,r-1,2026-03-20",
            "{$name},,Filing receipt,R-2,2026-06-20",
            "{$other->id},,Filing receipt,R-3,2026-06-20",
            '999999,,Filing receipt,R-3,2026-06-20',
        ]))->assertOk()->json('data.rows');

        $this->assertSame(['new', 'already_here', 'refused', 'refused', 'refused'], array_column($looked, 'state'));
        $this->assertSame(['more_than_one'], array_column($looked[2]['problems'], 'code'));
        // Another company's duty and no duty at all read alike.
        $this->assertSame($looked[3]['problems'], $looked[4]['problems']);
        $this->assertSame(0, LegalObligationEvidence::query()->withoutGlobalScopes()->count());

        $file = "Duty,Kind of evidence,Reference,Date on it\n{$june->id},Filing receipt,R-2,2026-06-20\n";
        $this->take('evidence', $file, hash('sha256', $file))->assertCreated();

        $proof = LegalObligationEvidence::query()->withoutGlobalScopes()->sole();
        $this->assertSame([LegalObligationEvidence::AWAITING, hash('sha256', $file), $june->id], [$proof->review_state, $proof->sha256, $proof->legal_obligation_id]);
        $this->assertNotSame('compliant', $june->fresh()->compliance_status);
    }

    #[Test]
    public function a_list_of_duties_is_taken_in_once_and_a_row_a_rule_describes_is_that_rules_duty(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $place = $this->placeOnTheMap('AE');
        $this->entity->forceFill(['jurisdiction_id' => $place->id])->save();
        $rule = $this->approvedRule($place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-1', 'frequency' => 'quarter'], topic: 'licensing', effectiveFrom: '2020-01-01')->rule;
        $list = implode("\n", [
            'Duty,What it rests on,Subject,Period,Due on',
            $rule->title.',Our own list,,2026-Q3,',
            'Renew an invented permit,Our own list,Licensing,,2027-03-01',
        ]);

        // A period that no rule goes by, and a date the rule does not give.
        $wrong = $this->look('obligations', "Duty,What it rests on,Subject,Period,Due on\nNobody described this,Ours,Licensing,2026-Q3,\n{$rule->title},Ours,,2026-Q3,2026-11-30")->assertOk()->json('data.rows');
        $this->assertSame([['no_rule_by_this_name'], ['follows_from_the_rule']], array_map(static fn (array $row): array => array_column($row['problems'], 'code'), $wrong));

        $seen = $this->look('obligations', $list)->assertOk()->json('data');
        $this->assertSame([true, false], array_map(static fn (array $row): bool => $row['shown']['by_rule'], $seen['rows']));
        $this->assertSame(0, LegalObligation::query()->withoutGlobalScopes()->count(), 'looking writes nothing');
        $paper = $this->take('obligations', $list, $seen['file_sha256'])->assertCreated()->json('data.document.id');

        [$ruled, $own] = LegalObligation::query()->withoutGlobalScopes()->orderBy('id')->get()->all();
        $this->assertSame(
            [LegalObligation::IMPORTED, (int) $rule->id, '2026-Q3', null, 'Our own list'],
            [$ruled->origin, (int) $ruled->legal_rule_id, $ruled->period_key, $ruled->due_document_id, $ruled->manual_provenance],
        );
        $this->assertSame([LegalObligation::IMPORTED, null, '2027-03-01', $paper], [$own->origin, $own->legal_rule_id, $own->due_on->toDateString(), $own->due_document_id]);
        $this->assertSame(['read' => 2, 'new' => 0, 'already_here' => 2, 'refused' => 0], $this->look('obligations', $list)->json('data.counts'));
    }

    #[Test]
    public function a_workbook_reads_like_a_file_of_text(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'premier-test-');
        $book = new Writer;
        $book->openToFile($path);
        $book->addRow(Row::fromValues(['Kind of record', 'True since', 'Number']));
        $book->addRow(Row::fromValues([]));
        $book->addRow(new Row([
            Cell::fromValue('Number of employees'), Cell::fromValue(new \DateTimeImmutable('2025-06-01'), (new Style)->setFormat('yyyy-mm-dd')), Cell::fromValue(12),
        ]));
        $book->close();

        $row = $this->look('facts', (string) file_get_contents($path), 'staff.xlsx')->assertOk()->json('data.rows.0');
        unlink($path);

        $this->assertSame([3, 'new', '2025-06-01', '12'], [$row['line'], $row['state'], $row['shown']['effective_from'], $row['shown']['value']['count']]);
    }

    #[Test]
    public function a_column_nobody_here_knows_is_read_as_what_somebody_says_it_is_and_the_file_is_filed_as_it_came(): void
    {
        $file = "Kind of record;True since;Called;Remarks\nLicences;2024-03-01;Trade licence;a word for ourselves\nDirectors;2024-03-01;Invented Director;\n";
        $looked = $this->look('facts', $file)->assertOk()->assertJsonPath('data.may_be_taken_in', false)->json('data');

        $this->assertSame([[], ['no_such_heading', 'no_such_heading']], [$looked['rows'], array_column($looked['problems'], 'code')]);
        $this->assertSame([
            ['letter' => 'C', 'heading' => 'Called', 'read_as' => null],
            ['letter' => 'D', 'heading' => 'Remarks', 'read_as' => null],
        ], $looked['columns']);

        // One is said, and the other is still asked about: nothing is left out without a word.
        $half = $this->look('facts', $file, told: ['C' => 'Name'])->assertOk()->json('data');
        $this->assertSame([[], ['Name', null], ['Remarks']], [$half['rows'], array_column($half['columns'], 'read_as'), array_column(array_column($half['problems'], 'column'), 'name')]);

        // By a name in either language, and each kind of record then has it as its own field.
        $told = ['C' => 'الاسم', 'D' => 'left_out'];
        $read = $this->look('facts', $file, told: $told)->assertOk()->assertJsonPath('data.may_be_taken_in', true)->assertJsonPath('data.problems', [])->json('data');
        $this->assertSame(['Trade licence', 'Invented Director'], [$read['rows'][0]['shown']['value']['label'], $read['rows'][1]['shown']['value']['name']]);
        $this->assertSame(array_values($told), array_column($read['columns'], 'read_as'));

        // It is told again as it is taken in. The file alone says no more than it did.
        $this->take('facts', $file, $read['file_sha256'])->assertUnprocessable()->assertJsonPath('problems', ['no_such_heading:Called', 'no_such_heading:Remarks']);
        $this->assertSame(0, $this->factsOf($this->entity)->count());

        $paper = $this->take('facts', $file, $read['file_sha256'], told: $told)->assertCreated()->json('data.document.id');
        $this->assertSame([2, $read['file_sha256']], [$this->factsOf($this->entity)->count(), LegalDocument::query()->withoutGlobalScopes()->findOrFail($paper)->attachment->sha256]);

        // Whoever asks later which column was read as what finds it, and none of what stood in the file.
        $entry = AuditLog::query()->where('action', 'legal.records.brought_in')->sole();
        $this->assertSame($told, $entry->context['columns']);
        $this->assertStringNotContainsString('a word for ourselves', (string) json_encode($entry->toArray(), JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function a_second_column_of_one_name_and_one_with_no_name_are_asked_about_by_their_letters(): void
    {
        $file = "Kind of record,True since,Name,Name,\nDirectors,2024-03-01,Invented Director,Somebody else,AE\n";

        $twice = $this->look('facts', $file)->assertOk()->json('data');
        $this->assertSame([['twice'], [['letter' => 'D', 'heading' => 'Name', 'read_as' => null]]], [array_column($twice['problems'], 'code'), $twice['columns']]);

        // Only its rows show that something stands under no name.
        $unnamed = $this->look('facts', $file, told: ['D' => 'left_out'])->assertOk()->json('data');
        $this->assertSame([['no_heading'], ['left_out', null]], [array_column($unnamed['rows'][0]['problems'], 'code'), array_column($unnamed['columns'], 'read_as')]);
        $this->assertSame(['letter' => 'E', 'heading' => '', 'read_as' => null], $unnamed['columns'][1]);

        $read = $this->look('facts', $file, told: ['D' => 'left_out', 'E' => 'Nationality'])->assertOk()->json('data');
        $this->assertSame([[], 'Invented Director', 'AE'], [$read['rows'][0]['problems'], $read['rows'][0]['shown']['value']['name'], $read['rows'][0]['shown']['value']['nationality']]);
    }

    #[Test]
    public function what_is_said_of_a_column_is_a_heading_known_here_or_it_settles_nothing(): void
    {
        $file = "Duty,Kind of evidence,Ref. no.\n1,Filing receipt,R-1\n";
        $codes = fn (array $told): array => array_column($this->look('evidence', $file, told: $told)->assertOk()->json('data.problems'), 'code');

        // No such heading, one the file has already, and what is no letter of a column or no word at all.
        $this->assertSame(['no_such_heading', 'no_such_column'], $codes(['C' => 'Something else']));
        $this->assertSame(['twice', 'no_such_column'], $codes(['C' => 'Duty']));
        $this->assertSame(['no_such_heading', 'no_such_column'], $codes(['c1' => 'Reference', 'C' => ['Reference']]));
        $this->assertSame([], $codes(['C' => 'Reference']));
    }

    /** @param  array<string, mixed>  $told */
    private function look(string $holds, string $content, string $name = 'records.csv', ?LegalEntity $of = null, array $told = []): TestResponse
    {
        return $this->send($holds.'/from-file/look', $content, $name, array_filter(['columns' => $told]), $of);
    }

    /** @param  array<string, string>  $told */
    private function take(string $holds, string $content, ?string $digest = null, ?LegalEntity $of = null, array $told = []): TestResponse
    {
        return $this->send($holds.'/from-file', $content, 'records.csv', array_filter(['file_sha256' => $digest, 'columns' => $told]), $of);
    }

    /** @param  array<string, mixed>  $more */
    private function send(string $path, string $content, string $name, array $more, ?LegalEntity $of): TestResponse
    {
        return $this->actingAs($this->clerk)->post(
            $this->entityUrl($of ?? $this->entity, $path),
            ['file' => UploadedFile::fake()->createWithContent($name, $content), ...$more],
            ['Accept' => 'application/json'],
        );
    }

    private function factsOf(LegalEntity $entity)
    {
        return LegalEntityFact::query()->withoutGlobalScopes()->where('legal_entity_id', $entity->id);
    }
}
