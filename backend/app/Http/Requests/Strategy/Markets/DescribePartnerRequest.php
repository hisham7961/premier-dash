<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\PartnerDesk;
use App\Http\Requests\Strategy\PublicPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What they handle, and the contact their business shows the public, with the page it was shown on. */
final class DescribePartnerRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'handles' => ['array', 'max:50'],
            'handles.*' => ['string', 'distinct', 'max:200'],
            'channels' => ['array', 'max:20'],
            'channels.*' => ['string', 'distinct', 'max:200'],
            'capacity' => ['nullable', 'string', 'max:1000'],
            'risks' => ['array', 'max:20'],
            'risks.*' => ['string', 'max:500'],
            'note' => ['nullable', 'string', 'max:4000'],
            'contact_kind' => ['nullable', 'required_with:contact,contact_page,contact_seen_on', Rule::in(PartnerDesk::CONTACTS)],
            'contact' => ['nullable', 'required_with:contact_kind', 'string', 'max:300'],
            'contact_page' => ['nullable', 'required_with:contact_kind', 'string', 'max:2048', new PublicPage],
            'contact_seen_on' => ['nullable', 'required_with:contact_kind', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
        ];
    }
}
