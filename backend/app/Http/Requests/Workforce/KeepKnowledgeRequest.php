<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Models\WorkforceKnowledge;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Something a person wants an office to remember, or how it is said right. */
final class KeepKnowledgeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // A correction stands where the former one stood, so it says neither where nor for whom.
        $where = $this->route('knowledge') === null ? 'nullable' : 'prohibited';

        return [
            'kind' => ['required', 'string', Rule::in(WorkforceKnowledge::KINDS)],
            'about' => ['required', 'string', 'max:'.KnowledgeDesk::LONGEST_ABOUT],
            'text' => ['required', 'string', 'max:'.KnowledgeDesk::LONGEST],
            'language' => ['nullable', 'string', 'in:ar,en'],
            'known_as' => ['nullable', 'array', 'max:12'],
            'known_as.*' => ['string', 'max:80'],
            'layer' => [$where, 'string', Rule::in(WorkforceKnowledge::LAYERS)],
            'department_id' => [$where, 'integer', 'required_if:layer,'.WorkforceKnowledge::OF_THE_WORK],
            'deployment_id' => [$where, 'integer', 'required_if:layer,'.WorkforceKnowledge::OF_AN_EMPLOYEE],
            'visibility' => [$where, 'string', Rule::in(WorkforceKnowledge::VISIBILITIES)],
            'source' => ['nullable', 'array:kind,id,title,version,on'],
            'source.kind' => ['required_with:source', 'string', 'max:24', 'regex:/^[a-z_]+$/'],
            'source.id' => ['required_with:source', 'max:160', static function (string $attribute, mixed $value, \Closure $fail): void {
                is_string($value) || is_int($value) || $fail(__('validation.string', ['attribute' => $attribute]));
            }],
            'source.title' => ['nullable', 'string', 'max:300'],
            'source.version' => ['nullable', 'string', 'max:80'],
            'source.on' => ['nullable', 'date_format:Y-m-d'],
            'confidence' => ['nullable', 'string', Rule::in(WorkforceKnowledge::CONFIDENCES)],
            'applies_to' => ['nullable', 'string', 'max:300'],
            'observed_on' => ['nullable', 'date_format:Y-m-d'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'needs' => ['nullable', 'array', 'max:12'],
            'needs.*' => ['string', Rule::in(Permissions::all())],
            'decision_id' => ['nullable', 'integer'],
        ];
    }

    public function toKeep(?int $replaces = null): ToKeep
    {
        $said = $this->validated();
        $source = $said['source'] ?? null;

        return new ToKeep(
            $said['kind'], $said['about'], $said['text'], $source === null ? null : ['kind' => $source['kind'], 'id' => $source['id'], 'title' => $source['title'] ?? null, 'version' => $source['version'] ?? null, 'on' => $source['on'] ?? null],
            array_values($said['needs'] ?? []), $said['valid_until'] ?? null, $said['layer'] ?? null, isset($said['department_id']) ? (int) $said['department_id'] : null, isset($said['deployment_id']) ? (int) $said['deployment_id'] : null,
            $said['visibility'] ?? null, $said['language'] ?? null, $said['confidence'] ?? null, $said['applies_to'] ?? null, array_values($said['known_as'] ?? []), $said['observed_on'] ?? null, $said['valid_from'] ?? null,
            isset($said['decision_id']) ? (int) $said['decision_id'] : null, $replaces,
        );
    }
}
