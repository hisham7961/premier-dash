<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\EnterpriseExperiment;
use App\Models\StrategyDecision;
use App\Models\StrategyLesson;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One experiment as it was written and as it was read.
 *
 * @mixin EnterpriseExperiment
 */
final class ExperimentResource extends JsonResource
{
    private bool $withDecision = false;

    public function withItsDecision(): self
    {
        $this->withDecision = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'question' => $this->question, 'expected' => $this->expected, 'changed' => $this->changed, 'place' => $this->place, 'language' => $this->language,
            'starts_on' => $this->starts_on?->toDateString(), 'ends_on' => $this->ends_on?->toDateString(), 'planned_until' => $this->planned_until?->toDateString(), 'control' => $this->control, 'control_how' => $this->control_how, 'left_out_percent' => $this->left_out_percent, 'measure' => $this->measure,
            'state' => $this->state, 'groups' => $this->groups, 'measured' => $this->measured, 'result' => $this->result, 'verdict' => $this->verdict, 'conclusion' => $this->conclusion, 'limits' => $this->limits,
            'written_by' => $this->writtenBy?->name, 'read_by' => $this->readBy?->name, 'read_at' => $this->read_at?->toIso8601ZuluString(), 'created_at' => $this->created_at?->toIso8601ZuluString(), 'lock_version' => $this->lock_version,
            ...($this->withDecision ? ['decision' => $this->itsDecision($request->user())] : []),
        ];
    }

    /** What followed, as far as this reader may know of it. @return ?array<string, mixed> */
    private function itsDecision(?User $reader): ?array
    {
        if ($this->decision_id === null) {
            return null;
        }

        $one = $reader !== null && CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, (int) $this->legal_entity_id) ? StrategyDecision::query()->find($this->decision_id) : null;

        return $one === null ? ['id' => null, 'state' => null, 'link' => null, 'lessons' => []] : [
            'id' => $one->id, 'state' => $one->state, 'link' => '/strategy/decisions/'.$one->id.'?entity='.$this->legal_entity_id,
            'lessons' => StrategyLesson::query()->where('decision_id', $one->id)->where('state', '<>', StrategyLesson::RETIRED)->orderBy('id')->limit(20)->get(['id', 'text', 'language', 'state'])->map(static fn (StrategyLesson $its): array => ['id' => $its->id, 'text' => $its->text, 'language' => $its->language, 'state' => $its->state])->all(),
        ];
    }
}
