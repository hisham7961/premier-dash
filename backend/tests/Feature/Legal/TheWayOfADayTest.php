<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalHoliday;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WorksTheQueue;
use Tests\TestCase;

/**
 * A day on the legal calendar through its real address: read off the record it belongs to, moved by
 * a worker once the days off of the place are known, and seen by nobody of another company.
 *
 * The place, its rule and its holiday are invented.
 */
final class TheWayOfADayTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WorksTheQueue;

    private const WINDOW = 'from=2027-01-01&to=2027-02-28';

    private Company $company;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $reader;

    private User $stranger;

    private LegalRuleVersion $dates;

    private int $duty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->company, $another] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('ZZ', 'ZZ');
        $this->place->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
        $this->entityOf($another, ['name' => 'Example Components', 'jurisdiction_id' => $this->place->id]);
        $this->reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->stranger = $this->userWith([Permissions::LEGAL_VIEW], [(int) $another->id]);

        // Twenty-nine days after the quarter ends, and not on a day off.
        $this->dates = $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 29, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY], key: 'duty.date', packCode: 'FIX.licensing', topic: 'licensing', publish: false);
        $return = $this->approvedRule($this->place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-1', 'frequency' => 'quarter', 'dated_by' => 'duty.date'], key: 'duty.return', packCode: 'FIX.licensing', topic: 'licensing');
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);
        $this->duty = (int) $this->actingAs($clerk)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/obligations', [
            'legal_rule_id' => $return->legal_rule_id, 'period' => '2026-Q4', 'basis' => 'Our adviser said so.',
        ])->assertCreated()->json('data.id');
    }

    #[Test]
    public function a_day_stands_where_its_record_has_it_and_moves_when_a_worker_has_moved_that(): void
    {
        $this->workWaits();
        $answer = $this->actingAs($this->reader)->getJson($this->calendar())->assertOk();
        self::assertSame(['missed', 'entries', 'undated', 'holidays'], array_keys($answer->json('data')));
        self::assertSame(['from', 'to', 'today', 'counts', 'limit', 'kinds', 'working_days'], array_keys($answer->json('meta')));

        $day = $this->theDay();
        self::assertSame(
            ['2027-01-29', (int) $this->dates->id, null, 'may_move', 'uncertain'],
            [$day['on'], $day['rule_version_id'], $day['moved_from'], $day['day_off']['code'], $day['standing']['code']],
        );
        self::assertSame($day['on'], $this->stored()->due_on?->toDateString());

        // The 29th is a Friday, and the 31st, the first day after the weekend, is a holiday.
        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $on = '/api/v1/legal/jurisdictions/'.$this->place->id;
        $weekend = ['days' => [5, 6], 'source_reference' => 'Fixture decree'];
        $year = ['is_complete' => true, 'source_reference' => 'Fixture decree', 'days' => [['on' => '2027-01-31', 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري']]];

        $this->actingAs($this->reader)->putJson($on.'/weekend', $weekend)->assertForbidden();
        $this->actingAs($this->reader)->putJson($on.'/holidays/2027', $year)->assertForbidden();
        self::assertSame(0, LegalHoliday::query()->count());

        $this->actingAs($curator)->putJson($on.'/weekend', $weekend)->assertOk()->assertJsonPath('data.weekend.days', [5, 6]);
        $this->actingAs($curator)->putJson($on.'/holidays/2027', $year)->assertOk()->assertJsonPath('meta.entities_asked_again', 1);
        $this->assertDatabaseHas('legal_holidays', ['jurisdiction_id' => $this->place->id, 'observed_on' => '2027-01-31', 'recorded_by' => $curator->id]);

        // Known is not yet worked out, and the calendar shows what is on record.
        self::assertSame(['ReevaluateLegalEntity', 'ReevaluateLegalEntity'], $this->waitingWork());
        self::assertSame('2027-01-29', $this->theDay()['on']);

        $this->aWorkerComes();

        $stored = $this->stored();
        self::assertSame(['2027-02-01', '2027-01-29'], [$stored->due_on?->toDateString(), $stored->due_moved_from?->toDateString()]);
        $day = $this->theDay();
        self::assertSame(['2027-02-01', '2027-01-29', 'confirmed'], [$day['on'], $day['moved_from'], $day['standing']['code']]);
    }

    #[Test]
    public function it_takes_the_right_to_look_and_says_nothing_of_another_company(): void
    {
        self::assertSame(['duty:'.$this->duty.':falls_due'], array_column($this->entriesFor($this->reader), 'key'));

        $this->actingAs($this->stranger)->getJson($this->calendar().'&entity='.$this->entity->id)->assertNotFound();
        $this->actingAs($this->stranger)->getJson($this->calendar().'&company='.$this->company->id)->assertNotFound();
        $answer = $this->actingAs($this->stranger)->getJson($this->calendar())->assertOk()
            ->assertJsonPath('meta.counts', ['missed' => 0, 'entries' => 0, 'undated' => 0, 'uncertain' => 0]);
        self::assertStringNotContainsString('Example Trading', (string) $answer->getContent());

        $blind = $this->userWith([Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);
        $this->actingAs($blind)->getJson($this->calendar())->assertForbidden()->assertJsonStructure(['error', 'message', 'message_ar']);
    }

    private function calendar(): string
    {
        return '/api/v1/legal/calendar?'.self::WINDOW;
    }

    /** @return list<array<string, mixed>> */
    private function entriesFor(User $whom): array
    {
        return $this->actingAs($whom)->getJson($this->calendar())->assertOk()->json('data.entries');
    }

    /** @return array<string, mixed> the one entry of the one duty */
    private function theDay(): array
    {
        $entries = $this->entriesFor($this->reader);
        self::assertCount(1, $entries);
        self::assertSame('duty:'.$this->duty.':falls_due', $entries[0]['key']);

        return $entries[0];
    }

    private function stored(): LegalObligation
    {
        return LegalObligation::query()->withoutGlobalScopes()->findOrFail($this->duty);
    }
}
