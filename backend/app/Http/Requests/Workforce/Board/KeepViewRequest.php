<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Board;

use App\Domain\Navigation\Page;
use App\Domain\Navigation\Pages\WorkforcePages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody narrowed a page to, under a name of their own. */
final class KeepViewRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'page' => ['required', 'string', Rule::in(self::pages())],
            // As it stands in the address of the page. Each page knows its own and lets the rest lie.
            'view' => ['present', 'array', 'max:20', static function (string $at, mixed $view, \Closure $fail): void {
                foreach (array_keys((array) $view) as $name) {
                    if (preg_match('/^[a-z][a-z_]{0,39}$/D', (string) $name) !== 1 || in_array($name, ['office', 'page'], true)) {
                        $fail(__('validation.array', ['attribute' => $at]));
                    }
                }
            }],
            'view.*' => ['string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function view(): array
    {
        return $this->validated('view') ?? [];
    }

    /** @return list<string> the pages of the center that show a list and no single record */
    private static function pages(): array
    {
        return array_values(array_map(static fn (Page $page): string => $page->id, array_filter(WorkforcePages::all(), static fn (Page $page): bool => ! str_contains($page->address, ':'))));
    }
}
