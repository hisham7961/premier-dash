<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use Illuminate\Foundation\Http\FormRequest;

/** A yes may stand without words. A no says why, for whoever finds the same again. */
final class DecideAboutAFindRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['because' => [$this->route()?->getActionMethod() === 'confirm' ? 'nullable' : 'required', 'string', 'min:3', 'max:500']];
    }

    public function because(): ?string
    {
        $because = $this->validated('because');

        return $because === null ? null : trim($because);
    }
}
