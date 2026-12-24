<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Tax\TaxLedger;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RunsATaxLedger;
use Tests\TestCase;

/**
 * Taking an approved figure off a tax register.
 *
 * A revision keeps the period of what it revises, so a figure approved against the wrong year could
 * be replaced by nothing and the right year could not be recorded beside it. What is asked here is
 * that it can come off, that only an approval takes it off, and that nothing about it is lost.
 */
final class TaxLedgerReleaseTest extends TestCase
{
    use RefreshDatabase;
    use RunsATaxLedger;

    private const REASON = 'The year was mistyped when this was recorded.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedATaxLedger();
    }

    #[Test]
    #[DataProvider('registers')]
    public function a_figure_recorded_against_the_wrong_period_comes_off_and_the_right_one_goes_on(string $register): void
    {
        $wrong = $this->carried($register, '40000', ['period_from' => '2024-06-01', 'period_to' => '2025-05-31']);
        $approval = $this->askToRelease($register, $wrong);

        // Asked for, and still what the accounts carry.
        self::assertTrue($this->served($register)['entries'][$wrong]['is_carried']);
        $this->grant($approval);
        self::assertTrue($this->served($register)['entries'][$wrong]['is_carried']);

        $this->release($register, $wrong, $approval)->assertOk()->assertJsonPath('data.status', 'released');

        $served = $this->served($register);
        $entry = $served['entries'][$wrong];

        self::assertFalse($entry['is_carried']);
        self::assertSame('released', $entry['status']);
        self::assertSame(self::REASON, $entry['release_note']);
        self::assertNotNull($entry['released_at']);
        self::assertNotNull($entry['decided_at'], 'When it was approved is still on the row.');
        self::assertSame('40000.000', $entry[$this->figureOf($register)]['value'], 'The figure somebody cited is still there to read.');
        self::assertSame(['carried' => 0, 'awaiting_decision' => 0, 'superseded' => 0, 'released' => 1], array_intersect_key(
            $served['counts'],
            array_flip(['carried', 'awaiting_decision', 'superseded', 'released']),
        ));

        // The right period shares days with the wrong one, and is no longer refused for it.
        $right = $this->carried($register);
        self::assertTrue($this->served($register)['entries'][$right]['is_carried']);

        $row = $this->stored($register, $wrong);
        self::assertSame((int) $this->staff('decider')->id, (int) $row->released_by);
        self::assertSame((int) $this->staff('decider')->id, (int) $row->decided_by);
    }

    /** Asked for, decided, used: a page shows which of the three is next without keeping a count of its own. */
    #[Test]
    #[DataProvider('registers')]
    public function an_entry_says_which_approval_its_next_step_waits_for(string $register): void
    {
        $waitsFor = fn (int $id): ?array => $this->served($register)['entries'][$id]['approval'];

        $id = $this->propose($register);
        self::assertNull($waitsFor($id), 'Nobody has asked.');

        $toCarry = $this->askForApproval($register, $id);
        self::assertSame(['id' => $toCarry, 'status' => 'pending'], $waitsFor($id));
        $this->grant($toCarry);
        self::assertSame(['id' => $toCarry, 'status' => 'approved'], $waitsFor($id));
        $this->spend($register, $id, $toCarry)->assertOk();
        self::assertNull($waitsFor($id), 'It was used.');

        $toRelease = $this->grant($this->askToRelease($register, $id));
        self::assertSame(['id' => $toRelease, 'status' => 'approved'], $waitsFor($id));

        // Taken back while its request was still open: there is no next step to wait for.
        $other = $this->propose($register, '300', ['period_from' => '2023-01-01', 'period_to' => '2023-12-31']);
        $this->askForApproval($register, $other);
        $this->actingAs($this->staff('proposer'))->postJson($this->stepUrl($register, $other, 'withdraw'), ['note' => 'Entered twice by mistake.'])->assertOk();
        self::assertNull($waitsFor($other));
    }

    #[Test]
    public function a_register_says_why_it_refused_in_both_languages(): void
    {
        $this->carried(self::CREDITS);
        $said = fn (string $register, array $with): array => $this->actingAs($this->staff('proposer'))
            ->postJson($this->registerUrl($register), $this->draft($register, '700', $with))
            ->assertStatus(422)->json('details');

        self::assertSame([[
            'code' => 'the_period_has_not_ended', 'en' => 'This period has not ended yet.', 'ar' => 'لم تنتهِ هذه الفترة بعد.',
        ]], $said(self::RESULTS, ['period_from' => '2098-01-01', 'period_to' => '2098-12-31']));

        $id = $this->carried(self::PROVISIONS);
        $revised = $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl(self::PROVISIONS, $id, 'supersede'), [...$this->claim(self::PROVISIONS, '10', []), 'period_from' => '2020-01-01'])
            ->assertStatus(422)->json('details.0');
        self::assertSame('A revision keeps the first day of the period of the figure it revises.', $revised['en']);
        self::assertSame('يُبقي التعديل على أول يوم من الفترة كما في الرقم الذي يعدّله.', $revised['ar']);
    }

    #[Test]
    #[DataProvider('registers')]
    public function whoever_decides_is_shown_the_figure_and_the_reason(string $register): void
    {
        $id = $this->carried($register);
        $approval = $this->askToRelease($register, $id);

        $shown = $this->actingAs($this->staff('decider'))
            ->getJson('/api/v1/legal/approvals/'.$approval)
            ->assertOk()
            ->json('data');

        self::assertSame('legal.tax_ledger.release', $shown['operation']);
        self::assertSame(__('legal.approval_operation')['legal.tax_ledger.release'], $shown['operation_label']);
        self::assertSame('40000.000000', $shown['payload'][$this->figureOf($register)]);
        self::assertSame('2025-12-31', $shown['payload']['period_to']);
        self::assertSame(self::REASON, $shown['payload']['reason']);

        // The sentence behind the figure is read on the register, by whoever may read the register.
        self::assertStringNotContainsString('fixture adviser', json_encode($shown, JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    #[DataProvider('registers')]
    public function nothing_comes_off_without_an_approval_to_take_it_off(string $register): void
    {
        $id = $this->carried($register);
        $toCarry = (int) Approval::query()->withoutGlobalScopes()->where('subject_id', $id)->value('id');
        $pending = $this->askToRelease($register, $id);

        // The approval that put it on, one nobody has decided, and one that does not exist.
        foreach ([[$toCarry, 'unknown:approval'], [$pending, 'not_approved'], [999_999, 'unknown:approval']] as [$approval, $problem]) {
            $this->release($register, $id, $approval)->assertStatus(422)->assertJsonPath('problems', [$problem]);
        }

        // Nor the approval to take a different one off.
        $other = $this->carried($register, '700', ['period_from' => '2023-01-01', 'period_to' => '2023-12-31']);
        $this->release($register, $id, $this->grant($this->askToRelease($register, $other)))
            ->assertStatus(422)
            ->assertJsonPath('problems', ['digest_mismatch']);

        self::assertSame('approved', $this->stored($register, $id)->status);
        self::assertSame('approved', $this->stored($register, $other)->status);
    }

    #[Test]
    #[DataProvider('registers')]
    public function asking_and_taking_off_are_the_two_grants_that_proposing_and_carrying_are(string $register): void
    {
        $id = $this->carried($register);
        $approval = $this->grant($this->askToRelease($register, $id));

        foreach (['reader', 'reader without the exposure grant', 'decider'] as $role) {
            $this->actingAs($this->staff($role))
                ->postJson($this->stepUrl($register, $id, 'release-approval'), ['reason' => self::REASON])
                ->assertForbidden();
        }

        foreach (['reader', 'reader without the exposure grant', 'proposer'] as $role) {
            $this->actingAs($this->staff($role))
                ->postJson($this->stepUrl($register, $id, 'release'), ['approval_id' => $approval])
                ->assertForbidden();
        }

        self::assertTrue($this->stored($register, $id)->isCarried());
    }

    #[Test]
    #[DataProvider('registers')]
    public function another_companys_staff_reach_neither_step(string $register): void
    {
        $id = $this->carried($register);
        $approval = $this->grant($this->askToRelease($register, $id));

        $other = Company::query()->withoutGlobalScopes()->where('id', '<>', $this->company->id)->firstOrFail();
        $stranger = $this->userWith(['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure', 'tax.prepare_calculations', 'tax.review_calculations'], [(int) $other->id]);

        $this->actingAs($stranger)->postJson($this->stepUrl($register, $id, 'release-approval'), ['reason' => self::REASON])->assertNotFound();
        $this->actingAs($stranger)->postJson($this->stepUrl($register, $id, 'release'), ['approval_id' => $approval])->assertNotFound();

        self::assertTrue($this->stored($register, $id)->isCarried());
    }

    #[Test]
    #[DataProvider('registers')]
    public function only_a_carried_entry_can_come_off(string $register): void
    {
        $open = $this->propose($register);
        $original = $this->carried($register, '40000', ['period_from' => '2024-01-01', 'period_to' => '2024-12-31']);

        // Granted while it was carried, and useless once a revision took its place.
        $granted = $this->grant($this->askToRelease($register, $original));
        $revision = $this->carry($register, $this->revise($register, $original));

        $this->release($register, $original, $granted)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::ONLY_CARRIED_IS_RELEASED]);
        self::assertFalse($this->wasSpent($granted), 'Knowable beforehand, so the approval is not spent finding out.');

        $this->release($register, $revision, $this->grant($this->askToRelease($register, $revision)))->assertOk();

        foreach ([$open, $original, $revision] as $id) {
            $this->actingAs($this->staff('proposer'))
                ->postJson($this->stepUrl($register, $id, 'release-approval'), ['reason' => self::REASON])
                ->assertStatus(422)
                ->assertJsonPath('problems', [TaxLedger::ONLY_CARRIED_IS_RELEASED]);
        }
    }

    #[Test]
    #[DataProvider('registers')]
    public function a_release_needs_a_reason_somebody_could_judge(string $register): void
    {
        $id = $this->carried($register);

        foreach ([[], ['reason' => ''], ['reason' => 'wrong']] as $body) {
            $this->actingAs($this->staff('proposer'))
                ->postJson($this->stepUrl($register, $id, 'release-approval'), $body)
                ->assertStatus(422)
                ->assertJsonValidationErrors('reason');
        }

        // The register holds the same floor for a caller that is not the route.
        $this->be($this->staff('proposer'));
        [$approval, $problems] = $this->engineOf($register)->requestRelease($this->stored($register, $id), $this->staff('proposer'), ' short ');
        self::assertNull($approval);
        self::assertSame(['too_short:reason'], $problems);
    }

    #[Test]
    #[DataProvider('registers')]
    public function the_database_keeps_a_released_row_as_it_keeps_an_approved_one(string $register): void
    {
        $table = $this->tableOf($register);
        $figure = $this->figureOf($register);
        $id = $this->carried($register);
        $off = ['status' => 'released', 'released_at' => now(), 'release_note' => self::REASON];

        $refused = [
            'released with no reason' => fn () => DB::table($table)->where('id', $id)->update(['status' => 'released', 'released_at' => now()]),
            'released with no date' => fn () => DB::table($table)->where('id', $id)->update(['status' => 'released', 'release_note' => self::REASON]),
            'released and changed at once' => fn () => DB::table($table)->where('id', $id)->update([...$off, $figure => '1']),
            'a name on a row nobody released' => fn () => DB::table($table)->where('id', $id)->update(['released_by' => $this->staff('decider')->id]),
        ];

        foreach ($refused as $what => $statement) {
            $this->assertRefused($statement, $what);
        }

        $this->release($register, $id, $this->grant($this->askToRelease($register, $id)))->assertOk();

        $kept = [
            'its figure changed' => fn () => DB::table($table)->where('id', $id)->update([$figure => '1']),
            'its reason changed' => fn () => DB::table($table)->where('id', $id)->update(['release_note' => 'Another reason altogether.']),
            'carried again' => fn () => DB::table($table)->where('id', $id)->update(['status' => 'approved', 'released_at' => null, 'release_note' => null, 'released_by' => null]),
            'another name on it' => fn () => DB::table($table)->where('id', $id)->update(['released_by' => $this->staff('proposer')->id]),
            'deleted' => fn () => DB::table($table)->where('id', $id)->delete(),
        ];

        foreach ($kept as $what => $statement) {
            $this->assertRefused($statement, $what);
        }

        // Somebody leaving takes their name with them, and nothing else.
        DB::table($table)->where('id', $id)->update(['released_by' => null]);
        self::assertSame(self::REASON, $this->stored($register, $id)->release_note);
    }

    /** Every later balance is worked out from the results that are carried, and from no others. */
    #[Test]
    public function a_released_result_leaves_the_loss_schedule(): void
    {
        $id = $this->carried(self::RESULTS, '-9000');
        $url = '/api/v1/legal/entities/'.$this->entity->id.'/tax-loss-schedule?tax_type='.TaxType::CORPORATE_INCOME;
        $rows = fn (): array => $this->actingAs($this->staff('reader'))->getJson($url)->assertOk()->json('data');

        self::assertStringContainsString('2025-12-31', json_encode($rows()));

        $this->release(self::RESULTS, $id, $this->grant($this->askToRelease(self::RESULTS, $id)))->assertOk();

        self::assertStringNotContainsString('2025-12-31', json_encode($rows()));
    }

    private function askToRelease(string $register, int $id): int
    {
        return (int) $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl($register, $id, 'release-approval'), ['reason' => self::REASON])
            ->assertCreated()
            ->json('data.approval_id');
    }

    private function release(string $register, int $id, int $approvalId): TestResponse
    {
        return $this->actingAs($this->staff('decider'))
            ->postJson($this->stepUrl($register, $id, 'release'), ['approval_id' => $approvalId]);
    }

    private function assertRefused(callable $statement, string $what): void
    {
        try {
            DB::transaction(static fn () => $statement());
        } catch (QueryException $refused) {
            self::assertSame('23514', $refused->errorInfo[0] ?? null, $what);

            return;
        }

        self::fail('The database accepted an entry '.$what.'.');
    }

    #[Test]
    #[DataProvider('registers')]
    public function a_figure_taken_off_the_register_is_on_the_trail_like_one_put_on_it(string $register): void
    {
        $id = $this->carried($register);
        $approval = (int) $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl($register, $id, 'release-approval'), ['reason' => 'Recorded against the wrong year.'])->assertCreated()->json('data.approval_id');
        $this->grant($approval);
        $this->actingAs($this->staff('decider'))->postJson($this->stepUrl($register, $id, 'release'), ['approval_id' => $approval])->assertOk();

        $trail = AuditLog::query()->withoutGlobalScopes()->where('subject_type', $this->modelOf($register))->where('subject_id', (string) $id)->pluck('action')->all();
        self::assertNotSame([], array_filter($trail, static fn (string $what): bool => str_ends_with($what, '.carried')), implode(', ', $trail));
        self::assertNotSame([], array_filter($trail, static fn (string $what): bool => str_ends_with($what, '.released')), implode(', ', $trail));
    }
}
