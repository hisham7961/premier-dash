<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Models\AuditLog;
use App\Models\LegalCase;
use App\Models\LegalCaseChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsARiskRegister;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/** A case under way is given its new days with the paper that moved them, and is corrected with why. */
final class CaseKeptUpToDateTest extends TestCase
{
    use KeepsARiskRegister;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const WHY = 'The other side asked for more time.';

    private const ORDER = 'Order 12 of the invented court';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 09:00:00');
    }

    #[Test]
    public function an_adjourned_hearing_is_read_on_its_new_day_and_the_history_keeps_the_day_it_was(): void
    {
        $case = $this->heard();
        $this->corrected($case, ['kind' => LegalCaseChange::ADJOURNED, 'hearing_on' => '2027-02-10', 'paper' => self::ORDER])->assertOk();

        $told = collect($this->actingAs($this->officer())->getJson($this->caseUrl($case, '/history'))->assertOk()->json('data'))
            ->sole(static fn (array $entry): bool => $entry['action'] === CaseFile::CORRECTED);
        $hearing = collect($told['said'])->sole(static fn (array $line): bool => $line['label']['en'] === 'Hearing');
        self::assertSame(['2027-02-10', '2027-01-13', self::WHY, self::ORDER], [
            $hearing['now']['on'], $hearing['was']['on'], $told['why'], $told['papers'][0]['en'],
        ]);

        $days = $this->actingAs($this->officer())->getJson('/api/v1/legal/calendar?kinds[]=case')->assertOk()->json('data.entries');
        self::assertSame(['2027-02-10'], collect($days)->where('moment.code', 'hearing')->pluck('on')->all());

        [$next] = $this->actingAs($this->officer())->getJson('/api/v1/legal/control-tower')->assertOk()->json('data.figures.cases_open.meta.cases');
        self::assertSame([(int) $case->id, '2027-02-10', 'hearing'], [$next['id'], $next['next_on'], $next['next_is']]);
    }

    #[Test]
    public function a_day_moves_with_its_paper_and_nothing_moves_once_the_case_is_over(): void
    {
        $case = $this->heard();

        foreach ([
            [['kind' => LegalCaseChange::ADJOURNED, 'hearing_on' => '2027-02-10'], 'an_adjournment_has_its_paper'],
            [['kind' => LegalCaseChange::ADJOURNED, 'paper' => self::ORDER, 'posture' => CaseVocabulary::BROUGHT_BY_US], 'an_adjournment_moves_a_day'],
            [['hearing_on' => '2027-01-13'], 'nothing_was_changed'],
            [['hearing_on' => null], 'missing:hearing_on'],
            [['filed_on' => null], 'missing:filed_on'],
            [['hearing_on' => '2026-11-01'], 'dates_are_ordered:hearing_on'],
        ] as [$given, $problem]) {
            $this->corrected($case, $given)->assertUnprocessable()->assertJsonPath('problems', [$problem]);
        }

        $over = $this->heard(['stage' => CaseVocabulary::SETTLED]);
        $this->corrected($over, ['posture' => CaseVocabulary::BROUGHT_BY_US])->assertUnprocessable()->assertJsonPath('problems', ['the_case_is_over']);

        self::assertSame(0, LegalCaseChange::query()->withoutGlobalScopes()->count());
        self::assertSame('2027-01-13', $case->fresh()?->hearing_on?->toDateString());
    }

    #[Test]
    public function nobody_corrects_what_they_may_not_read_or_shows_a_paper_they_could_not_open(): void
    {
        $case = $this->heard(['counterparty' => 'Saffron Trading']);
        $writer = $this->person('writer', [Permissions::LEGAL_MANAGE_OBLIGATIONS]);

        foreach (['description' => 'It was never heard.', 'counterparty' => 'Somebody Else', 'reference' => 'FIX-9'] as $field => $said) {
            $this->corrected($case, [$field => $said], $writer)->assertUnprocessable()->assertJsonPath('problems', ['not_shown_to_you']);
        }

        // The day by which to answer is there for every reader, and theirs to put right.
        $this->corrected($case, ['action_deadline' => '2027-01-05'], $writer)->assertOk();
        $this->corrected($case, ['action_deadline' => '2027-01-06'], $this->person('reader', []))->assertForbidden();

        $theirs = $this->anotherCompany('Harbour Goods', 'بضائع الميناء');
        $this->corrected($case, ['action_deadline' => '2027-01-06'], $this->person('stranger', [Permissions::LEGAL_MANAGE_OBLIGATIONS], $theirs))->assertNotFound();
        self::assertSame('2027-01-05', $case->fresh()?->action_deadline?->toDateString());

        // Another company's papers and one kept between the company and its lawyer are answered alike.
        $privileged = $this->paper($this->company(), null);
        $privileged->forceFill(['privileged_by' => $this->director()->id, 'privileged_at' => now(), 'privilege_reason' => 'Advice of counsel.'])->save();
        $moved = ['kind' => LegalCaseChange::ADJOURNED, 'hearing_on' => '2027-02-10'];

        foreach ([['document_id' => $this->paper($theirs, null)->id], ['document_id' => $privileged->id], ['correspondence_id' => $this->letter($theirs)->id]] as $paper) {
            $this->corrected($case, [...$moved, ...$paper])->assertUnprocessable()->assertJsonPath('problems', ['the_paper_was_not_found']);
        }

        $this->corrected($case, [...$moved, 'correspondence_id' => $this->letter($this->company())->id])->assertOk();
        self::assertSame('2027-02-10', $case->fresh()?->hearing_on?->toDateString());
    }

    /** A court or an opponent with a day beside it says who a matter is about, and the trail has other readers. */
    #[Test]
    public function the_trail_names_what_was_corrected_and_repeats_no_name(): void
    {
        $case = $this->heard(['counterparty' => 'Saffron Trading']);
        $this->corrected($case, [
            'counterparty' => 'Saffron Trading and Sons', 'forum_name' => 'Invented Court of Labour', 'action_deadline' => '2027-01-05',
        ])->assertOk();

        $entry = AuditLog::query()->where('action', CaseFile::CORRECTED)->sole();
        self::assertEquals(['action_deadline' => ['from' => null, 'to' => '2027-01-05']], $entry->changes);
        self::assertEqualsCanonicalizing(['counterparty', 'forum_name'], $entry->context['fields']);
    }

    /** @param  array<string, mixed>  $with */
    private function heard(array $with = []): LegalCase
    {
        return $this->matter($this->company(), $with + [
            'type' => CaseVocabulary::PROCEEDING, 'forum' => CaseVocabulary::COURT, 'forum_name' => 'Invented Court',
            'stage' => CaseVocabulary::HEARING_SET, 'filed_on' => '2026-12-01', 'hearing_on' => '2027-01-13',
        ]);
    }

    /** @param  array<string, mixed>  $given */
    private function corrected(LegalCase $case, array $given, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->officer())->postJson($this->caseUrl($case, '/corrections'), $given + ['kind' => LegalCaseChange::CORRECTED, 'reason' => self::WHY]);
    }

    private function caseUrl(LegalCase $case, string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$case->legal_entity_id.'/cases/'.$case->id.$rest;
    }
}
