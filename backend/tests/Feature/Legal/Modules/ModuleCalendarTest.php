<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\Modules\Due\DueItems;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** The days the compliance areas have to meet, on the one legal calendar beside everybody else's. */
final class ModuleCalendarTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
        $this->entity();
        $this->manager();
    }

    /** @return array<string, mixed> */
    private function calendar(string $query = '', bool $trusted = false): array
    {
        return $this->actingAs($trusted ? $this->manager() : $this->reader())
            ->getJson('/api/v1/legal/calendar?entity='.$this->entity()->id.$query)->assertOk()->json();
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<string>
     */
    private static function told(array $entries): array
    {
        return array_map(static fn (array $entry): string => implode(' ', [
            $entry['kind']['code'], $entry['moment']['code'], $entry['on'] ?? 'no day', $entry['standing']['code'], $entry['title']['en'] ?? '(withheld)',
        ]), $entries);
    }

    #[Test]
    public function what_each_area_has_to_meet_is_on_the_calendar_and_leads_to_its_own_page(): void
    {
        $permit = $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-20']);
        $this->record('ip_asset', 'Fixture mark', ['asset_type' => 'trademark', 'registration_state' => 'registered', 'held_as' => 'owner', 'due_on' => '2026-07-10']);
        $this->record('workforce_document', '', ['document_type' => 'work_permit', 'person_name' => 'Fixture Worker', 'ends_on' => '2026-07-05'], ['retain_until' => '2026-07-06']);
        $rule = $this->clock('privacy.breach_notice', 20);
        $breach = $this->record('breach', 'Fixture incident', ['detected_at' => '2026-06-14T05:00:00+00:00', 'aware_at' => '2026-06-14T06:00:00+00:00']);
        $requirement = (int) $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
            'module_key' => 'insurance', 'source_class' => 'contract', 'counterparty' => 'Fixture Landlord', 'agreement_document_id' => $this->documentOnFile()->id,
            'title' => 'Insure the shop', 'due_on' => '2026-07-15',
        ])->assertCreated()->json('data.id');
        $control = (int) $this->postJson($this->url('internal-controls'), ['control_key' => 'PAY-1', 'title' => 'Two people release a payment', 'title_ar' => 'شخصان لإطلاق كل دفعة', 'test_frequency' => 'monthly'])->assertCreated()->json('data.id');
        $failure = (int) $this->postJson($this->url("internal-controls/{$control}/tests"), ['result' => 'ineffective', 'examined' => ['x'], 'severity' => 'high', 'period_start' => '2026-05-01', 'period_end' => '2026-05-31'])
            ->assertCreated()->json('data.exceptions.0.id');
        $this->patchJson($this->url("internal-controls/exceptions/{$failure}"), ['remediation_plan' => 'Change the mandate', 'target_date' => '2026-07-01'])->assertOk();

        $answer = $this->calendar();
        self::assertSame([
            // The team's own day, and the day it gave itself to put a failure right.
            'control put_right_by 2026-07-01 ours Two people release a payment',
            // Counted by an approved rule whose text somebody compared with the original.
            'register act_by 2026-07-04 confirmed Fixture incident',
            // A person's paper is called by its register. The day its data is erased asks nothing of anybody.
            'register runs_out 2026-07-05 recorded Employee document',
            'register falls_due 2026-07-10 recorded Fixture mark',
            'control test_by 2026-07-15 ours Two people release a payment',
            'requirement falls_due 2026-07-15 recorded Insure the shop',
            'register runs_out 2026-07-20 recorded Fixture permit',
        ], collect(self::told($answer['data']['entries']))->sortBy(static fn (string $line): string => explode(' ', $line)[2].$line)->values()->all());
        self::assertStringNotContainsString('Fixture Worker', json_encode($answer));

        $links = array_column($answer['data']['entries'], 'link', 'key');
        self::assertSame("/legal/controls/licences_permits/records/{$permit}?entity={$this->entity()->id}", $links["register:{$permit}:runs_out"]);
        self::assertSame("/legal/controls/insurance/requirements/{$requirement}?entity={$this->entity()->id}", $links["requirement:{$requirement}:falls_due"]);
        self::assertContains("/legal/controls/privacy/records/{$breach}?entity={$this->entity()->id}", $links);
        self::assertSame("/legal/controls/internal_controls?entity={$this->entity()->id}", $links["control:{$control}:test_by"]);
        self::assertCount(7, $links, 'every day has a key of its own');
        self::assertSame($rule->id, collect($answer['data']['entries'])->firstWhere('moment.code', 'act_by')['rule_version_id']);

        // Asked for one kind, it answers with that one.
        self::assertSame(['control', 'control'], array_column(array_column($this->calendar('&kinds[]=control')['data']['entries'], 'kind'), 'code'));
    }

    #[Test]
    public function a_day_that_passed_stays_until_it_is_met_and_an_entry_without_one_says_so(): void
    {
        $this->record('permit', 'Lapsed permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-03-01']);
        $this->record('security_certification', 'Certificate with no last day', ['standard' => 'Fixture standard', 'issuer' => 'Fixture Body', 'starts_on' => '2026-01-01']);
        $contract = $this->record('contract', 'Fixture lease', [
            'contract_type' => 'lease', 'parties' => ['Fixture Landlord'], 'value' => ['amount' => '90000', 'currency' => 'AED'], 'governing_law' => 'Fixture law',
            'starts_on' => '2026-01-01', 'ends_on' => '2027-06-30', 'renewal' => 'none',
        ], ['retain_until' => '2032-01-01']);
        $this->record('contract_obligation', 'Give notice', ['obligation_type' => 'notice', 'owed_by' => 'us', 'wording' => 'Give notice', 'due_on' => '2026-07-01'], [
            'parent_record_id' => $contract, 'provenance' => 'extracted', 'citation' => 'Clause 9', 'confidence' => 0.42,
        ]);

        $answer = $this->calendar();
        self::assertSame(['register runs_out 2026-03-01 recorded Lapsed permit'], self::told($answer['data']['missed']));
        self::assertSame([], $answer['data']['entries'], 'a day nobody has confirmed is not a day to act on');
        self::assertSame([
            'register runs_out no day not_worked_out Certificate with no last day',
            'register falls_due no day not_worked_out Give notice',
        ], self::told($answer['data']['undated']));
        self::assertSame(['no_last_day_is_on_record', 'its_date_is_only_a_suggestion'], array_column(array_column($answer['data']['undated'], 'because'), 'code'));

        // Renewed, it leaves by itself.
        $permit = (int) $answer['data']['missed'][0]['id'];
        $this->actingAs($this->manager())->patchJson($this->url("compliance-records/{$permit}"), ['fields' => ['ends_on' => '2027-03-01']])->assertOk();
        self::assertSame([], $this->calendar()['data']['missed']);
    }

    #[Test]
    public function a_closed_area_keeps_its_name_and_a_neighbour_is_not_on_it(): void
    {
        $this->record('kyc_party', '', ['party_role' => 'director', 'party_kind' => 'person', 'party_name' => 'Fixture Director', 'ends_on' => '2026-07-20'], ['retain_until' => '2030-01-01']);
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $this->grant($this->manager(), $neighbour);
        $this->record('permit', 'Permit next door', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-21'], entity: $neighbour);

        $seen = $this->calendar()['data']['entries'];
        self::assertSame([['register', true, null]], array_map(static fn (array $entry): array => [$entry['kind']['code'], $entry['is_title_withheld'], $entry['title']], $seen));
        self::assertSame(['Party verified for a bank'], array_column(array_column($this->calendar(trusted: true)['data']['entries'], 'title'), 'en'));

        // Without an entity named, the reader's own are read together, and this reader holds one.
        $all = $this->actingAs($this->reader())->getJson('/api/v1/legal/calendar')->assertOk();
        self::assertStringNotContainsString('Permit next door', $all->getContent());
        $both = $this->actingAs($this->manager())->getJson('/api/v1/legal/calendar?entity='.$neighbour->id)->assertOk();
        self::assertSame(['Permit next door'], array_column(array_column($both->json('data.entries'), 'title'), 'en'));
    }

    #[Test]
    public function a_day_the_law_gives_a_requirement_is_said_once_by_the_duty_it_was_read_from(): void
    {
        $rule = $this->rule('privacy.notice');
        $this->fact('activity.actual', ['label' => 'What it does', 'code' => 'x']);
        $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation'), ['module' => 'privacy'])->assertOk();
        $requirement = ComplianceRequirement::query()->withoutLegalEntityScope()->where('legal_rule_version_id', $rule->id)->sole();
        $requirement->forceFill(['due_on' => '2026-07-09', 'due_rule_version_id' => $rule->id])->save();
        self::assertSame([], $this->calendar()['data']['entries']);

        // One somebody set is the requirement's own.
        $requirement->forceFill(['due_rule_version_id' => null])->save();
        self::assertSame(['requirement'], array_column(array_column($this->calendar()['data']['entries'], 'kind'), 'code'));
    }

    #[Test]
    public function the_days_read_for_a_calendar_are_the_days_of_the_due_list_with_the_same_words_and_owner(): void
    {
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-20', 'due_on' => '2026-07-01']);
        $this->record('ip_asset', 'Fixture mark', ['asset_type' => 'trademark', 'registration_state' => 'registered', 'held_as' => 'owner', 'due_on' => '2026-07-10']);
        $passed = $this->record('permit', 'Passed permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-03-01']);
        $suggested = $this->record('permit', 'Read off a paper', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-02']);
        $checked = $this->record('permit', 'Checked permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-20']);
        ComplianceRecord::query()->whereKey($suggested)->toBase()->update([
            'provenance' => RecordVocabulary::EXTRACTED, 'confidence' => 0.9, 'citation' => 'until 2 July',
        ]);
        ComplianceRecord::query()->whereKey($checked)->toBase()->update(['confirmed_at' => now(), 'owner_user_id' => $this->manager()->id]);
        $this->runAs($this->manager());

        foreach (['2026-01-01', '2026-06-15'] as $from) {
            $items = array_values(array_filter(
                app(DueItems::class)->ofSeveral([(int) $this->entity()->id], 60, subjects: [DueItem::RECORD], since: CarbonImmutable::parse($from))['items'],
                static fn (DueItem $item): bool => $item->dueOn >= $from,
            ));
            $days = app(DueItems::class)->daysOnRecord([(int) $this->entity()->id], $from, '2026-08-14');
            ksort($days);

            self::assertSame(
                array_map(static fn (DueItem $item): array => [$item->dueOn.' '.$item->key, $item->subjectId, $item->title, $item->titleAr, $item->module, $item->ownerId, $item->checked, $item->jurisdictionId], $items),
                array_map(static fn (string $key, array $day): array => [$key, $day['id'], $day['title']['en'], $day['title']['ar'], $day['module'], $day['owner'], $day['checked'], $day['place']], array_keys($days), $days),
            );
            self::assertNotContains($suggested, array_column($days, 'id'), 'what nobody confirmed has a day');
            self::assertSame($from === '2026-01-01', in_array($passed, array_column($days, 'id'), true));
        }
    }

    #[Test]
    public function a_register_that_grows_is_counted_whole_and_asks_the_database_nothing_more(): void
    {
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-07-01']);
        $this->record('permit', 'Passed permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-03-01']);
        $this->calendar();
        [$few, $before] = $this->statementsOf(fn (): array => $this->calendar());

        $row = (array) ComplianceRecord::query()->toBase()->where('label', 'Fixture permit')->first();
        $gone = (array) ComplianceRecord::query()->toBase()->where('label', 'Passed permit')->first();
        unset($row['id'], $gone['id']);
        ComplianceRecord::query()->toBase()->insert(array_merge(...array_fill(0, 300, [$row, $gone])));

        [$many, $after] = $this->statementsOf(fn (): array => $this->calendar());
        self::assertSame([$few['meta']['counts']['entries'] + 300, $few['meta']['counts']['missed'] + 300], [$many['meta']['counts']['entries'], $many['meta']['counts']['missed']]);
        self::assertSame($before, $after);
        // The same day, asked for as a kind on its own and with what is settled, is no other day.
        self::assertSame($many['data']['missed'], $this->calendar('&with_settled=1')['data']['missed']);
    }

    /**
     * @param  Closure(): array<string, mixed>  $ask
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function statementsOf(Closure $ask): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $answer = $ask();
        DB::disableQueryLog();

        return [$answer, count(DB::getQueryLog())];
    }
}
