<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Enterprise\Value\Amount;
use App\Domain\Enterprise\Value\Causes;
use App\Domain\Enterprise\Value\ImprovementDraft;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\Links;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person does about money that seems to be missing: follow it until it is back, or let it go, which always takes a
 * second person. No bill is written and nobody is asked for money.
 */
final readonly class LeakDesk
{
    /** So many days it is given before anybody says that nothing came back. */
    private const int DAYS = 90;

    public function __construct(private Improvements $improvements, private Links $links, private ApprovalGate $gate, private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * One improvement follows it, whoever found it: a case of the money is the same thing as a leak here.
     *
     * @param  string  $kind  `EnterpriseImprovementLink::CASE` or `LEAK`
     */
    public function follow(LegalEntity $company, string $kind, int $id, string $area, User $by): EnterpriseImprovement
    {
        $its = $this->links->record((int) $company->id, $kind, $id, $by);
        $held = $this->links->holderOf((int) $company->id, $kind, $id);

        if ($held !== null) {
            // Found again by somebody else: they come to the one there is, if they may read it.
            $stands = EnterpriseImprovement::query()->where('legal_entity_id', $company->id)->find($held) ?? throw new DecisionRefused('is_followed_already', 409);

            return $this->improvements->open($company, $this->draft($company, $its, $kind, $area, $stands->cause, $stands->about), $by);
        }

        $its instanceof EnterpriseLeak && $its->state !== EnterpriseLeak::OPEN && throw new DecisionRefused('nothing_is_missing', 409);
        $its instanceof FabricCase && ! Missing::isSuspected($its) && throw new DecisionRefused('nothing_is_missing', 409);

        return $this->improvements->open($company, $this->draft($company, $its, $kind, $area, Causes::MONEY_MISSING, $kind.':'.$id), $by);
    }

    /** @throws DecisionRefused */
    public function accept(EnterpriseLeak $one, int $seen, string $why, User $by): EnterpriseLeak
    {
        return DB::transaction(function () use ($one, $seen, $why, $by): EnterpriseLeak {
            $its = EnterpriseLeak::query()->lockForUpdate()->findOrFail($one->id);
            (int) $its->lock_version === $seen || throw new DecisionRefused('changed_meanwhile', 409);
            $its->state === EnterpriseLeak::OPEN || throw new DecisionRefused('nothing_is_missing', 409);
            $its->approval()->first()?->status === Approval::PENDING && throw new DecisionRefused('waits_for_a_yes', 409);
            [$request, $problems] = $this->gate->request(ApprovalOperation::ENTERPRISE_LEAK_ACCEPT, $by, self::asked($its, $why), legalEntityId: (int) $its->legal_entity_id, subjectType: EnterpriseLeak::class, subjectId: (int) $its->id, note: $why);
            $its->update(['approval_id' => $request?->id ?? throw new DecisionRefused($problems[0] ?? 'not_asked')]);
            $this->audit->log('enterprise.leak.asked', $its, [], ['legal_entity_id' => (int) $its->legal_entity_id, 'kind' => $its->kind, 'exposure' => $its->exposure, 'currency' => $its->money()], $by);

            return $its->refresh();
        });
    }

    /** @internal for {@see LetGoByTwo}, inside its transaction */
    public function accepted(EnterpriseLeak $its, string $why, User $by): void
    {
        $its->update(['state' => EnterpriseLeak::ACCEPTED, 'accepted_by' => $by->id, 'why' => $why, 'closed_at' => now(), 'moved_at' => now(), 'lock_version' => $its->lock_version + 1]);
        $this->audit->log('enterprise.leak.accepted', $its, ['state' => ['from' => EnterpriseLeak::OPEN, 'to' => EnterpriseLeak::ACCEPTED]], ['legal_entity_id' => (int) $its->legal_entity_id, 'kind' => $its->kind, 'exposure' => $its->exposure, 'currency' => $its->money()], $by);
    }

    /** @return array<string, mixed> what a yes is given to: one that moved since is another one */
    public static function asked(EnterpriseLeak $its, string $why): array
    {
        return ['leak' => (int) $its->id, 'title' => $its->kind, 'about' => $its->about_key, 'period' => $its->period, 'expected' => $its->expected, 'observed' => $its->observed, 'exposure' => $its->exposure, 'currency' => $its->money(), 'reason' => $its->reason, 'why' => $why];
    }

    private function draft(LegalEntity $company, EnterpriseLeak|FabricCase $its, string $kind, string $area, string $cause, string $about): ImprovementDraft
    {
        $today = $this->clock->today($company);
        [$from, $until] = [$today->toDateString(), $today->addDays(self::DAYS)->toDateString()];
        $missing = $its instanceof EnterpriseLeak ? $its->exposure : ltrim((string) $its->difference, '-');

        return new ImprovementDraft(EnterpriseImprovement::LEAK, $cause, $about, $area, Said::of('enterprise_assure.leak_title', ['kind' => LeakTold::kind($its->kind), 'about' => (string) $its->about_key]), $from, $until,
            new Amount('0', $missing, trim((string) $its->currency), null, $from, $until, ['by' => Amount::CASES, 'of' => [['kind' => $kind, 'id' => (int) $its->id]]]), [['kind' => $kind, 'id' => (int) $its->id]], LeakKinds::needsOf($its->kind));
    }
}
