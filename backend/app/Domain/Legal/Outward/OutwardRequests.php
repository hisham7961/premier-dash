<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalDataRoom;
use App\Models\LegalDocument;
use App\Models\LegalFiling;
use App\Models\Scopes\PrivilegeScope;
use Illuminate\Support\Collection;

/**
 * Which companies stand behind what somebody asked to be allowed to do outside.
 *
 * A request is kept under the legal entity, and an entity can have several companies. A return is of one
 * of them, and a paper that is sent, let out in a room or signed came under some. So such a request is
 * read, answered and taken back by whoever could open what it is about. One about a letter is asked where
 * the letters are.
 */
final class OutwardRequests
{
    public function __construct(private readonly CompanyContext $companies) {}

    /**
     * Which of some requests are about a return or a paper this reader could not open.
     *
     * @param  iterable<Approval>  $requests
     * @return list<int> their numbers
     */
    public function withheldAmong(iterable $requests): array
    {
        $reached = $this->companies->grantedIds();

        return [
            ...array_keys(array_diff($this->companiesOf($requests), $reached)),
            ...$this->papersOf($requests)
                ->filter(static fn (Collection $papers): bool => $papers->contains(static fn (LegalDocument $paper): bool => ! $paper->stillReachedBy($reached)))
                ->keys()->all(),
        ];
    }

    /**
     * @param  iterable<Approval>  $requests
     * @return array<int, int> by request: the company of the return it is about
     */
    public function companiesOf(iterable $requests): array
    {
        $asked = self::outside($requests)->where('subject_type', LegalFiling::class)->mapWithKeys(static fn (Approval $one): array => [(int) $one->id => (int) $one->subject_id]);
        // Only the number of the company is taken, and it is what decides whether the rest is shown.
        $companies = $asked->isEmpty() ? collect() : LegalFiling::query()->withoutCompanyScope()
            ->whereKey($asked->unique()->values()->all())->whereNotNull('company_id')->pluck('company_id', 'id');

        return $asked->filter(static fn (int $return): bool => $companies->has($return))->map(static fn (int $return): int => (int) $companies[$return])->all();
    }

    /**
     * @param  iterable<Approval>  $requests
     * @return array<int, list<int>> by request: every company the papers came under that a yes would send out or have signed
     */
    public function cameUnder(iterable $requests): array
    {
        return $this->papersOf($requests)
            ->map(static fn (Collection $papers): array => $papers->flatMap(static fn (LegalDocument $paper): array => $paper->attachment?->companyIds() ?? [])->unique()->values()->all())
            ->all();
    }

    /**
     * @param  iterable<Approval>  $requests
     * @return Collection<int, Collection<int, LegalDocument>> by request
     */
    private function papersOf(iterable $requests): Collection
    {
        $asked = self::outside($requests)->mapWithKeys(static fn (Approval $one): array => [(int) $one->id => self::numbersIn($one)])->filter();

        if ($asked->isEmpty()) {
            return collect();
        }

        // Only whose they are. One marked privileged since came under the same companies as before.
        $papers = LegalDocument::query()->withoutGlobalScope(PrivilegeScope::class)
            ->select(['id', 'legal_entity_id', 'ai_attachment_id'])->with(LegalDocument::FILED_UNDER)
            ->findMany($asked->flatten()->unique()->values()->all())->keyBy('id');

        return $asked->map(static fn (array $numbers): Collection => collect($numbers)->map(static fn (int $number): ?LegalDocument => $papers->get($number))->filter()->values());
    }

    /** @return list<int> the numbers of the papers a yes to this would send out or have signed */
    private static function numbersIn(Approval $request): array
    {
        $asked = (array) $request->payload;

        return array_map(intval(...), array_values(array_filter(match (true) {
            $request->subject_type === LegalDataRoom::class => array_column((array) ($asked['documents'] ?? []), 'document_id'),
            $request->subject_type === LegalDocument::class => [$request->subject_id],
            $request->operation === ApprovalOperation::CONTRACT_SIGN => [$asked['document_id'] ?? null],
            default => [],
        })));
    }

    /**
     * @param  iterable<Approval>  $requests
     * @return Collection<int, Approval>
     */
    private static function outside(iterable $requests): Collection
    {
        return collect($requests)->filter(static fn (Approval $one): bool => $one->subject_id !== null && OutwardOutcomes::operationOf((string) $one->operation) !== null);
    }
}
