<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workforce\StaffAnswer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The roles that come with the product. The same for everybody, so they say nothing of any office. */
final class TemplatesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $department = $request->validate(['department' => ['nullable', 'string', 'max:24']])['department'] ?? null;

        return response()->json(['data' => array_values(array_map(StaffAnswer::template(...), array_filter(TemplateCatalogue::all(), static fn ($one): bool => $department === null || $one->department === $department)))]);
    }

    /** One role, with the terms an employee of it begins with. */
    public function show(string $template): JsonResponse
    {
        $found = TemplateCatalogue::get($template);

        return $found === null ? abort(404) : response()->json(['data' => [...StaffAnswer::template($found), 'permissions' => $found->permissions, 'terms' => Terms::whole($found->terms())]]);
    }
}
