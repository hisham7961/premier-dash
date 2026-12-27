<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Builder;

use App\Domain\Connect\Build\FromOpenApi;
use App\Domain\Connect\Build\NotBuilt;
use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use JsonException;
use Override;

/** What is sent to the builder, by the name of the address. A step and an example come as the text they are: an empty word in them means something. */
final class BuilderRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $seen = ['lock_version' => ['required', 'integer', 'min:1']];
        $source = ['key' => ['nullable', 'string', 'max:120'], 'currency' => ['nullable', 'string', new CurrencyInUse], 'zone' => ['nullable', 'timezone:all'], 'numbers' => ['sometimes', 'array', 'max:50'], 'numbers.*' => ['string', 'max:80']];
        $dataset = ['dataset' => ['required', 'string', 'regex:/^[a-z_]{2,40}$/']];

        return match (Str::afterLast((string) $this->route()?->getName(), 'builder.')) {
            'proposals.store' => ['from' => ['sometimes', 'integer', 'min:1'], 'contract' => ['nullable', 'string', 'max:63'], 'name' => ['required_without:from', 'string', 'max:40'], 'names' => ['required_without:from', 'array:en,ar'], 'names.en' => ['required_with:names', 'string', 'max:120'], 'names.ar' => ['required_with:names', 'string', 'max:120']],
            'proposals.step' => ['part' => ['required', 'string', 'max:400000'], ...$seen],
            'proposals.lines' => ['take' => ['present', 'array', 'max:600'], 'take.*' => ['integer'], 'leave' => ['present', 'array', 'max:600'], 'leave.*' => ['integer'], ...$seen],
            'proposals.describe' => ['text' => ['required', 'string', 'max:'.FromOpenApi::MOST_BYTES], ...$seen],
            'proposals.pages' => ['addresses' => ['required', 'array', 'min:1', 'max:8'], 'addresses.*' => ['required', 'string', 'distinct', 'max:2000', 'url:https'], ...$seen],
            'proposals.match' => [...$dataset, 'example' => ['required', 'string', 'max:2000000'], ...$seen],
            'proposals.example' => [...$dataset, 'body' => ['required', 'string', 'max:2000000'], 'kind' => ['required', 'in:json,csv,text'], ...$source],
            'proposals.question' => [...$dataset, 'settings' => ['sometimes', 'array', 'max:20'], 'settings.*' => ['string', 'max:253'], 'secrets' => ['sometimes', 'array', 'max:8'], 'secrets.*' => ['string', 'max:16384'], ...$source],
            'proposals.changes' => [...$dataset, 'source' => ['required', 'integer', 'min:1']],
            'proposals.hand_in' => ['because' => ['required', 'string', 'min:3', 'max:1000'], ...$seen],
            default => [],
        };
    }

    /** What stands in it as typed, before anything trims it or takes an empty word away. */
    public function typed(string $field): string
    {
        return (string) (json_decode($this->getContent(), true)[$field] ?? $this->validated($field));
    }

    /** @return array<array-key, mixed> */
    public function part(): array
    {
        try {
            $part = json_decode($this->typed('part'), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw NotBuilt::because('not_json');
        }

        return is_array($part) ? $part : throw NotBuilt::because('not_json');
    }

    /** @return array{key: ?string, currency: ?string, zone: ?string, numbers: list<string>} the source it is as if from */
    public function source(): array
    {
        return ['key' => $this->validated('key'), 'currency' => $this->validated('currency'), 'zone' => $this->validated('zone'), 'numbers' => array_values((array) $this->validated('numbers', []))];
    }

    public function seen(): int
    {
        return (int) $this->validated('lock_version');
    }

    /** @return array<string, string> */
    #[Override]
    public function attributes(): array
    {
        return ['names.en' => __('enterprise_builder.words.name_en'), 'names.ar' => __('enterprise_builder.words.name_ar')];
    }
}
