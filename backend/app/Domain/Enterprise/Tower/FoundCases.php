<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Contracts\CanBeFound;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Strategy\Said;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\User;

/** Money that did not agree, found by the number of the order, the payment or the payout it is about. */
final readonly class FoundCases implements CanBeFound
{
    public function type(): string
    {
        return 'cases';
    }

    public function label(): Said
    {
        return Said::of('enterprise_tower.found.cases');
    }

    public function permission(): string
    {
        return P::ENTERPRISE_VIEW;
    }

    public function find(User $reader, array $companies, string $words, int $most): array
    {
        $kinds = MayRead::kinds($reader);
        // A number is looked for from its beginning, as it is written on a paper; two letters would be in every one of them.
        $query = $kinds === [] || mb_strlen(trim($words)) < 3 ? null : FabricCase::query()->whereIn('legal_entity_id', array_map(static fn (LegalEntity $one): int => (int) $one->id, $companies))->whereIn('kind', $kinds)->where('about_key', 'ilike', addcslashes(trim($words), '%_\\').'%');

        return $query === null ? ['total' => 0, 'results' => []] : ['total' => $query->clone()->count(), 'results' => $query->orderByRaw('closed_at is not null')->orderByDesc('id')->limit($most)->get()->map(static fn (FabricCase $one): array => [
            'id' => (int) $one->id, 'title' => (string) $one->about_key, 'subtitle' => Said::of('enterprise_ties.kinds.'.$one->kind)->in(app()->getLocale()), 'to' => '/enterprise/cases/'.$one->id.'?entity='.$one->legal_entity_id, 'company' => (int) $one->legal_entity_id,
        ])->values()->all()];
    }
}
