<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use Illuminate\Foundation\Http\FormRequest;

/** A calendar month of the office, or the one that runs. */
final class CostsOfAMonthRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['month' => ['sometimes', 'date_format:Y-m']];
    }
}
