<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use App\Http\Support\PresenceDesk;
use Illuminate\Foundation\Http\FormRequest;

/** Where the compliance center took a question up, or null to take the link away. */
final class LinkTheLawRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'link' => PresenceDesk::lawLink(),
        ];
    }
}
