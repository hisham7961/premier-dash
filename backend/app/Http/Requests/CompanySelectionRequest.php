<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of the one request that stores a company selection.
 *
 * `present` rather than `required`, because an empty list is a meaningful answer: it is the
 * clients' "every company I may see", and choosing it clears the stored selection rather than
 * leaving the reader pinned to whatever they chose last. `required` would reject `[]`, which
 * Laravel counts as absent.
 *
 * An `array` rather than the comma-separated string the read endpoints accept, and
 * deliberately not `all`: `?companies=all` is a report shape rather than a place to be, and
 * has never been stored as a selection. A client that sends it here is refused by this rule
 * rather than quietly having every company written down as a choice.
 */
class CompanySelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'companies' => ['present', 'array'],
            'companies.*' => ['integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'companies.array' => 'A company selection is a list of company ids. '
                .'"all" asks a report to cover everything and is not a place to be.',
        ];
    }

    /**
     * The ids as the reader asked for them, before any intersection with their grants.
     *
     * `ResolveCompanyContext` has already resolved and authorised the same list — including
     * refusing a combination this reader may not ask for — so the controller stores the
     * resolved scope rather than this. This is here for the one thing the resolved scope
     * cannot say: whether the reader named no company at all, which is a choice to clear.
     *
     * @return list<int>
     */
    public function companyIds(): array
    {
        /** @var array<int, mixed> $raw */
        $raw = $this->validated()['companies'] ?? [];

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) $v, $raw),
            static fn (int $id): bool => $id > 0,
        )));
    }
}
