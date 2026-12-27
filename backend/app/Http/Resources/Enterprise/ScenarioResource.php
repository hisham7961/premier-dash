<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\WhatIf\Coming\Came;
use App\Domain\Enterprise\WhatIf\Desk;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Strategy\Said;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A kept scenario by its name, and with what it holds for who may read all it rests on.
 *
 * @mixin WhatIfScenario
 */
final class ScenarioResource extends JsonResource
{
    private bool $withWhatItHolds = false;

    public function withWhatItHolds(): self
    {
        $this->withWhatItHolds = true;

        return $this;
    }

    public static function method(string $model, int $version, string $from, string $to): Said
    {
        return Page::word('method', ['model' => Page::word('questions.'.$model), 'version' => $version, 'from' => $from, 'to' => $to]);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $reader */
        $reader = $request->user();
        $isOpen = Desk::isOpenTo($this->resource, $reader);

        return [
            'id' => $this->id, 'name' => $this->name, 'description' => $this->description, 'model' => $this->model, 'model_version' => $this->model_version, 'question' => Page::word('questions.'.$this->model),
            'companies' => $this->companies, 'currency' => trim((string) $this->currency), 'starts_on' => $this->starts_on->toDateString(), 'ends_on' => $this->ends_on->toDateString(), 'shared' => $this->shared,
            'is_mine' => $this->isOwnedBy($reader), 'author' => $this->user?->name, 'created_at' => $this->created_at?->toIso8601ZuluString(), 'is_open' => $isOpen, 'closed' => $isOpen ? null : Page::word('closed'), 'follows' => $this->follows?->only(['id', 'name']),
            ...($this->withWhatItHolds && $isOpen ? $this->whatItHolds($reader) : []),
        ];
    }

    /** @return array<string, mixed> */
    private function whatItHolds(User $reader): array
    {
        return [
            'came' => Came::of($this->resource), 'blocks' => Desk::pageOf($this->resource)->blocks(), 'method' => self::method($this->model, $this->model_version, $this->ground_from->toDateString(), $this->ground_to->toDateString()), 'digest' => $this->digest,
            // What another try begins with.
            'asked' => ['start' => $this->ground_from->toDateString(), 'end' => $this->ground_to->toDateString(), 'currency' => trim((string) $this->currency), 'of' => (object) ($this->definition['of'] ?? []), 'from' => $this->definition['from'] ?? []],
            'supposed' => ['middle' => $this->assumed['middle'], 'cases' => $this->assumed['cases']],
            'decisions' => Desk::decisionsOf($this->resource)->orderBy('id')->get()->filter(static fn (StrategyDecision $one): bool => CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, (int) $one->legal_entity_id))
                ->map(static fn (StrategyDecision $one): array => ['id' => $one->id, 'state' => $one->state, 'link' => '/strategy/decisions/'.$one->id.'?entity='.$one->legal_entity_id])->values()->all(),
        ];
    }
}
