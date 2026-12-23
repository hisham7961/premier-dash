<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What an authority decided is counted once: on the risk, or on the tax it was charged on.
 *
 * Today is 10 December 2026. Somebody thought that this risk might come to 60. The books, the rates,
 * the authority and every amount are invented.
 */
final class FineOfARiskTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const WHY = 'Written in the decision of the invented authority.';

    private User $second;

    private LegalRisk $breach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->journalEntry($this->company, '2026-12-01', [['1010', '370.000', '0'], ['3000', '0', '370.000']], 'bank');
        $this->second = $this->userWithEverything([(int) $this->company->id]);
        $this->breach = $this->risk($this->entity, null, [
            'detected_on' => '2026-11-10', 'penalty_basis' => RiskVocabulary::ASSUMED, 'penalty_amount' => '60.000', 'penalty_currency' => 'KWD',
        ]);
    }

    #[Test]
    public function a_decided_fine_counts_once_and_the_estimate_stays_readable_as_one(): void
    {
        self::assertSame(['60.000', null], $this->exposed());
        $before = $this->statement();

        $case = $this->matter($this->entity);
        $cases = '/api/v1/legal/entities/'.$this->entity->id.'/cases/'.$case->id;
        $this->callAs($this->owner, 'POST', $cases.'/risks', ['legal_risk_id' => $this->breach->id, 'link' => CaseVocabulary::CONCERNS])->assertCreated();
        $standing = $this->fined(['legal_case_id' => $case->id])->assertCreated()->json('data.standing');

        self::assertSame(['80.000', '60.000', 'estimated', RiskVocabulary::ASSUMED], [
            $standing['amount']['value'], $standing['was']['figure']['value'], $standing['was']['figure']['state'], $standing['was']['basis'],
        ]);
        self::assertSame([null, '80.000'], $this->exposed());
        self::assertSame('80.000', $this->callAs($this->owner, 'GET', '/api/v1/legal/control-tower')->assertOk()->json('data.figures.penalties_imposed.value'));
        self::assertSame([['80.000', $this->breach->id]], array_map(
            static fn (array $fine): array => [$fine['amount']['value'], $fine['risk']['id']],
            $this->callAs($this->owner, 'GET', $cases)->assertOk()->json('data.fines'),
        ));

        // Nothing ties it to a bill in the books, so the firm balance does not know it.
        self::assertSame(['0.000', '80.000'], $this->lowerThan($before));

        $paid = $this->callAs($this->owner, 'POST', $this->breachUrl('/fine/payments'), ['amount' => '30.000', 'paid_on' => '2026-12-09', 'reference' => 'FIX-1'])->assertCreated();
        self::assertSame('50.000', $paid->json('data.left.value'));
        self::assertSame(['0.000', '50.000'], $this->lowerThan($before));
        self::assertSame([null, '80.000'], $this->exposed());

        // Turning the part of the center off ends no fine. What is owed leaves the cash all the same.
        $this->callAs($this->owner, 'PUT', '/api/v1/legal/modules/'.CapabilityRegister::RISKS, ['on' => false, 'legal_entity_id' => $this->entity->id])->assertOk();
        self::assertSame(['0.000', '50.000'], $this->lowerThan($before));
        self::assertStringNotContainsString('/legal/risks', (string) json_encode($this->statement()));
    }

    /** A cost somebody is bound to pay is paid with the part that lists cases on or off. */
    #[Test]
    public function a_committed_cost_stays_in_the_cash_when_the_cases_are_turned_off(): void
    {
        $before = $this->statement();
        DB::table('legal_costs')->insert([
            'legal_entity_id' => $this->entity->id, 'category' => 'advisor_fee', 'state' => 'committed', 'amount' => '70', 'currency' => 'KWD', 'due_on' => '2026-12-20',
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'description' => 'A record', 'description_ar' => 'سجل', 'recorded_at' => now(),
        ]);
        $counted = $this->lowerThan($before);
        self::assertContains('70.000', $counted);

        $this->callAs($this->owner, 'PUT', '/api/v1/legal/modules/cases', ['on' => false, 'legal_entity_id' => $this->entity->id])->assertOk();
        self::assertSame($counted, $this->lowerThan($before));
    }

    #[Test]
    public function asking_for_less_waits_for_somebody_else_who_may_see_the_amount(): void
    {
        $this->fined()->assertCreated();
        $asked = $this->fined(['amount' => '50.000', 'decided_on' => '2026-12-09', 'paper' => 'Decision 8 of the invented authority'])->assertCreated();
        self::assertSame(['80.000', '50.000', true], [
            $asked->json('data.standing.amount.value'), $asked->json('data.waiting.amount.value'), $asked->json('data.waiting.asks_for_less'),
        ]);
        self::assertNotEmpty($asked->json('meta.waits.text'));
        self::assertSame([null, '80.000'], $this->exposed());

        // The list of requests has other readers than the amount.
        $request = Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::RISK_FINE_LOWER)->sole();
        self::assertSame([], array_intersect(['amount', 'currency'], array_keys($request->payload)));
        self::assertSame([], array_intersect(['50.000', '50.000000'], array_map(strval(...), $request->payload)));

        // Whoever wrote it down does not agree to it, and nobody agrees to what they may not see.
        $this->agrees($this->owner, $request)->assertUnprocessable();
        $this->agrees($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [(int) $this->company->id]), $request)
            ->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_what_is_asked_for']);
        self::assertSame([null, '80.000'], $this->exposed());

        $this->agrees($this->second, $request)->assertOk();
        self::assertSame([null, '50.000'], $this->exposed());
        self::assertNotNull($request->fresh()?->consumed_at);
    }

    /** November's tax is set at 120. The fine is owed with it, and is not among the legal costs as well. */
    #[Test]
    public function a_fine_on_a_tax_is_owed_on_the_register_of_that_tax_and_nowhere_beside_it(): void
    {
        $letter = ['correspondence_id' => $this->letter($this->entity)->id, 'paper' => null];
        $assessed = $this->liability('assessed', '120.000', $letter)->assertCreated();
        $this->agrees($this->second, $this->request($assessed->json('data.approval.id')))->assertOk();
        $before = $this->statement();

        $this->fined([...$letter, 'tax' => $this->november()])->assertCreated()->assertJsonPath('data.standing.on_a_tax', true);
        self::assertSame(['80.000', '200.000'], $this->owedForNovember());
        self::assertSame([null, '80.000'], $this->exposed());
        self::assertSame(['80.000', '80.000'], $this->lowerThan($before));
        self::assertSame([], $this->statement()['inputs']['legal_costs']['items']);

        // Less of it waits for whoever agrees to what is taken off a tax.
        $less = $this->fined([...$letter, 'amount' => '30.000', 'decided_on' => '2026-12-09'])->assertCreated();
        self::assertSame(['30.000', true], [$less->json('data.waiting.amount.value'), $less->json('data.waiting.request.is_of_the_tax')]);
        self::assertSame(['80.000', '200.000'], $this->owedForNovember());
        self::assertSame([null, '80.000'], $this->exposed());

        $this->agrees($this->second, $this->request($less->json('data.waiting.request.id')))->assertOk();
        self::assertSame('150.000', $this->owedForNovember()[1]);
        self::assertSame([null, '30.000'], $this->exposed());
        self::assertSame(['30.000', '30.000'], $this->lowerThan($before));
    }

    #[Test]
    public function one_fine_is_not_typed_on_a_tax_as_well_and_moves_there_whole(): void
    {
        $this->fined()->assertCreated();
        $this->liability('penalty', '80.000')->assertUnprocessable()->assertJsonPath('problems', ['a_risk_has_this_fine']);

        $this->callAs($this->owner, 'POST', $this->breachUrl('/fine/tax-register'), ['tax' => $this->november()])->assertCreated()->assertJsonPath('data.standing.on_a_tax', true);
        self::assertSame('80.000', $this->owedForNovember()[0]);
        self::assertSame([null, '80.000'], $this->exposed());
        self::assertSame([], $this->statement()['inputs']['legal_costs']['items']);
    }

    #[Test]
    public function each_part_of_it_costs_its_own_permission_and_another_companys_risk_is_not_found(): void
    {
        $company = [(int) $this->company->id];
        $writes = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], $company);
        $records = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], $company);
        $other = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $theirs = $this->paper($this->anEntityOwning($other, 'Somebody Else LLC'), null);

        $this->fined(by: $writes)->assertForbidden();
        $this->fined(by: $this->userWithEverything([(int) $other->id]))->assertNotFound();
        $this->fined(['tax' => $this->november()], $records)->assertUnprocessable()->assertJsonPath('problems', ['not_the_tax_registers']);
        $this->fined(['document_id' => $theirs->id], $records)->assertUnprocessable()->assertJsonPath('problems', ['unknown:document_id']);
        self::assertSame(['60.000', null], $this->exposed());

        $this->fined(by: $records)->assertCreated();

        // Whoever may not see amounts reads that there is a fine, and neither what it is nor what was thought.
        $seen = $this->callAs($writes, 'GET', $this->breachUrl())->assertOk();
        self::assertSame([true, true, null], [$seen->json('data.fine.withheld'), $seen->json('data.fine.standing.amount_withheld'), $seen->json('data.fine.standing.was')]);
        self::assertStringNotContainsString('80.000', (string) $seen->getContent());
        self::assertStringNotContainsString('60.000', (string) $seen->getContent());

        // It moves by a later decision and is not typed over.
        $this->callAs($this->owner, 'POST', $this->breachUrl('/corrections'), ['reason' => self::WHY, 'penalty_amount' => '1.000'])
            ->assertUnprocessable()->assertJsonPath('problems', ['an_imposed_penalty_moves_by_a_decision']);
        self::assertSame([null, '80.000'], $this->exposed());
    }

    // ------------------------------------------------------------------ helpers

    /** @param  array<string, mixed>  $with */
    private function fined(array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', $this->breachUrl('/fine'), $with + [
            'amount' => '80.000', 'currency' => 'KWD', 'decided_on' => '2026-12-08', 'due_on' => '2026-12-20',
            'reason' => self::WHY, 'paper' => 'Decision 7 of the invented authority',
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function liability(string $kind, string $amount, array $with = []): TestResponse
    {
        return $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-liability-events', [
            ...$this->november(), 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD',
            'happened_on' => '2026-12-08', 'due_on' => '2026-12-20', 'reason' => self::WHY, ...array_diff_key($with, ['paper' => 1]),
        ]);
    }

    private function request(mixed $id): Approval
    {
        return Approval::query()->withoutGlobalScopes()->findOrFail($id);
    }

    private function agrees(User $by, Approval $to): TestResponse
    {
        return $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$to->id.'/approval', ['seen_digest' => $to->payload_digest, 'qualification' => 'Tax agent']);
    }

    /** @return array<string, mixed> November's value added tax */
    private function november(): array
    {
        return [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
        ];
    }

    /** @return array{0: ?string, 1: ?string} what was charged on it, and what is left to pay of all of it */
    private function owedForNovember(): array
    {
        $balances = $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&from=2026-11-01&to=2026-11-30')
            ->assertOk()->json('data.balances');
        $row = collect($balances)->where('tax', TaxType::VAT)->where('period.from', '2026-11-01')->sole();

        return [$row['charged']['value'], $row['outstanding']['value']];
    }

    /** @return array{0: ?string, 1: ?string} what might still come, and what an authority set */
    private function exposed(): array
    {
        $figures = $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/penalty-exposure?from=2026-11-01&to=2026-12-31')->assertOk()->json('data');

        return [$figures['potential']['value'], $figures['imposed']['value']];
    }

    /** @return array<string, mixed> */
    private function statement(): array
    {
        return $this->callAs($this->owner, 'GET', '/api/v1/analytics/cash-flow?'.http_build_query([
            'horizon' => 30, 'grain' => 'day', 'basis' => Stratum::CONFIRMED, 'currency' => 'KWD', 'companies' => [$this->company->id],
        ]))->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $before
     * @return list<string> by how much the firm balance is lower now, and the one with assumptions
     */
    private function lowerThan(array $before): array
    {
        $now = $this->statement();

        return array_map(
            static fn (string $balance): string => bcsub((string) $before[$balance]['value'], (string) $now[$balance]['value'], 3),
            ['closing_cash', 'closing_cash_with_assumptions'],
        );
    }

    private function breachUrl(string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/risks/'.$this->breach->id.$rest;
    }
}
