<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;

/**
 * A period taken from opened to signed through the wire, for tests about what comes after.
 *
 * One person does all of it, which a business with one owner has to be able to do.
 */
trait ClosesBooks
{
    use SignsInAfresh;

    private function openedPeriod(User $by, Company $company, string $scope, string $asOf): int
    {
        return (int) $this->callAs($by, 'POST', '/api/v1/legal/closing/periods', [
            'company_id' => $company->id, 'scope' => $scope, 'as_of' => $asOf,
        ])->assertCreated()->json('data.id');
    }

    /** Opened, with every step of its checklist done. */
    private function readiedPeriod(User $by, Company $company, string $scope, string $asOf): int
    {
        $id = $this->openedPeriod($by, $company, $scope, $asOf);

        foreach (array_keys(ChecklistRegistry::forScope($scope)) as $key) {
            $this->callAs($by, 'PUT', '/api/v1/legal/closing/periods/'.$id.'/checklist/'.$key)->assertOk();
        }

        return $id;
    }

    private function signedPeriod(User $by, Company $company, string $scope, string $asOf): int
    {
        $id = $this->readiedPeriod($by, $company, $scope, $asOf);
        $this->signPeriod($by, $id);

        return $id;
    }

    private function signPeriod(User $by, int $id): void
    {
        foreach (['review', 'approval'] as $stage) {
            $address = '/api/v1/legal/closing/periods/'.$id.'/'.$stage;

            $this->callAs($by, 'POST', $address)->assertCreated();
            $this->callAs($by, 'POST', $address.'/decision', [
                'decision' => 'approve',
                'seen_digest' => $this->approvalWaitingOn($id)->payload_digest,
                'qualification' => 'Chartered accountant',
            ])->assertOk();
        }
    }

    private function approvalWaitingOn(int $period): Approval
    {
        return Approval::query()->withoutGlobalScopes()
            ->where('subject_type', ClosingPeriod::class)->where('subject_id', $period)
            ->where('status', Approval::PENDING)->orderByDesc('id')->firstOrFail();
    }
}
