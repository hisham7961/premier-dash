<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The requests of the connectivity center that wait for an answer: a budget, a rule, a case that is to be accepted. They
 * are rows of the one gate, which says who may answer them. Whoever may not and did not ask is not told that it waits.
 */
final readonly class RequestsOfTheCenter implements SaysWhatWaits
{
    public const KIND = 'enterprise.approval';

    private const AT_MOST = 100;

    public function __construct(private ApprovalGate $gate, private DecisionRules $rules) {}

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $all = Approval::query()->where('legal_entity_id', $company->id)->whereIn('operation', self::operations())->where('status', Approval::PENDING)
            ->where(static fn ($any) => $any->whereNull('expires_at')->orWhere('expires_at', '>', now()))->lazyById(self::AT_MOST)
            ->map(function (Approval $one) use ($reader): ?Waiting {
                $rule = $this->rules->toldOnlyToSome((string) $one->operation);
                $isTheirs = $this->gate->mayAnswer($reader, $one);

                if ((! $isTheirs && (int) $one->requested_by !== (int) $reader->id) || $rule?->isKeptFrom($one, $reader) === true) {
                    return null;
                }

                return new Waiting(
                    self::KIND, (int) $one->id, Said::of('enterprise_tower.waits.'.($isTheirs ? 'request' : 'your_request'), ['what' => RequestsWaiting::operation((string) $one->operation)]), Severity::MEDIUM, $one->requested_at->toDateString(),
                    self::page($one, $reader), isTheirs: $isTheirs,
                );
            })->filter()->remember();

        return Waiting::atMost(self::AT_MOST, $all, $putOff);
    }

    /** One of them, waiting or answered, for whoever may read what it asks. */
    public function one(int $id, LegalEntity $company, User $reader): ?Approval
    {
        $one = Approval::query()->where('legal_entity_id', $company->id)->whereIn('operation', self::operations())->find($id);

        return $one !== null && ((int) $one->requested_by === (int) $reader->id || $this->gate->mayDecideThis($reader, $one))
            && $this->rules->toldOnlyToSome((string) $one->operation)?->isKeptFrom($one, $reader) !== true ? $one : null;
    }

    /** Where it is read and answered: among all requests for whoever may open that page, and else on a page of its own here. */
    private static function page(Approval $one, User $reader): string
    {
        $company = (int) $one->legal_entity_id;

        return CompanyAuthority::holdsForEntity($reader, P::LEGAL_VIEW, $company) ? '/legal/approvals?request='.$one->id.'&entity='.$company : TowerPages::request((int) $one->id, $company);
    }

    /** @return list<string> */
    public static function operations(): array
    {
        return array_values(array_filter(ApprovalOperation::keys(), static fn (string $one): bool => str_starts_with($one, 'enterprise.')));
    }
}
