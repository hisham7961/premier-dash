<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use App\Domain\Connect\Manifest\ManifestCheck;
use App\Models\ConnectStop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which reading of a company is stopped, why, and until when where that is known. */
final class StopRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in(ConnectStop::SCOPES)],
            'account_id' => ['integer', 'min:1', 'required_if:scope,'.ConnectStop::ACCOUNT, 'prohibited_unless:scope,'.ConnectStop::ACCOUNT],
            'provider' => ['string', 'regex:/^[a-z][a-z0-9_]{1,63}$/D', 'required_if:scope,'.ConnectStop::PROVIDER, 'prohibited_unless:scope,'.ConnectStop::PROVIDER],
            'area' => ['string', Rule::in(ManifestCheck::AREAS), 'required_if:scope,'.ConnectStop::AREA, 'prohibited_unless:scope,'.ConnectStop::AREA],
            'why' => ['required', 'string', 'min:3', 'max:500'],
            'until' => ['nullable', 'date', 'after:now'],
        ];
    }
}
