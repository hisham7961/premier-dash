<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use App\Http\Requests\Workforce\People\PromoteRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A move somebody has in mind: a state, another department (`place`) or another company (`transfer`). */
final class AskMoveRequest extends FormRequest
{
    /** Who leads it, reviews it and answers for it. Each may change without the department. */
    private const LINES = ['manager_user_id', 'manager_deployment_id', 'reviewer_user_id', 'reviewer_deployment_id', 'responsible_user_id'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'in:draft,testing,in_review,approved,active,limited,suspended,retired,place,transfer,promotion'],
            ...PromoteRequest::TO,
            'department_id' => [Rule::requiredIf(fn (): bool => $this->input('to') === 'place' && ! $this->hasAny(self::LINES)), 'nullable', 'integer', 'min:1'],
            ...array_fill_keys(self::LINES, ['sometimes', 'nullable', 'integer', 'min:1']),
            'office_id' => ['required_if:to,transfer', 'nullable', 'integer', 'min:1'],
            'successor_deployment_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, int|null> the place that was named, in the keys the desk takes; what is not named stays */
    public function place(): array
    {
        return array_map(static fn (mixed $one): ?int => $one === null ? null : (int) $one, array_intersect_key($this->validated(), array_flip(['department_id', ...self::LINES])));
    }
}
