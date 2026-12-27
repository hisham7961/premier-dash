<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Supply;

use App\Models\EnterpriseStockLook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LookAtStockRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'article' => ['required', 'integer', 'min:1'], 'counted' => ['required', 'decimal:0,4', 'max:999999999999'], 'in_books' => ['required', 'decimal:0,4', 'max:999999999999'],
            'found' => ['required', 'string', Rule::in(EnterpriseStockLook::FOUND)], 'note' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array{article: int, counted: string, in_books: string, found: string, note: string} */
    public function said(): array
    {
        $given = $this->validated();

        return ['article' => (int) $given['article'], 'counted' => (string) $given['counted'], 'in_books' => (string) $given['in_books'], 'found' => $given['found'], 'note' => $given['note']];
    }
}
