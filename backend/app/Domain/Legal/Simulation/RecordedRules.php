<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Rules\RuleName;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * The rules a past run was answered under, whatever has become of them since.
 *
 * The opposite of `GoverningRules`, and only for one purpose. A scenario asked again is answered
 * under the law in force or not at all; a run being reproduced is answered under the versions it
 * recorded, superseded or not, because the question is what that answer rested on.
 */
final class RecordedRules implements RuleSource
{
    /** @var array<int, LegalRuleVersion> */
    private array $held;

    /** @param  array{served?: array<string, array{ids?: list<int>, contested?: list<array<string, mixed>>}>, versions?: list<array<string, mixed>>}  $recorded */
    public function __construct(private readonly array $recorded)
    {
        $ids = array_map(intval(...), array_column($recorded['versions'] ?? [], 'id'));

        foreach ($recorded['served'] ?? [] as $served) {
            $ids = [...$ids, ...array_map(intval(...), $served['ids'] ?? [])];
        }

        $this->held = LegalRuleVersion::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->with(['rule.pack', 'packVersion.pack', 'sourceVersions.source.authority'])
            ->get()
            ->keyBy(static fn (LegalRuleVersion $v): int => (int) $v->id)
            ->all();
    }

    public function governingOn(int $jurisdictionId, string $date, array $kinds): array
    {
        $served = $this->recorded['served'][$jurisdictionId.'@'.$date] ?? [];
        $governing = [];

        foreach ($served['ids'] ?? [] as $id) {
            $version = $this->held[(int) $id] ?? null;
            $rule = $version?->rule;

            if ($rule instanceof LegalRule && in_array((string) $rule->kind, $kinds, true)) {
                $governing[] = [$rule, $version];
            }
        }

        return ['governing' => $governing, 'ambiguous' => $served['contested'] ?? []];
    }

    /**
     * Versions that are gone, or that no longer say what they said when the run was made.
     *
     * @return list<array{code: string, en: string, ar: string}>
     */
    public function problems(): array
    {
        $problems = [];

        foreach ($this->recorded['versions'] ?? [] as $kept) {
            $version = $this->held[(int) $kept['id']] ?? null;
            [$name, $nameAr] = RuleName::of($version?->rule ?? $kept, $kept['version_label']);

            if ($version === null) {
                $problems[] = [
                    'code' => 'a_recorded_rule_version_is_gone',
                    'en' => 'This run was answered under '.$name.', which this platform no longer holds.',
                    'ar' => 'أُجيب هذا التشغيل بموجب '.$nameAr.' ولم تعد المنصّة تحتفظ بها.',
                ];
            } elseif (! hash_equals((string) $kept['digest'], GoverningRules::digestOf($version))) {
                $problems[] = [
                    'code' => 'a_recorded_rule_version_has_changed',
                    'en' => 'This run was answered under '.$name.', and what that version says is no longer what it said then.',
                    'ar' => 'أُجيب هذا التشغيل بموجب '.$nameAr.'، وما تقوله تلك النسخة لم يعد ما كانت تقوله حينها.',
                ];
            }
        }

        return $problems;
    }
}
