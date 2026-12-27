<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Supply;

use App\Domain\Enterprise\Supply\SupplyRules;
use App\Models\EnterpriseSupplyRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaySupplyRuleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $is = fn (string $kind): bool => $this->input('kind') === $kind;
        $only = static fn (bool $asked, mixed ...$rules): array => $asked ? $rules : ['prohibited'];
        [$store, $bill, $score] = [$is(EnterpriseSupplyRule::STORE), $is(EnterpriseSupplyRule::DIVIDING), $is(EnterpriseSupplyRule::SCORE)];
        $days = static fn (): array => $only($store, 'nullable', 'integer', 'min:0', 'max:3650');

        return [
            'kind' => ['required', 'string', Rule::in(EnterpriseSupplyRule::KINDS)], 'why' => ['required', 'string', 'min:10', 'max:500'],
            'store' => $only($store, 'required', 'string', 'max:220'), 'pieces' => $only($store, 'nullable', 'decimal:0,4', 'gt:0', 'max:999999999999'), 'cost_a_month' => $only($store, 'nullable', 'decimal:0,6', 'min:0', 'max:999999999999'),
            'least_days' => $days(), 'most_days' => $days(), 'days_to_reach' => $days(),
            'bill' => $only($bill, 'required', 'string', Rule::in(SupplyRules::BILLS)), 'consignment' => $only($bill, 'nullable', 'string', 'max:220'), 'by' => $only($bill, 'required', 'string', Rule::in(SupplyRules::DRIVERS)),
            'shares' => $only($bill, 'nullable', 'array', 'max:500'), 'shares.*' => ['decimal:0,6', 'min:0', 'max:100'],
            'weights' => $only($score, 'required', 'array:'.implode(',', SupplyRules::PARTS), 'size:'.count(SupplyRules::PARTS)), 'weights.*' => ['integer', 'min:0', 'max:100'],
        ];
    }

    /** @return array{kind: string, about: string, says: array<string, mixed>, why: string} */
    public function said(): array
    {
        $given = $this->validated();
        [$about, $says] = match ($given['kind']) {
            EnterpriseSupplyRule::STORE => [$given['store'], array_filter(array_intersect_key($given, array_flip(SupplyRules::OF_A_STORE)), static fn (mixed $one): bool => $one !== null)],
            EnterpriseSupplyRule::SCORE => ['', array_map(intval(...), $given['weights'])],
            default => [$given['bill'].(isset($given['consignment']) ? '@'.$given['consignment'] : ''), ['by' => $given['by'], ...(empty($given['shares']) ? [] : ['shares' => array_map(strval(...), $given['shares'])])]],
        };

        return ['kind' => $given['kind'], 'about' => $about, 'says' => $says, 'why' => $given['why']];
    }
}
