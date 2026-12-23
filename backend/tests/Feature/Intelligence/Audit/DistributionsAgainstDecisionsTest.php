<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Business\AccountRoles;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\AccountingAccount;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\Support\RecordsALegalEntity;

/** What was paid out as profit, held against what the owners decided on. Every amount is invented. */
final class DistributionsAgainstDecisionsTest extends AuditTestCase
{
    use RecordsALegalEntity;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entity = $this->ofOneEntity($this->entityOf(null), $this->home);
        $this->distributed($this->books, 'MISC/1', '2026-02-05', '700.000');
        $this->distributed($this->books, 'MISC/2', '2026-03-05', '300.000');
        $this->distributed($this->books, 'MISC/3', '2026-04-05', '500.000');
    }

    #[Test]
    public function a_distribution_before_any_decision_of_the_owners_is_said_to_have_none(): void
    {
        self::assertSame(['distribution_undecided' => 3], $this->conditions($this->audited()));

        $this->declared('1000', '2026-03-01');

        // The second brings the period to exactly what was declared, and the third goes beyond it.
        $result = $this->audited();
        self::assertSame(['distribution_undecided' => 1, 'distribution_beyond_decided' => 1, 'distribution_debited' => 1], $this->conditions($result));
        self::assertSame(['MISC/1', 'MISC/3', 'MISC/2'], $this->references($result));
    }

    #[Test]
    public function a_draft_and_a_decision_that_was_taken_back_allow_nothing(): void
    {
        LegalGovernanceAct::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => GovernanceActKind::DIVIDEND_DECLARATION, 'record_state' => LegalGovernanceAct::DRAFTED,
            'title' => 'Example draft', 'particulars' => ['currency' => 'KWD', 'total_amount' => '9000'], 'decided_by_body' => 'board',
            'decided_on' => '2026-01-10', 'content_digest' => str_repeat('0', 64), 'recorded_at' => now(),
        ]);
        $this->declared('9000', '2026-01-10')->forceFill([
            'record_state' => LegalGovernanceAct::WITHDRAWN, 'settled_reason' => 'Example mistake', 'settled_by' => $this->someone()->id, 'settled_at' => now(),
        ])->save();

        self::assertSame(['distribution_undecided' => 3], $this->conditions($this->audited()));
    }

    #[Test]
    public function amounts_in_two_currencies_are_not_compared_and_it_is_said(): void
    {
        $this->declared('1000', '2026-01-10', currency: 'USD');

        $result = $this->audited();
        self::assertSame(['distribution_debited' => 3], $this->conditions($result));
        self::assertSame([3], array_column($result->unjudged, 'count'));
    }

    /** The books of another company, and the decisions of one nobody confirmed to be this one, prove nothing here. */
    #[Test]
    public function a_company_is_held_only_against_the_decisions_of_its_own_owners(): void
    {
        $this->declared('9000', '2026-01-10');
        $theirs = (new MirroredBooks($this->sister, 5000))->readEverything();
        $this->distributed($theirs, 'MISC/9', '2026-03-05', '50.000');

        self::assertSame(['distribution_debited' => 3], $this->conditions($this->audited()));

        $sister = $this->examine('loans_and_distributions', [$this->sister]);
        self::assertSame(['distribution_debited' => 1], $this->conditions($sister));
        self::assertSame([null], array_column($sister->unjudged, 'count'), 'It is said that nothing was held against a decision.');
    }

    private function audited(): CheckResult
    {
        return $this->examine('loans_and_distributions');
    }

    private function declared(string $amount, string $on, string $currency = 'KWD'): LegalGovernanceAct
    {
        return $this->recordedAct($this->entity, GovernanceActKind::DIVIDEND_DECLARATION, ['currency' => $currency, 'total_amount' => $amount], ['decided_on' => $on]);
    }

    private function distributed(MirroredBooks $books, string $reference, string $on, string $amount): void
    {
        $account = $books->account('equity', 'Fixture dividends '.$reference);
        AccountRoles::assign($books->company, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), AccountRoles::DIVIDENDS);
        $books->entry($reference, $on, [[$account, $amount, '0'], [$books->account('asset_cash', 'Fixture bank '.$reference), '0', $amount]]);
    }
}
