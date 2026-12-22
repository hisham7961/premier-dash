<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Jobs\RenewLicences;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * A licence that is about to end is a duty to renew it, once, on the register every duty is on.
 */
final class LicenceRenewalTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->placeOnTheMap('AE')->id]);
    }

    #[Test]
    public function one_that_ends_soon_makes_one_duty_and_looking_again_makes_no_more(): void
    {
        $ends = BusinessTime::today()->addDays(60)->toDateString();
        $soon = $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Trade licence Zephyr', 'expires_on' => $ends]);
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Not for a while', 'expires_on' => BusinessTime::today()->addDays(200)->toDateString()]);
        $this->factOn($this->entity, LegalFactKey::CERTIFICATE, ['label' => 'No end on record']);
        // A model suggested it and nobody has said it is so.
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Suggested', 'expires_on' => $ends], more: ['provenance' => 'ai_proposed']);

        $this->look($this->entity);
        $this->look($this->entity);

        $duty = $this->duties()->sole();
        $this->assertSame(
            [LicenceRenewals::DUTY, $ends, (int) $soon->id, (int) $this->entity->jurisdiction_id, 'licensing', LegalObligation::MANUAL, LegalObligation::PENDING],
            [$duty->obligation_key, $duty->due_on->toDateString(), (int) $duty->due_fact_id, (int) $duty->jurisdiction_id, $duty->topic, $duty->origin, $duty->compliance_status],
        );
        $this->assertSame([null, null], [$duty->legal_rule_id, $duty->due_rule_version_id], 'no rule said so, and none is claimed');
        $this->assertSame(['en' => 'Renew a licence or a certificate before it ends', 'ar' => 'تجديد ترخيص أو شهادة قبل انتهاء المدة'], $duty->called());
        $this->assertStringNotContainsString('Zephyr', (string) json_encode($duty->getAttributes()), 'what the licence is called stays on the record');

        // Its history starts the day it was put on, like any other duty's.
        $first = LegalObligationEvaluation::query()->withoutLegalEntityScope()->sole();
        $this->assertSame(
            [(int) $duty->id, 1, LegalObligation::PENDING, LegalObligationEvaluation::FIRST],
            [(int) $first->legal_obligation_id, $first->sequence, $first->compliance_status, $first->cause],
        );
    }

    #[Test]
    public function it_is_owed_where_the_licence_says_and_nowhere_is_never_guessed(): void
    {
        $free = $this->placeOnTheMap('AE-FZ', 'AE', 'free_zone', $this->placeOnTheMap('AE'));
        $ends = BusinessTime::today()->addDays(10)->toDateString();
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Free zone licence', 'jurisdiction_code' => 'AE-FZ', 'expires_on' => $ends]);
        $this->look($this->entity);
        $this->assertSame((int) $free->id, (int) $this->duties()->sole()->jurisdiction_id);

        $nowhere = $this->entityOf(null, ['name' => 'Example Components']);
        $licence = $this->factOn($nowhere, LegalFactKey::LICENCE, ['label' => 'Somewhere', 'expires_on' => $ends]);
        $done = app(LegalEntityContext::class)->runOnly((int) $nowhere->id, fn (): array => app(LicenceRenewals::class)->bringUpToDate($nowhere));
        $this->assertSame(['raised' => 0, 'closed' => 0, 'nowhere' => [(int) $licence->id]], $done);
    }

    #[Test]
    public function renewing_it_closes_the_duty_and_puts_the_next_one_on_when_its_time_comes(): void
    {
        $clerk = $this->clerkOf($this->company);
        $ends = BusinessTime::today()->addDays(20)->toDateString();
        $old = $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::LICENCE, 'effective_from' => '2025-01-01', 'value' => ['label' => 'Trade licence', 'expires_on' => $ends],
        ])->assertCreated()->json('data.id');
        $duty = $this->duties()->sole();
        $this->assertSame((int) $old, (int) $duty->due_fact_id);

        // Renewed for a year: whoever renewed it sees the old duty closed, with why.
        $next = BusinessTime::today()->addDays(385)->toDateString();
        $new = $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::LICENCE, 'effective_from' => BusinessTime::today()->toDateString(), 'supersedes' => $old,
            'value' => ['label' => 'Trade licence', 'expires_on' => $next],
        ])->assertCreated()->json('data.id');

        $duty->refresh();
        $this->assertSame([LegalObligation::CLOSED, 'The licence on record was renewed or changed.'], [$duty->lifecycle_state, $duty->closure_reason]);

        // A year on, the renewed one comes near its own end and has a duty of its own.
        $this->travelTo(BusinessTime::today()->addDays(300));
        $this->look($this->entity);
        $open = $this->duties()->where('lifecycle_state', '!=', LegalObligation::CLOSED)->sole();
        $this->assertSame([$next, (int) $new], [$open->due_on->toDateString(), (int) $open->due_fact_id]);
    }

    #[Test]
    public function a_licence_taken_off_the_record_leaves_no_duty_open_and_the_closed_one_can_still_be_read(): void
    {
        $licence = $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'A mistake', 'expires_on' => BusinessTime::today()->addDays(5)->toDateString()]);
        $this->look($this->entity);
        $licence->forceFill(['withdrawn_at' => now(), 'closing_note' => 'Another company\'s licence'])->save();
        $this->look($this->entity);

        $duty = $this->duties()->sole();
        $this->assertSame([LegalObligation::CLOSED, 'The licence this came from was taken off the record.'], [$duty->lifecycle_state, $duty->closure_reason]);

        // One that lapsed last month is still to be renewed. One that lapsed years ago is a gap in
        // the record, and saying so every day would teach people not to look.
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Lapsed', 'expires_on' => BusinessTime::today()->subDays(30)->toDateString()]);
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Long gone', 'expires_on' => BusinessTime::today()->subDays(900)->toDateString()]);
        $this->look($this->entity);
        $this->assertCount(1, $this->duties()->where('lifecycle_state', '!=', LegalObligation::CLOSED));
    }

    #[Test]
    public function the_day_queues_one_look_for_each_registered_company_and_a_look_reads_only_its_own(): void
    {
        $ends = BusinessTime::today()->addDays(30)->toDateString();
        $second = $this->entityOf(null, ['name' => 'Example Components', 'jurisdiction_id' => $this->placeOnTheMap('AE')->id]);
        $planned = $this->entityOf(null, ['name' => 'Example Newco', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft']);

        foreach ([$this->entity, $second, $planned] as $each) {
            $this->factOn($each, LegalFactKey::LICENCE, ['label' => 'Licence', 'expires_on' => $ends]);
        }

        Queue::fake();
        $this->artisan('premier:licence-renewals')->expectsOutputToContain('2 companies queued')->assertSuccessful();
        $asked = Queue::pushed(RenewLicences::class)->map(static fn (RenewLicences $job): int => $job->legalEntityId)->sort()->values()->all();
        $this->assertSame([(int) $this->entity->id, (int) $second->id], $asked);

        $this->look($this->entity);
        $this->assertSame([(int) $this->entity->id], $this->duties()->pluck('legal_entity_id')->map(intval(...))->all());
        $this->look($planned);
        $this->assertCount(1, $this->duties(), 'a company nobody has formed has nothing to renew');
    }

    #[Test]
    public function the_database_holds_a_date_to_the_licence_it_came_from(): void
    {
        $other = $this->entityOf(null, ['name' => 'Example Components']);
        $theirs = $this->factOn($other, LegalFactKey::LICENCE, ['label' => 'Theirs', 'expires_on' => '2027-01-31']);
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Ours', 'expires_on' => BusinessTime::today()->addDays(5)->toDateString()]);
        $this->look($this->entity);
        $duty = $this->duties()->sole();

        foreach ([['due_fact_id' => $theirs->id], ['due_fact_id' => null]] as $change) {
            try {
                DB::transaction(fn () => DB::table('legal_obligations')->where('id', $duty->id)->update($change));
                $this->fail('a duty was given a date nothing on this company\'s record says');
            } catch (QueryException $refusal) {
                $this->assertMatchesRegularExpression('/due_fact|due_date_names_its_rule/', $refusal->getMessage());
            }
        }
    }

    private function look(LegalEntity $entity): void
    {
        app()->call([new RenewLicences((int) $entity->id), 'handle']);
    }

    /** @return Collection<int, LegalObligation> */
    private function duties(): Collection
    {
        return LegalObligation::query()->withoutGlobalScopes()->where('obligation_key', LicenceRenewals::DUTY)->orderBy('id')->get();
    }
}
