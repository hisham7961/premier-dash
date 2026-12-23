<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Models\LegalAccountingImport;
use App\Models\LegalBookExpectation;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Testing\TestResponse;

/**
 * The people books kept here take: one who writes, one who reviews and one who approves. Each does their
 * step on the route a person uses, so a test that needs entries has them the way a company gets them.
 */
trait KeepsBooksByHand
{
    use SignsInAfresh;

    /** @var array<string, User> */
    private array $bookPeople = [];

    /** Somebody who may do one thing in the books of a company, and see all of its accounts. */
    private function bookPerson(string $permission, LegalEntity $entity): User
    {
        return $this->bookPeople[$permission.':'.$entity->id] ??= $this->mayOpen($entity, $this->userWith([Permissions::LEGAL_VIEW, $permission, Permissions::BOOKS_VIEW_SENSITIVE, Permissions::REPORTS_VIEW_COMBINED], []));
    }

    /** Take a record from where it was written to being counted, by two others. */
    private function counted(TestResponse $written, User $by, ?LegalEntity $entity = null): TestResponse
    {
        $id = (int) $written->assertSuccessful()->json('data.id');
        $entity ??= LegalEntity::query()->withoutGlobalScopes()->findOrFail(LegalAccountingImport::query()->withoutGlobalScopes()->findOrFail($id)->legal_entity_id);

        if (in_array($written->json('data.state'), LegalAccountingImport::IN_HAND, true)) {
            $this->bookStep($by, $entity, $id, 'hand-in')->assertOk();
        }

        $this->pass($entity, $id);

        return $written;
    }

    /** Review and approve what was handed in, by the two others it takes. */
    private function pass(LegalEntity $entity, int $id): void
    {
        $this->bookStep($this->bookPerson(Permissions::BOOKS_REVIEW, $entity), $entity, $id, 'review')->assertOk()->assertJsonPath('data.state', LegalAccountingImport::REVIEWED);
        $this->approved($entity, $id)->assertOk()->assertJsonPath('data.state', LegalAccountingImport::ACCEPTED);
    }

    private function approved(LegalEntity $entity, int $id, ?User $by = null): TestResponse
    {
        $by ??= $this->bookPerson(Permissions::BOOKS_APPROVE, $entity);
        $shown = $this->callAs($by, 'GET', self::bookAt($entity, 'records'))->assertOk()->json('data.to_approve');
        $seen = collect($shown)->firstWhere('id', $id)['digest'] ?? str_repeat('0', 64);

        return $this->bookStep($by, $entity, $id, 'approve', ['seen_digest' => $seen]);
    }

    /** @param  array<string, mixed>  $said */
    private function bookStep(User $by, LegalEntity $entity, int $id, string $step, array $said = []): TestResponse
    {
        return $this->callAs($by, 'POST', self::bookAt($entity, $id.'/'.$step), $said);
    }

    /**
     * Bring a month to agree with its papers: what it is expected to hold is said, and a paper shows what
     * one account held at its end.
     */
    private function agreesWithItsPapers(LegalEntity $entity, string $month, string $account, string $amount, string $currency, string $side = 'debit'): void
    {
        $reviewer = $this->bookPerson(Permissions::BOOKS_REVIEW, $entity);

        if (! LegalBookExpectation::query()->withoutGlobalScopes()->where('legal_entity_id', $entity->id)->where('account_name', $account)->exists()) {
            $this->callAs($reviewer, 'POST', self::bookAt($entity, 'expectations'), ['kind' => 'balance', 'name' => $account, 'from' => $month])->assertCreated();
        }

        $this->showsBalance($entity, $month, $account, $amount, $currency, $side)->assertCreated();
    }

    private function showsBalance(LegalEntity $entity, string $month, string $account, string $amount, string $currency, string $side = 'debit'): TestResponse
    {
        $paper = LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'classification' => 'bank_document', 'title' => 'Statement of '.$month, 'title_ar' => 'كشف حساب',
        ]);

        return $this->callAs($this->bookPerson(Permissions::BOOKS_PREPARE, $entity), 'POST', self::bookAt($entity, 'balances'), [
            'name' => $account, 'month' => $month, 'amount' => $amount, 'side' => $side, 'currency' => $currency, 'evidence_document_id' => $paper->id,
        ]);
    }

    /** Have a month put forward and said to be complete, by two people who entered nothing of it. */
    private function saidToBeComplete(LegalEntity $entity, string $month): void
    {
        $this->callAs($this->bookPerson(Permissions::BOOKS_REVIEW, $entity), 'POST', self::bookAt($entity, "completeness/{$month}/put-forward"))->assertOk();
        $approver = $this->bookPerson(Permissions::BOOKS_APPROVE, $entity);
        $seen = $this->callAs($approver, 'GET', self::bookAt($entity, 'completeness/'.$month))->assertOk()->json('data.digest');
        $this->callAs($approver, 'POST', self::bookAt($entity, "completeness/{$month}/approve"), ['seen_digest' => $seen])->assertOk()->assertJsonPath('data.state', 'approved');
    }

    private static function bookAt(LegalEntity $entity, string $path): string
    {
        return '/api/v1/legal/entities/'.$entity->id.'/books/'.$path.'?companies='.ScopeSelection::ALL.'&entities=all';
    }

    private function mayOpen(LegalEntity $entity, User $user): User
    {
        UserLegalEntityAccess::query()->create(['user_id' => $user->id, 'legal_entity_id' => $entity->id, 'granted_by' => $user->id]);

        return $user;
    }
}
