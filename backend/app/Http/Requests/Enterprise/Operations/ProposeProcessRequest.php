<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Operations;

use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How somebody says a process goes. Whether its steps go together is judged where the process is known. */
final class ProposeProcessRequest extends FormRequest
{
    private const STEP = ['string', 'max:60', 'regex:/^[^\s>][^>]*$/uD'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $lists = [];

        foreach (['steps', 'starts', 'exits', 'loose', 'optional', 'repeats', 'fails'] as $one) {
            $lists['definition.'.$one] = ['sometimes', 'list', 'max:60'];
            $lists["definition.{$one}.*"] = self::STEP;
        }

        return [
            'process' => ['required', 'string', 'max:130'], 'name' => ['nullable', 'string', 'max:120'], 'why' => ['required', 'string', 'max:500'],
            'definition' => ['required', 'array:steps,starts,ends,exits,loose,optional,repeats,fails,is,agreed,teams,fixed'], ...$lists,
            'definition.ends' => ['sometimes', 'list', 'max:10'], 'definition.ends.*' => ['list', 'min:1', 'max:10'], 'definition.ends.*.*' => self::STEP,
            'definition.is' => ['sometimes', 'array', 'max:200'], 'definition.is.*' => [Rule::in(['wait', 'work'])],
            'definition.agreed' => ['sometimes', 'list', 'max:40'], 'definition.agreed.*' => ['array:from,to,hours,in'], 'definition.agreed.*.from' => ['required', ...self::STEP], 'definition.agreed.*.to' => ['required', ...self::STEP],
            'definition.agreed.*.hours' => ['required', 'decimal:0,2'], 'definition.agreed.*.in' => ['required', Rule::in(['hours', 'working_hours'])],
            'definition.teams' => ['sometimes', 'array', 'max:100'], 'definition.teams.*' => ['integer', 'min:0', 'max:100000'],
            'definition.fixed' => ['sometimes', 'nullable', 'array:amount,currency'], 'definition.fixed.amount' => ['required_with:definition.fixed', 'decimal:0,3', 'gt:0', 'max:999999999999'], 'definition.fixed.currency' => ['required_with:definition.fixed', 'string', new CurrencyInUse],
        ];
    }

    /** @return array<string, mixed> only what was said, so that what nobody touched stays as it usually is */
    public function definition(): array
    {
        $said = array_filter((array) $this->validated('definition'), static fn (mixed $one): bool => $one !== null);
        isset($said['teams']) && $said['teams'] = array_map(intval(...), $said['teams']);
        isset($said['agreed']) && $said['agreed'] = array_map(static fn (array $one): array => [...$one, 'hours' => (string) $one['hours']], $said['agreed']);
        isset($said['fixed']) && $said['fixed']['amount'] = (string) $said['fixed']['amount'];

        return $said;
    }
}
