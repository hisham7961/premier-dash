<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\RelatedParty;
use App\Models\User;
use App\Providers\Legal\DatedNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * The last day of an agreement between related parties and the day a dividend is payable: who is
 * shown them, who is told of them, and when they are done. Everything here is invented.
 */
final class AgreementAndDividendDatesTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private LegalEntity $theirs;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 09:00:00');
        $this->seedPermissions();
        [, $this->company, $other] = $this->seedCompanies();
        $place = $this->placeOnTheMap('KW');
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $place->id]);
        $this->theirs = $this->entityOf($other, ['jurisdiction_id' => $place->id]);
        $this->clerk = $this->clerkOf($this->company);
        $this->actingIn($this->clerk);
    }

    #[Test]
    public function a_dividend_stays_open_past_its_day_until_all_of_it_is_on_record_as_paid(): void
    {
        $holding = $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Example Owner', 'percentage' => '100'], '2024-01-01');
        $act = $this->declared($this->entity, '2026-12-10');
        $this->actingIn($this->clerk);
        self::assertSame(['A dividend is to be paid to the owners in 9 days'], $this->told());

        $this->travelTo('2026-12-23 09:00:00');
        self::assertSame(['2026-12-10'], array_column($this->calendar($this->clerk)['missed'], 'on'));
        self::assertSame(['The day to pay a dividend has passed, and not all of it is on record as paid'], $this->told());

        $this->pay($act, (int) $holding->id, '999.99', 'EX-1');
        self::assertCount(1, $this->calendar($this->clerk)['missed']);

        $this->pay($act, (int) $holding->id, '0.01', 'EX-2');
        self::assertSame([], $this->calendar($this->clerk)['missed']);
        self::assertSame([], $this->told());
        self::assertSame([true], array_column($this->calendar($this->clerk, '&with_settled=1&from=2026-12-01')['entries'], 'is_settled'));
    }

    #[Test]
    public function a_dividend_whose_day_was_over_when_it_was_put_on_record_is_neither_missed_nor_told_of(): void
    {
        $this->declared($this->entity, '2026-06-30');
        $this->actingIn($this->clerk);

        $shown = $this->calendar($this->clerk, '&from=2026-06-01');
        self::assertSame([[false, 'uncertain', 'nothing_says_whether_it_was_paid']], array_map(
            static fn (array $day): array => [$day['is_missed'], $day['standing']['code'], $day['because']['code']], $shown['entries'],
        ));
        self::assertSame([], $this->told());
    }

    #[Test]
    public function an_agreement_is_told_of_before_its_last_day_and_once_after_it_and_never_by_its_name(): void
    {
        $this->agreed($this->entity, ['effective_to' => '2026-12-10']);
        self::assertSame(['An agreement with a related party ends in 9 days'], $this->told(NotificationTypes::LEGAL_RENEWAL_DUE));

        $this->travelTo('2026-12-23 09:00:00');
        self::assertSame(['An agreement with a related party has ended'], $this->told(NotificationTypes::LEGAL_RENEWAL_DUE));
        self::assertStringNotContainsString('Sister', (string) json_encode($this->candidates(NotificationTypes::LEGAL_RENEWAL_DUE)));
        self::assertSame([], $this->calendar($this->clerk)['missed']);

        // Extended on the agreement itself, and so nowhere else.
        IntercompanyArrangement::query()->withoutLegalEntityScope()->update(['effective_to' => '2027-01-05']);
        $day = $this->calendar($this->clerk)['entries'][0];
        self::assertSame(['2027-01-05', 'Loan from Example Sister'], [$day['on'], $day['title']['en']]);
        self::assertSame([null, true], [$this->calendar($this->readerOf($this->company))['entries'][0]['title'], $this->calendar($this->readerOf($this->company))['entries'][0]['is_title_withheld']]);

        // The other side turns out to be an entity of the owner's own, which this clerk does not hold.
        RelatedParty::query()->withoutLegalEntityScope()->update(['counterparty_legal_entity_id' => $this->theirs->id]);
        $day = $this->calendar($this->clerk)['entries'][0];
        self::assertSame(['2027-01-05', null, true], [$day['on'], $day['title'], $day['is_title_withheld']]);
    }

    #[Test]
    public function the_days_of_a_company_out_of_reach_are_neither_shown_nor_told_of_here(): void
    {
        $this->agreed($this->theirs, ['effective_to' => '2026-12-10']);
        $this->declared($this->theirs, '2026-12-10');
        $this->declared($this->theirs, null);
        $this->actingIn($this->clerk);

        self::assertSame([[], [], []], array_values(array_intersect_key($this->calendar($this->clerk), array_flip(['missed', 'entries', 'undated']))));
        self::assertSame([], [...$this->told(), ...$this->told(NotificationTypes::LEGAL_RENEWAL_DUE)]);
    }

    private function declared(LegalEntity $entity, ?string $payableOn): LegalGovernanceAct
    {
        return $this->recordedAct($entity, GovernanceActKind::DIVIDEND_DECLARATION, array_filter([
            'total_amount' => '1000.00', 'currency' => 'KWD', 'record_date' => '2026-06-01', 'payment_date' => $payableOn,
        ]), ['decided_on' => '2026-05-20']);
    }

    /** @param  array<string, ?string>  $terms */
    private function agreed(LegalEntity $entity, array $terms): void
    {
        $party = RelatedParty::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'name' => 'Example Sister', 'basis' => CrossBorderVocabulary::CONTROL,
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2024-01-01', 'recorded_at' => now(), 'recorded_by' => $this->clerk->id,
        ]);
        IntercompanyArrangement::query()->withoutLegalEntityScope()->create($terms + [
            'legal_entity_id' => $entity->id, 'related_party_id' => $party->id, 'kind' => CrossBorderVocabulary::LOAN,
            'our_side' => CrossBorderVocabulary::RECEIVER, 'title' => 'Loan from Example Sister', 'currency_code' => 'KWD',
            'effective_from' => '2026-01-01', 'principal' => '100', 'annual_rate_percent' => '5', 'day_count' => 'actual_365',
            'recorded_by' => $this->clerk->id,
        ]);
    }

    private function pay(LegalGovernanceAct $act, int $holding, string $amount, string $reference): void
    {
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, "governance-acts/{$act->id}/dividend-payments"), [
            'holding_id' => $holding, 'paid_on' => '2026-12-12', 'amount' => $amount, 'tax_withheld' => '0', 'reference' => $reference,
        ])->assertCreated();
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function calendar(User $reader, string $query = ''): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/legal/calendar?kinds[]=agreement&kinds[]=dividend'.$query)->assertOk()->json('data');
    }

    /** @return list<string> */
    private function told(string $type = NotificationTypes::LEGAL_DEADLINE_APPROACHING): array
    {
        return array_map(static fn (Candidate $one): string => $one->title, $this->candidates($type));
    }

    /** @return list<Candidate> */
    private function candidates(string $type): array
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => app(DatedNotices::class)->of($this->entity, $type));
    }
}
