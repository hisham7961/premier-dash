<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Http\Requests\Strategy\PublicPage;
use App\Models\StrategyRivalPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FollowPageRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'address' => ['required', 'string', 'max:2000', new PublicPage],
            'kind' => ['required', Rule::in(StrategyRivalPage::KINDS)],
        ];
    }
}
