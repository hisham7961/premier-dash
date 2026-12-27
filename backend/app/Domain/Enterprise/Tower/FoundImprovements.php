<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Contracts\CanBeFound;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\LegalEntity;
use App\Models\User;

/** What is being improved, found by what it is called in either language. */
final readonly class FoundImprovements implements CanBeFound
{
    public function type(): string
    {
        return 'improvements';
    }

    public function label(): Said
    {
        return Said::of('enterprise_tower.found.improvements');
    }

    public function permission(): string
    {
        return P::ENTERPRISE_VIEW_OPERATIONS;
    }

    public function find(User $reader, array $companies, string $words, int $most): array
    {
        $like = '%'.addcslashes(trim($words), '%_\\').'%';
        $query = EnterpriseImprovement::query()->whereIn('legal_entity_id', array_map(static fn (LegalEntity $one): int => (int) $one->id, $companies))
            ->where(static fn ($any) => $any->where('title', 'ilike', $like)->orWhereRaw("titled->>'en' ilike ?", [$like])->orWhereRaw("titled->>'ar' ilike ?", [$like]));

        return ['total' => $query->clone()->count(), 'results' => $query->orderByRaw('ended_at is not null')->orderByDesc('id')->limit($most)->get()->map(static fn (EnterpriseImprovement $one): array => [
            'id' => (int) $one->id, 'title' => ImprovementTold::title($one)->in(app()->getLocale()), 'subtitle' => Said::of('enterprise_assure.stages.'.$one->stage)->in(app()->getLocale()), 'to' => Improvements::page($one), 'company' => (int) $one->legal_entity_id,
        ])->values()->all()];
    }
}
