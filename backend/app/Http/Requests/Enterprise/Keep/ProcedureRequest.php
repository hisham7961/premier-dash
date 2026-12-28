<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Keep;

use App\Domain\Enterprise\Center\Area;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Procedures\Writing;
use App\Models\EnterpriseProcedure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a procedure is about and what a version of it says. Each address takes the half it is for. */
final class ProcedureRequest extends FormRequest
{
    private const TEXT = 400_000;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $about = [
            'area' => ['nullable', Rule::in(array_map(static fn (Area $one): string => $one->key, Areas::all()))], 'process' => ['nullable', 'string', 'max:64'], 'needs' => ['present', 'array'], 'needs.*' => ['string', 'distinct', Rule::in(Writing::MAY_NEED)],
            'owner_id' => ['required', 'integer', 'min:1'], 'keeps_months' => ['nullable', 'integer', 'min:1', 'max:600'],
        ];
        $said = [
            'title' => ['required', 'string', 'max:200'], 'summary' => ['nullable', 'string', 'max:1000'], 'text' => ['nullable', 'string', 'max:'.self::TEXT], 'legal_document_id' => ['nullable', 'integer', 'min:1'], 'because' => ['required', 'string', 'max:500'],
            'steps' => ['sometimes', 'array', 'max:100'], 'steps.*.text' => ['required', 'string', 'max:500'], 'steps.*.activity' => ['nullable', 'string', 'max:191'], 'steps.*.is_must' => ['sometimes', 'boolean'],
        ];

        return match (true) {
            $this->routeIs('*.procedures.store') => ['kind' => ['required', Rule::in(EnterpriseProcedure::KINDS)]] + $about + $said,
            $this->routeIs('*.procedures.about') => $about,
            $this->routeIs('*.procedures.change') => ['lock_version' => ['required', 'integer', 'min:1']] + $said,
            default => $said,
        };
    }

    /** @return array<string, mixed> */
    public function about(): array
    {
        $its = $this->validated();

        return (isset($its['kind']) ? ['kind' => $its['kind']] : []) + [
            'area' => $its['area'] ?? null, 'process' => $its['process'] ?? null, 'needs' => array_values($its['needs']), 'owner_id' => (int) $its['owner_id'], 'keeps_months' => isset($its['keeps_months']) ? (int) $its['keeps_months'] : null,
        ];
    }

    /** @return array{title: string, summary: ?string, text: ?string, legal_document_id: ?int, steps: list<array{text: string, activity: ?string, is_must: bool}>, because: string} */
    public function said(): array
    {
        $its = $this->validated();

        return [
            'title' => $its['title'], 'summary' => $its['summary'] ?? null, 'text' => $its['text'] ?? null, 'legal_document_id' => isset($its['legal_document_id']) ? (int) $its['legal_document_id'] : null, 'because' => $its['because'],
            'steps' => array_values(array_map(static fn (array $one): array => ['text' => $one['text'], 'activity' => ($one['activity'] ?? '') === '' ? null : $one['activity'], 'is_must' => (bool) ($one['is_must'] ?? true)], $its['steps'] ?? [])),
        ];
    }
}
