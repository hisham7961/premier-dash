<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * How a company is set up for tax is changed by two people: one asks, and another who may approve it
 * agrees. Both ask over the wire, so what a test reads afterwards got there the way it does in use.
 */
trait AgreesToTaxChanges
{
    use SignsInAfresh;

    /** What somebody needs who keeps the tax settings and reads what the review of them says. */
    private const KEEPS_THE_TAX_SETTINGS = [
        Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE,
        Permissions::TAX_MANAGE_SETTINGS, Permissions::TAX_MANAGE_REGISTRATIONS,
    ];

    /** What somebody needs who keeps an entity's registrations for tax. */
    private const KEEPS_TAX_REGISTRATIONS = [
        Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_MANAGE_REGISTRATIONS,
    ];

    /**
     * Asked by one and agreed to by another. Whoever asked is signed in again afterwards.
     *
     * @param  array<string, mixed>  $body
     */
    private function changedAndAgreed(User $by, string $uri, array $body): TestResponse
    {
        $asked = $this->actingAs($by)->putJson($uri, $body)->assertAccepted();
        $this->agreeToWhatWaits();
        $this->actingAs($by);

        return $asked;
    }

    /** Somebody else who holds that permission for the entity's companies agrees to the last registration that waits. */
    private function agreeToTheRegistration(): TestResponse
    {
        $waiting = Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::TAX_REGISTRATION_CHANGE)
            ->where('status', Approval::PENDING)->latest('id')->firstOrFail();
        $companies = LegalEntityCompany::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $waiting->legal_entity_id)->pluck('company_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $colleague = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_APPROVE_SETTINGS,
        ], $companies);

        return $this->sayYes($colleague, '/api/v1/legal/approvals/'.$waiting->id.'/approval', $waiting);
    }

    /** Somebody else who holds that permission for the company agrees to the last change that waits. */
    private function agreeToWhatWaits(): TestResponse
    {
        $waiting = Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::TAX_SETTINGS_CHANGE)
            ->where('status', Approval::PENDING)->latest('id')->firstOrFail();
        $colleague = $this->userWith([
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_APPROVE_SETTINGS,
        ], [(int) $waiting->company_id]);

        return $this->sayYes($colleague, '/api/v1/tax/changes/'.$waiting->id.'/approval', $waiting);
    }

    private function sayYes(User $colleague, string $at, Approval $waiting): TestResponse
    {
        $answer = $this->callAs($colleague, 'POST', $at, ['seen_digest' => $waiting->payload_digest])->assertOk();

        // The next call is made by whoever the test says, and not by whoever agreed.
        $this->withoutHeader('Authorization');
        $this->app['auth']->forgetGuards();

        return $answer;
    }
}
