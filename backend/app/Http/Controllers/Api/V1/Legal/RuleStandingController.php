<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Monitoring\RuleConflicts;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Worded;
use App\Http\Controllers\Controller;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Which rule spoke on a day, what this platform knew of it then, and where two of them disagree.
 */
final class RuleStandingController extends Controller
{
    /**
     * The rules governing one jurisdiction on one day.
     *
     * Two dates, because they are two questions: when the law applies, and as of when this platform
     * is asked. With `known_at` in the past the answer is the one it would have given then.
     */
    public function inForce(Request $request, RulesInForce $rules): JsonResponse
    {
        $asked = $request->validate([
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'known_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'],
        ]);
        $on = $asked['on'] ?? BusinessTime::today()->toDateString();
        $knownAt = isset($asked['known_at']) ? CarbonImmutable::parse($asked['known_at']) : null;
        $settled = $rules->governingOn((int) $asked['jurisdiction_id'], $on, RuleOutcome::KINDS, knownAt: $knownAt);
        $trust = RuleProvenance::of([
            ...array_map(static fn (array $pair): int => (int) $pair[1]->id, $settled['governing']),
            ...array_merge([], ...array_column($settled['ambiguous'], 'version_ids')),
        ]);

        return response()->json([
            'data' => [
                'on' => $on,
                'known_at' => $knownAt?->toIso8601String(),
                'governing' => array_map(static fn (array $pair): array => self::present($pair[0], $pair[1], $trust), $settled['governing']),
                'ambiguous' => array_map(static fn (array $clash): array => [
                    'rule_key' => $clash['rule_key'],
                    'versions' => LegalRuleVersion::query()->with('rule')->whereKey($clash['version_ids'])->orderBy('id')->get()
                        ->map(static fn (LegalRuleVersion $version): array => self::present($version->rule, $version, $trust))->all(),
                ], $settled['ambiguous']),
            ],
        ]);
    }

    /** Where two approved rules answer one question differently. Both are shown and none is chosen. */
    public function conflicts(Request $request, RuleConflicts $conflicts): JsonResponse
    {
        $asked = $request->validate([
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'exists:jurisdictions,id'],
            'on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);
        $on = $asked['on'] ?? BusinessTime::today()->toDateString();
        $places = Jurisdiction::query()
            ->when($asked['jurisdiction_id'] ?? null,
                fn ($q, $id) => $q->whereKey(Jurisdiction::idsWithin((int) $id)))
            ->whereIn('id', CountryPack::query()->real()->select('jurisdiction_id'))
            ->orderBy('code')
            ->get();
        $found = [];

        foreach ($places as $place) {
            foreach ($conflicts->on($place, $on) as $clash) {
                $trust = RuleProvenance::of(array_map(static fn (LegalRuleVersion $version): int => (int) $version->id, $clash['versions']));
                $found[] = [
                    'why' => Worded::of('conflict', $clash['why']),
                    'jurisdiction' => $place->only(['id', 'code', 'name', 'name_ar']),
                    'kind' => $clash['kind'],
                    'topic' => $clash['topic'],
                    'versions' => array_map(
                        static fn (LegalRuleVersion $version): array => self::present($version->rule, $version, $trust),
                        $clash['versions'],
                    ),
                ];
            }
        }

        return response()->json(['data' => $found, 'meta' => ['on' => $on]]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $trust
     * @return array<string, mixed>
     */
    private static function present(?LegalRule $rule, LegalRuleVersion $version, array $trust): array
    {
        return [
            'rule' => $rule?->only(['id', 'key', 'kind', 'title', 'title_ar', 'country_pack_id']),
            'version_id' => (int) $version->id,
            'version_label' => $version->version_label,
            'status' => $version->status,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'activated_at' => $version->activated_at?->toIso8601String(),
            'superseded_at' => $version->superseded_at?->toIso8601String(),
            'outcome' => $version->outcome,
            'kind_name' => $rule === null ? null : RuleWords::say('kind.'.$rule->kind),
            // What it says where it applies, in the words its own page uses.
            'gives' => $rule === null ? [] : RuleWords::outcome((string) $rule->kind, (array) ($version->outcome ?? [])),
            'trust' => $trust[(int) $version->id] ?? null,
        ];
    }
}
