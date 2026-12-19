<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ReorderDecision;
use Illuminate\Validation\Rule;

/**
 * One owner's decision about one recommendation, in one company.
 *
 * The company is required and is never defaulted from the scope in view. A decision is the only
 * thing on this module that changes state, and a decision filed against "whichever company happened
 * to be selected" is the kind of mistake that is invisible until somebody buys for the wrong branch.
 * Naming it is one more field on a form and one fewer way to be wrong.
 *
 * `against_quantity` is optional and is the figure the reader had on screen. Where it is sent and
 * disagrees with what the engine says at the moment of the decision, the decision is refused rather
 * than recorded: the owner is approving a number, and if the number has moved since the page loaded
 * they should be shown the new one and asked again. Where it is omitted the server's own figure
 * stands, which is what a client that has just loaded the list is doing anyway.
 */
class ReorderDecisionRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company' => ['required', 'integer', 'min:1'],
            'product' => ['required', 'integer', 'min:1'],
            'status' => ['required', Rule::in(ReorderDecision::STATUSES)],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:64'],
            // A decimal string, not a float: the figure on screen is exact and is compared exactly.
            'against_quantity' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^-?\d{1,20}(\.\d{1,8})?$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'company.required' => 'Name the company this decision is for.',
            'product.required' => 'Name the product this decision is about.',
            'status.in' => 'A decision is approved, rejected, ordered or cleared.',
            'against_quantity.regex' => 'The quantity you are deciding against must be a plain number.',
        ];
    }

    public function companyId(): int
    {
        return (int) $this->input('company');
    }

    public function productId(): int
    {
        return (int) $this->input('product');
    }

    public function status(): string
    {
        return (string) $this->input('status');
    }

    public function note(): ?string
    {
        $note = $this->input('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }

    public function reference(): ?string
    {
        $reference = $this->input('reference');

        return is_string($reference) && trim($reference) !== '' ? trim($reference) : null;
    }

    /** The quantity the reader had in front of them, if their client sent it. */
    public function againstQuantity(): ?string
    {
        $quantity = $this->input('against_quantity');

        return is_string($quantity) && trim($quantity) !== '' ? trim($quantity) : null;
    }
}
