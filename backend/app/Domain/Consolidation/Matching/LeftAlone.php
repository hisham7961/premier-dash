<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Holding;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;

/**
 * Documents between companies of a group that stand beside nothing on the other side.
 *
 * These are what somebody puts together by hand, or finds out about. Each of them is still in the
 * figures of both companies. Those with a contact that may be one of several companies are among them.
 */
final readonly class LeftAlone
{
    /** More than anybody reads through at once. A shorter span shows the rest. */
    public const MOST = 300;

    public function __construct(private Holding $holding, private Governing $governing, private KnownPartners $partners, private Documents $documents) {}

    /** @return array{documents: list<array<string, mixed>>, more: bool} */
    public function of(ConsolidationGroup $group, string $from, string $to): array
    {
        $companies = array_values(array_diff($this->holding->of($group), array_keys($this->governing->copies((int) $group->id))));
        $matched = array_flip(ConsolidationMatch::query()->where('consolidation_group_id', $group->id)
            ->where('state', '!=', ConsolidationMatch::REFUSED)
            ->toBase()->get(['seller_invoice_id', 'buyer_invoice_id'])
            ->flatMap(static fn (object $one): array => [(int) $one->seller_invoice_id, (int) $one->buyer_invoice_id])->all());
        $found = [];

        foreach ($this->partners->standFor((int) $group->id, $companies) as $company => $contacts) {
            foreach ($this->documents->inside($company, $contacts, [...Documents::SOLD, ...Documents::BOUGHT], $from, $to) as $one) {
                if (Documents::isPosted($one) && ! isset($matched[$one['id']])) {
                    $found[] = $one;
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => [$b['on'], $b['id']] <=> [$a['on'], $a['id']]);

        return ['documents' => array_slice($found, 0, self::MOST), 'more' => count($found) > self::MOST];
    }
}
