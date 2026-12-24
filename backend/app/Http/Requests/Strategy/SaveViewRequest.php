<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy;

use App\Domain\Navigation\Page;
use App\Domain\Navigation\Pages\StrategyPages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveViewRequest extends FormRequest
{
    /** What an address of the center can be narrowed by, as it is written there. */
    private const NAMES = ['range', 'start', 'end', 'activity', 'brand', 'product', 'category', 'market', 'country', 'basis', 'currency'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'page' => ['required', 'string', Rule::in(self::pages())],
            'view' => ['present', 'array:'.implode(',', self::NAMES)],
            'view.*' => ['string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function view(): array
    {
        return $this->validated('view') ?? [];
    }

    /** The pages of the center that show a list and no single record. @return list<string> */
    private static function pages(): array
    {
        return array_values(array_map(
            static fn (Page $page): string => $page->id,
            array_filter(StrategyPages::all(), static fn (Page $page): bool => ! str_contains($page->address, ':')),
        ));
    }
}
