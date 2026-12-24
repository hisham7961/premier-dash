<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Center;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CenterSearch;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Center\WhatToNarrowBy;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\StrategyServiceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What stands above and beside every page of the strategic center: its companies, its filters, its search and who may do what. */
final class ViewController extends Controller
{
    /** The companies somebody can choose between, and those that are closed to them with the reason. */
    public function companies(Request $request, StrategySwitch $switch, LegalEntityContext $entities): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $ids = $reader->isFromOutside() ? [] : LegalEntityContext::grantedTo($reader);
        $on = $switch->among($ids);

        $companies = $entities->runOverGranted($reader, static fn (): array => LegalEntity::query()->whereKey($ids)->orderBy('id')->get()
            ->map(static fn (LegalEntity $one): array => [
                'id' => (int) $one->id,
                'name' => $one->displayName('en'),
                'name_ar' => $one->displayName('ar'),
                'kind' => $one->kind,
                'closed' => CompaniesInReach::whyNot($reader, (int) $one->id),
                'is_on' => in_array((int) $one->id, $on, true),
                'books' => CompanyContext::heldBy($reader, CompanyAuthority::companiesBehind((int) $one->id)),
            ])->all());

        return response()->json(['data' => ['is_on' => $switch->isOn(), 'companies' => $companies]]);
    }

    public function choices(Request $request, LegalEntity $entity, WhatToNarrowBy $choices): JsonResponse
    {
        return response()->json(['data' => $choices->of($entity, $request->user())]);
    }

    public function search(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120'], 'per_group' => ['nullable', 'integer', 'min:1', 'max:20']]);
        $search = new CenterSearch(app()->tagged(IsFoundBySearch::class), StrategyServiceProvider::PARTS);

        return response()->json([
            'data' => ['groups' => $search->find($entity, $request->user(), trim((string) $asked['q']), (int) ($asked['per_group'] ?? 5))],
            'meta' => ['skipped' => []],
        ]);
    }

    /** Every permission of the center in the words it has where permissions are given. */
    public function settings(): JsonResponse
    {
        $permissions = [];

        foreach (Permissions::catalogue() as $key => [$group, $name, $arabic, $isSensitive, $does, $doesInArabic]) {
            if ($group === 'strategy') {
                $permissions[] = [
                    'key' => $key, 'name' => $name, 'name_ar' => $arabic, 'does' => $does, 'does_ar' => $doesInArabic, 'is_sensitive' => $isSensitive,
                ];
            }
        }

        return response()->json(['data' => ['permissions' => $permissions]]);
    }
}
