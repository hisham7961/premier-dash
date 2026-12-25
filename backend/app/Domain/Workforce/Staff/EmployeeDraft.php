<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Models\WorkforceEmployee;

/**
 * An employee somebody wants to have in an office: from a role of the catalogue, from nothing, or one that is shared
 * already. What is left out comes from the role.
 */
final readonly class EmployeeDraft
{
    /**
     * @param  int|null  $shared  the number of an employee of {@see StaffDesk::pool()}, who then keeps their name and face
     * @param  array{name_en?: string|null, name_ar?: string|null, title_en?: string|null, title_ar?: string|null, about_en?: string|null, about_ar?: string|null}  $words
     * @param  array{cast: string, cloth: string, accent: string}|null  $look
     * @param  int|null  $forUser  whose assistant it is; only a personal one has somebody
     * @param  array<string, mixed>  $place  keys of {@see StaffPlaces::KEYS}
     * @param  array<string, mixed>  $terms  keys of {@see Terms::UNSAID}, over those of the role
     * @param  array<string, int|string|null>|null  $begunFrom  a template of the office or a copied employee, as it is kept; a role, a shared one and nothing at all are told by the rest
     * @param  list<int>  $writtenBefore  who wrote the words it begins from, where nobody approved those
     */
    public function __construct(
        public ?string $template = null,
        public string $kind = WorkforceEmployee::DEDICATED,
        public ?int $shared = null,
        public array $words = [],
        public ?array $look = null,
        public ?int $forUser = null,
        public array $place = [],
        public array $terms = [],
        public ?array $begunFrom = null,
        public array $writtenBefore = [],
    ) {}
}
