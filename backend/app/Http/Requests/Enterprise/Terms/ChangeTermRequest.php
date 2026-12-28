<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Terms;

use App\Models\EnterpriseTerm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a person says of a draft. What each field of the body may hold is checked where the fields are named. */
final class ChangeTermRequest extends FormRequest
{
    /** A thing of the company by its number, or a supplier only the books know. */
    public const string SUPPLIER = '/^(?:[1-9]\d{0,17}|odoo:[1-9]\d{0,17}:[1-9]\d{0,17})\z/';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $number = ['nullable', 'integer', 'min:1'];
        $days = ['nullable', 'integer', 'min:0', 'max:3650'];
        $day = ['nullable', 'date_format:Y-m-d', 'after:1990-01-01', 'before:2100-01-01'];

        return [
            'version' => ['required', 'integer', 'min:0'], 'body' => ['present', 'array', 'max:30'], 'supplier' => ['nullable', 'regex:'.self::SUPPLIER], 'source' => $number, 'service' => ['nullable', 'string', 'max:190'], 'partner' => ['nullable', 'string', 'max:190'],
            'owes' => ['nullable', Rule::in([EnterpriseTerm::THEY, EnterpriseTerm::WE])], 'from' => $day, 'to' => $day, 'notice_days' => $days, 'claim_days' => $days, 'replaces' => $number, 'table' => $number,
        ];
    }

    /** @return array{body: array<string, mixed>, supplier: int|string|null, source: ?int, service: ?string, partner: ?string, owes: ?string, from: ?string, to: ?string, notice_days: ?int, claim_days: ?int, replaces: ?int, table: ?int} */
    public function said(): array
    {
        $given = $this->validated();
        $number = static fn (string $key): ?int => isset($given[$key]) ? (int) $given[$key] : null;
        $words = static fn (string $key): ?string => isset($given[$key]) ? trim((string) $given[$key]) : null;

        return [
            'body' => (array) $this->input('body'), 'supplier' => is_numeric($given['supplier'] ?? null) ? $number('supplier') : $words('supplier'), 'source' => $number('source'), 'service' => $words('service'), 'partner' => $words('partner'), 'owes' => $words('owes'), 'from' => $words('from'), 'to' => $words('to'),
            'notice_days' => $number('notice_days'), 'claim_days' => $number('claim_days'), 'replaces' => $number('replaces'), 'table' => $number('table'),
        ];
    }
}
