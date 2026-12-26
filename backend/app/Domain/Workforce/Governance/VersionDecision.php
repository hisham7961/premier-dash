<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\LooksAhead;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceOffice;
use RuntimeException;

/** What the registry says to a yes or a no about a version of an employee, and what then happens to it. */
final readonly class VersionDecision implements DecisionRule, HoldsItsRecord, LooksAhead, NamesWhoPrepared
{
    public function __construct(private StaffDesk $desk, private AtTheGate $gate, private InItsOffice $inside) {}

    public function lookAhead(iterable $requests): void
    {
        WhatIsAsked::ahead($requests);
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $version = $this->version($request);

        return $version === null ? [] : $version->writers();
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $version = $this->version($request);

        return match (true) {
            $version === null => ['unknown:record'],
            $decision !== Approval::APPROVED => $version->state === V::IN_REVIEW ? [] : ['state_moved'],
            // Its name and its place are read with its words.
            ($request->payload['who'] ?? null) !== VersionRequests::who($version->deployment) => ['version_is_another'],
            default => $this->inside->whyNot($request, $by, fn (WorkforceOffice $office): array => $this->desk->whyNotToBeApproved($version, $office, $by, (string) ($request->payload['digest'] ?? ''))),
        };
    }

    public function hold(Approval $request): void
    {
        $version = $this->version($request);

        if ($version !== null) {
            WorkforceDeployment::query()->whateverTheOffice()->whereKey($version->deployment_id)->lockForUpdate()->first();
        }
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        return $this->version($request)?->state === V::IN_REVIEW ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $version = $this->version($decided);

        if ($version === null) {
            return;
        }

        $this->inside->do($decided, $by, function (WorkforceOffice $office) use ($decided, $by, $version): void {
            $yes = $decided->status === Approval::APPROVED;
            $said = trim((string) $decided->decision_note);
            $problems = $this->desk->moveVersion($version, $yes ? V::APPROVED : V::REFUSED, $by, WorkforceDeployment::query()->findOrFail($version->deployment_id),
                $yes ? null : ($said === '' ? '-' : $said), ['seen' => $decided->payload['digest'], 'approval' => (int) $decided->id]);

            if ($problems !== []) {
                throw new RuntimeException('A version was decided at the gate and not in the registry: '.implode(', ', $problems));
            }

            $this->gate->answered($office, $decided, $by, ['deployment' => (int) $version->deployment_id]);
        });
    }

    private function version(Approval $request): ?V
    {
        $version = self::ahead([(int) $request->subject_id])[(int) $request->subject_id];

        return $version !== null && (int) $version->office_id === (int) ($request->payload['office'] ?? 0) ? $version : null;
    }

    /**
     * The terms some requests are about, looked up together before each of them is told.
     *
     * @param  list<int>  $ids
     * @return array<int, V|null>
     */
    public static function ahead(array $ids): array
    {
        return ReadOnce::among('terms asked about ', $ids, static fn (array $of): array => V::query()->whateverTheOffice()->with(['deployment' => static fn ($one) => $one->withoutGlobalScopes()])->whereKey($of)->get()->keyBy('id')->all());
    }
}
