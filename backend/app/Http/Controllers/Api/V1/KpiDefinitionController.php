<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiDefinitions;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Where did this number come from?" — answered for every figure on every screen.
 *
 * The UI puts this behind the ⓘ on each card. A caller only sees the definitions for figures
 * their role can actually see, so the help text never describes a number they are not shown.
 */
final class KpiDefinitionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // What a figure means is the same for every company, so holding it for one of them is enough.
        $definitions = KpiDefinitions::visibleTo([...$user->grantedPermissionKeys(), ...array_keys($user->companyPermissions())], $user->actsAsOwner());

        return response()->json([
            'data' => $definitions,
            'meta' => [
                'count' => count($definitions),
                'reporting_currency' => $user->effectiveReportingCurrency(),
                'timezone' => $user->effectiveTimezone(),
                'permissions' => Permissions::namesForFigures(array_column($definitions, 'permission')) + KpiDefinitions::withNoPermissionOfItsOwn(),
                'note' => 'Every figure is read from a local mirror of Odoo. Nothing here is written back to Odoo.',
                'note_ar' => 'كل رقم يُقرأ من نسخة محلية من أودو. لا يُكتب أي شيء هنا إلى أودو.',
            ],
        ]);
    }
}
