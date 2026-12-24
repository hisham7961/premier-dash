<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\PartnerDesk;
use App\Http\Requests\Strategy\PublicPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Somebody the company could buy from, sell through or work with. */
final class NamePartnerRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:200'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'role' => ['required', Rule::in(PartnerDesk::ROLES)],
            'why' => ['required', 'string', 'min:3', 'max:500'],
            'address' => ['nullable', 'string', 'max:2048', new PublicPage],
            'markets' => ['array', 'max:60'],
            'markets.*' => ['string', 'distinct', 'regex:/^[A-Z]{2}$/'],
        ];
    }
}
