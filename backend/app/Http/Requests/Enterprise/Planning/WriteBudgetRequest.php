<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Planning;

use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\Pieces;
use App\Domain\Budgeting\Versions\PlanBasis;
use App\Domain\Budgeting\Versions\Spread;
use App\Models\Budget;
use App\Models\Currency;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A version of a budget as somebody writes it. What it is about is said once, with the first draft, and stays. */
final class WriteBudgetRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $amount = ['string', 'regex:/^\d{1,12}(\.\d{1,3})?$/'];
        $isMade = in_array($this->input('scope'), BudgetScope::MADE_OF_MEMBERS, true);
        $isNew = $this->isMethod('POST') ? [
            'measure' => ['required', 'string', Rule::in(PlanBasis::measures())], 'scope' => ['required', 'string', Rule::in([...BudgetScope::ALL, ...array_keys(BudgetScope::OF_VERSIONS)])], 'books' => ['nullable', 'integer', 'min:1'],
            'member' => [Rule::requiredIf($this->input('scope') !== BudgetScope::COMPANY), 'nullable', 'string', $isMade ? 'max:80' : 'max:500'], 'period_type' => ['required', 'string', Rule::in(Budget::PERIOD_TYPES)],
            'dimension' => [Rule::requiredIf($isMade), Rule::prohibitedIf(! $isMade), 'string', Rule::in(BudgetScope::MEMBERS_OF)], 'members' => [Rule::requiredIf($isMade), Rule::prohibitedIf(! $isMade), 'array', 'list', 'max:50'], 'members.*' => ['string', 'max:500', 'distinct'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01', static fn (string $at, mixed $day, Closure $fail): mixed => str_ends_with((string) $day, '-01') || $fail((string) __('enterprise_plan.problems.begins_with_a_month'))],
        ] : ['lock_version' => ['required', 'integer', 'min:1']];

        return $isNew + [
            'currency' => ['required', ...Currency::codeRules()], 'spread' => ['required', 'string', Rule::in(Spread::ALL)], 'total' => ['required_unless:spread,by_hand', 'nullable', ...$amount], 'amounts' => ['required_if:spread,by_hand', 'nullable', 'array', 'list', 'max:12'], 'amounts.*' => ['required', ...$amount],
            'pieces' => ['nullable', 'array', 'list', 'max:12'], 'pieces.*' => ['required', ...$amount],
            'alert_at_percent' => ['sometimes', 'integer', 'between:1,500'], 'minds_the_pace' => ['sometimes', 'boolean'], 'why' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $text = static fn (mixed $one): mixed => is_int($one) || is_float($one) ? (string) $one : $one;
        $this->merge(array_filter([
            'currency' => is_string($this->input('currency')) ? mb_strtoupper(trim($this->input('currency'))) : null, 'total' => $text($this->input('total')),
            'amounts' => is_array($this->input('amounts')) ? array_map($text, $this->input('amounts')) : null, 'pieces' => is_array($this->input('pieces')) ? array_map($text, $this->input('pieces')) : null,
        ], static fn (mixed $one): bool => $one !== null));
    }

    /** @return array<string, mixed> */
    public function said(): array
    {
        $given = $this->validated();
        $measure = $given['measure'] ?? $this->route('version')?->measure;

        return [
            'measure' => $measure, 'scope' => $given['scope'] ?? null, 'books' => isset($given['books']) ? (int) $given['books'] : null, 'member' => $given['member'] ?? '', 'dimension' => $given['dimension'] ?? null, 'members' => $given['members'] ?? null,
            'period_type' => $given['period_type'] ?? null, 'starts_on' => $given['starts_on'] ?? null, 'currency' => $given['currency'], 'spread' => $given['spread'], 'total' => $given['total'] ?? null, 'amounts' => $given['amounts'] ?? [],
            'pieces' => isset($given['pieces']) && Pieces::countedBy((string) $measure) !== null ? $given['pieces'] : null, 'counted_by' => Pieces::countedBy((string) $measure),
            'alert_at_percent' => (int) ($given['alert_at_percent'] ?? 80), 'minds_the_pace' => (bool) ($given['minds_the_pace'] ?? true), 'why' => trim($given['why']), 'lock_version' => $given['lock_version'] ?? null,
        ];
    }
}
