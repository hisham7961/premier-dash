<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Group;

use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\Feasibility\PlanCase;
use App\Domain\Strategy\Group\CapitalBeside;
use App\Domain\Strategy\Group\Scenario;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\StrategyGroupView;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Something about several companies, written or changed. Its companies are named once and stay. */
final class GroupRecordRequest extends FormRequest
{
    public const ABOUT = ['supply', 'market', 'distribution', 'service', 'stock', 'people', 'brand', 'funding', 'other'];

    private const DAY = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-01-01'];

    public function kind(): string
    {
        $record = $this->route('record');

        return $record instanceof StrategyGroupView ? $record->kind : (string) $this->route('kind');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isNew = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'max:200'],
            'language' => ['required', Rule::in(['ar', 'en'])],
            'company_ids' => [$isNew ? 'required' : 'prohibited', 'array', 'min:2', 'max:50'],
            'company_ids.*' => ['integer', 'min:1', 'distinct'],
            'request_key' => ['sometimes', 'nullable', $isNew ? 'uuid' : 'prohibited'],
            'version' => [$isNew ? 'prohibited' : 'required', 'integer', 'min:1'],
            'because' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
            ...match ($this->kind()) {
                StrategyGroupView::COMPARISON => CapitalLaidRequest::criteria(),
                StrategyGroupView::SCENARIO => [
                    'choices' => ['required', 'array', 'min:1', 'max:'.CapitalBeside::MOST],
                    'choices.*' => ['array:option_id,case,later_months'],
                    'choices.*.option_id' => ['required', 'integer', 'min:1', 'distinct'],
                    'choices.*.case' => ['required', Rule::in([PlanCase::BASE, PlanCase::BEST, PlanCase::WORST])],
                    'choices.*.later_months' => ['sometimes', 'integer', 'min:0', 'max:'.Scenario::LATEST],
                ],
                StrategyGroupView::COLLABORATION => [
                    'about' => ['required', Rule::in(self::ABOUT)],
                    'purpose' => ['required', 'string', 'max:4000'],
                    'risks' => ['sometimes', 'nullable', 'string', 'max:4000'],
                    'starts_on' => self::DAY, 'ends_on' => [...self::DAY, 'after_or_equal:starts_on'], 'review_on' => self::DAY,
                    'sides' => ['required', 'array', 'min:2', 'max:50'],
                    'sides.*' => ['array:company_id,gives,gets'],
                    'sides.*.company_id' => ['required', 'integer', 'min:1', 'distinct'],
                    'sides.*.gives' => ['nullable', 'string', 'max:2000'],
                    'sides.*.gets' => ['nullable', 'string', 'max:2000'],
                    'dealings' => ['sometimes', 'array', 'max:20'],
                    'dealings.*' => ['array:from,to,what,amount,currency,every,basis'],
                    'dealings.*.from' => ['required', 'integer', 'min:1'],
                    'dealings.*.to' => ['required', 'integer', 'min:1'],
                    'dealings.*.what' => ['required', 'string', 'max:500'],
                    'dealings.*.amount' => ['nullable', 'string', CapitalOptionRequest::AMOUNT],
                    'dealings.*.currency' => ['nullable', 'required_with:dealings.*.amount', 'string', new CurrencyInUse],
                    'dealings.*.every' => ['nullable', 'required_with:dealings.*.amount', Rule::in(['once', 'month', 'year'])],
                    'dealings.*.basis' => ['nullable', 'required_with:dealings.*.amount', Rule::in(AmountBasis::ALL)],
                ],
                default => [],
            },
        ];
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        $said = $this->validated();

        return ['note' => $said['note'] ?? null, ...match ($this->kind()) {
            StrategyGroupView::COMPARISON => CapitalLaidRequest::content($said),
            StrategyGroupView::SCENARIO => ['choices' => array_values(array_map(static fn (array $one): array => [
                'option_id' => (int) $one['option_id'], 'case' => $one['case'], 'later_months' => (int) ($one['later_months'] ?? 0),
            ], $said['choices']))],
            StrategyGroupView::COLLABORATION => [
                ...array_replace(array_fill_keys(['about', 'purpose', 'risks', 'starts_on', 'ends_on', 'review_on'], null), array_intersect_key($said, array_flip(['about', 'purpose', 'risks', 'starts_on', 'ends_on', 'review_on']))),
                'sides' => array_values(array_map(static fn (array $one): array => ['company_id' => (int) $one['company_id'], 'gives' => $one['gives'] ?? null, 'gets' => $one['gets'] ?? null], $said['sides'])),
                'dealings' => array_values(array_map(static fn (array $one): array => [
                    'from' => (int) $one['from'], 'to' => (int) $one['to'], 'what' => $one['what'], 'amount' => $one['amount'] ?? null,
                    'currency' => $one['currency'] ?? null, 'every' => $one['every'] ?? null, 'basis' => $one['basis'] ?? null,
                ], $said['dealings'] ?? [])),
            ],
            default => [],
        }];
    }
}
