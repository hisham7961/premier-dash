<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise;

use App\Domain\Fabric\Keep\Retention;
use Illuminate\Foundation\Http\FormRequest;

/** For how many days a dataset stays, or without an end, and why. Who may ask is on the route. */
final class ChooseKeepingRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['days' => ['present', 'nullable', 'integer', 'min:'.Retention::LEAST_DAYS, 'max:36500'], 'why' => ['required', 'string', 'max:300']];
    }
}
