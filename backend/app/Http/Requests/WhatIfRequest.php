<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * What an owner supposed, checked before any of it reaches the arithmetic.
 *
 * Three rules here are not shape checks but §36 itself:
 *
 * 1. A lever this platform cannot model is refused **by name and with its reason**, not dropped.
 *    Accepting it silently would answer a question nobody asked and return the answer under the
 *    asked-for name. {@see Lever::catalogue()}
 * 2. A price or discount assumption must say what it supposes about volume: §36's *"Do not assume
 *    sales volume remains unchanged unless explicitly selected."* Nought is a fine answer and now a
 *    stated one. {@see SimulationEngine::REQUIRES_VOLUME}
 * 3. One lever may be supposed once. Two selling-price assumptions in one request is a client bug,
 *    and silently keeping the last of them would hide it.
 */
class WhatIfRequest extends AnalyticsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'assumptions' => ['required', 'array', 'min:1', 'max:'.count(Lever::MODELLED)],
            'assumptions.*.lever' => ['required', 'string', Rule::in(Lever::ALL)],
            'assumptions.*.change_percent' => [
                'required',
                'numeric',
                'regex:/^-?\d{1,3}(\.\d{1,4})?$/',
                'between:-'.Lever::LIMIT.','.Lever::LIMIT,
            ],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var array<int, array<string, mixed>> $assumptions */
            $assumptions = (array) $this->input('assumptions', []);
            $seen = [];

            foreach ($assumptions as $index => $assumption) {
                $lever = is_array($assumption) ? ($assumption['lever'] ?? null) : null;

                if (! is_string($lever) || ! array_key_exists($lever, Lever::catalogue())) {
                    continue;
                }

                if (! Lever::modelled($lever)) {
                    $validator->errors()->add(
                        'assumptions.'.$index.'.lever',
                        Lever::catalogue()[$lever]['reason'] ?? 'This assumption is not modelled.',
                    );
                }

                if (in_array($lever, $seen, true)) {
                    $validator->errors()->add(
                        'assumptions.'.$index.'.lever',
                        'This assumption was supplied more than once. Send each lever at most once.',
                    );
                }

                $seen[] = $lever;
            }

            $needsVolume = array_intersect($seen, SimulationEngine::REQUIRES_VOLUME);

            if ($needsVolume !== [] && ! in_array(Lever::SALES_VOLUME, $seen, true)) {
                $validator->errors()->add('assumptions', implode(' ', [
                    'A change to '.implode(' or ', array_map(
                        static fn (string $lever): string => strtolower(Lever::catalogue()[$lever]['en']),
                        $needsVolume,
                    )).' needs a sales volume assumption beside it:',
                    'this module will not suppose that customers buy the same amount at a different',
                    'price unless somebody says so. Send sales_volume with a change_percent of 0 if',
                    'that is what you mean.',
                ]));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'assumptions.required' => 'A simulation needs at least one assumption.',
            'assumptions.*.change_percent.regex' => 'A change is a percentage with at most four decimal places.',
            'assumptions.*.change_percent.between' => 'A single assumption may not move a figure by more than '.Lever::LIMIT.' per cent.',
        ]);
    }

    /**
     * @return array<int, Assumption>
     */
    public function assumptions(): array
    {
        /** @var array<int, array<string, mixed>> $input */
        $input = (array) $this->validated('assumptions', []);

        return array_values(array_map(
            static fn (array $row): Assumption => Assumption::of(
                (string) $row['lever'],
                // Cast at the boundary, where JSON's float stops and exact decimals begin.
                is_scalar($row['change_percent']) ? (string) $row['change_percent'] : '0',
            ),
            $input,
        ));
    }
}
