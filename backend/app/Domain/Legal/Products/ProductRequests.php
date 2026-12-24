<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\ProductClaimVerdict;
use App\Models\ProductRecallText;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * What is asked about a claim on a product, or about words of its recall, and the company it is asked for.
 *
 * A request is kept under the legal entity, and an entity can have several companies. The file of a
 * product and a recall are each kept by one of them. So the request is read and answered by whoever
 * reaches that company: to anybody else of the entity it says only that it waits.
 */
final class ProductRequests implements DecisionRule
{
    /** By operation: what is asked about, and what on it says which company keeps it. */
    public const ABOUT = [
        ApprovalOperation::PRODUCT_CLAIM_DECIDE => [ProductClaimVerdict::class, 'profile'],
        ApprovalOperation::RECALL_TEXT_APPROVE => [ProductRecallText::class, 'recall'],
    ];

    public function __construct(private readonly CompanyContext $companies) {}

    /**
     * @param  iterable<Approval>  $requests
     * @return array<int, ?int> the company by request, for the ones that name a record of a product. Null where that is gone.
     */
    public function companiesOf(iterable $requests): array
    {
        $companies = [];
        $named = [];

        foreach ($requests as $request) {
            if ($request->subject_id !== null && isset(self::ABOUT[$request->operation])) {
                $named[(string) $request->operation][] = $request;
            }
        }

        foreach ($named as $operation => $asked) {
            [$kind, $keptOn] = self::ABOUT[$operation];

            // Only the number of the company is taken, and it is what decides whether the rest is shown.
            $records = $kind::query()
                ->with([$keptOn => static fn (Relation $kept) => $kept->withoutCompanyScope()])
                ->findMany(array_values(array_unique(array_column($asked, 'subject_id'))))
                ->keyBy('id');

            foreach ($asked as $request) {
                $company = $records->get((int) $request->subject_id)?->{$keptOn}?->company_id;
                $companies[(int) $request->id] = $company === null ? null : (int) $company;
            }
        }

        return $companies;
    }

    /**
     * Which of some requests are about a product of a company this reader does not reach.
     *
     * @param  iterable<Approval>  $requests
     * @return list<int> their numbers
     */
    public function withheldAmong(iterable $requests): array
    {
        return array_keys(array_filter(
            $this->companiesOf($requests),
            fn (?int $company): bool => $company === null || ! $this->companies->isGranted($company),
        ));
    }

    /** Nobody is named on a product to answer for it. The operation's own permission is the only way in. */
    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        return $this->withheldAmong([$request]) === [] ? [] : ['not_permitted'];
    }

    /** Nothing yet: what was agreed to is carried out on the page of the product, by whoever uses the yes. */
    public function decided(Approval $decided, User $by): void {}
}
