<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Spend;

use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Strategy\Spend\CeilingDesk;
use App\Models\AiProvider;
use App\Models\ResearchCeiling;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What several companies may take together in a month. */
final class CeilingRequest extends FormRequest
{
    /** One over a company they do not hold is not there, before anything that was sent about it is looked at. */
    public function authorize(CeilingDesk $ceilings): bool
    {
        $ceiling = $this->route('ceiling');

        if ($ceiling instanceof ResearchCeiling && ! $ceilings->isOpenTo($ceiling, $this->user())) {
            throw (new ModelNotFoundException)->setModel(ResearchCeiling::class);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'reaches_all' => ['required', 'boolean'],
            'companies' => ['present', 'array', 'max:200'],
            'companies.*' => ['integer', 'min:1', 'distinct'],
            'module' => ['nullable', 'string', Rule::in(ResearchModule::ALL)],
            'provider' => ['nullable', 'string', Rule::in([RunAllowance::PAID_SEARCH, ...AiProvider::query()->where('kind', '<>', AiProvider::KIND_MOCK)->pluck('key')->all()])],
            'month_usd' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'month_pages' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'because' => ['nullable', 'string', 'max:1000'],
            'is_on' => ['required', 'boolean'],
        ];
    }

    /** @return array{name: string, reaches_all: bool, companies: list<int>, module: ?string, provider: ?string, month_usd: ?string, month_pages: ?int, because: ?string, is_on: bool} */
    public function says(): array
    {
        $said = $this->validated();

        return [
            'name' => $said['name'], 'reaches_all' => $this->boolean('reaches_all'), 'companies' => array_map(intval(...), array_values($said['companies'])),
            'module' => $said['module'] ?? null, 'provider' => $said['provider'] ?? null, 'month_usd' => $said['month_usd'] ?? null,
            'month_pages' => isset($said['month_pages']) ? (int) $said['month_pages'] : null, 'because' => $said['because'] ?? null, 'is_on' => $this->boolean('is_on'),
        ];
    }
}
