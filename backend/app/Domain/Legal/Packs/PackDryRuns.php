<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Rules\RuleExpression;
use App\Models\CountryPackDryRun;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleVersion;
use App\Models\User;

/**
 * Trying a whole pack version out before anybody publishes it.
 *
 * A run says which rules differ from the ones in force and puts every rule to its own declared cases.
 * It puts nothing in force and moves nobody's duty: the only thing it writes is that it was done, by
 * whom, on what, and what came of it.
 *
 * ## When a run stops counting
 *
 * It is a run of one wording. The digest covers everything the version says (its rules, their dates,
 * what they cite and their cases) and which version is in force beside it, because "what differs" is
 * about both. It does not cover where the paperwork stands: approving a rule changes nothing a run
 * found out, and a run that went stale with every approval could never be followed by a publication.
 */
final class PackDryRuns
{
    public function __construct(private RuleCases $cases) {}

    /** @return array{0: ?CountryPackDryRun, 1: list<string>} */
    public function run(CountryPackVersion $version, User $by): array
    {
        if ($version->isReadable()) {
            return [null, ['already_published']];
        }

        $version->loadMissing('pack.jurisdiction');
        $live = self::inForceBeside($version);
        $rules = PackComparison::rulesOf($version);

        if ($rules->isEmpty()) {
            return [null, ['nothing_to_run']];
        }

        $results = [];
        $passed = $failed = $without = 0;

        foreach (PackComparison::between($live, $version) as $row) {
            $rule = $row['version_id'] === null ? null : $rules->get($row['rule_id']);

            if ($rule === null) {
                $results[] = $row + ['cases' => []];

                continue;
            }

            $tried = $this->cases->run($rule, $version->pack->jurisdiction);
            $passed += $tried['passed'];
            $failed += $tried['failed'];
            $without += $tried['cases'] === [] ? 1 : 0;
            $results[] = $row + ['cases' => $tried['cases']];
        }

        /** @var CountryPackDryRun $run */
        $run = CountryPackDryRun::query()->create([
            'country_pack_version_id' => $version->id,
            'compared_with_id' => $live?->id,
            'reading_digest' => self::reading($version),
            'verdict' => $failed === 0 ? CountryPackDryRun::PASSED : CountryPackDryRun::FAILED,
            'rules' => $rules->count(),
            'cases_passed' => $passed,
            'cases_failed' => $failed,
            'rules_without_cases' => $without,
            'results' => $results,
            'run_by' => $by->id,
            'ran_at' => now(),
        ]);

        return [$run, []];
    }

    /**
     * Why a version may not be published on the runs it has had, or an empty list.
     *
     * @return list<string>
     */
    public static function problemsWith(CountryPackVersion $version): array
    {
        $last = self::last($version);

        return match (true) {
            $last === null => ['dry_run_missing'],
            ! self::isOf($last, $version) => ['dry_run_is_stale'],
            ! $last->passed() => ['dry_run_failed'],
            default => [],
        };
    }

    public static function last(CountryPackVersion $version): ?CountryPackDryRun
    {
        return CountryPackDryRun::query()
            ->where('country_pack_version_id', $version->id)
            ->orderByDesc('id')
            ->first();
    }

    /** Whether a run is of what the version says now, beside what is in force now. */
    public static function isOf(CountryPackDryRun $run, CountryPackVersion $version): bool
    {
        return hash_equals((string) $run->reading_digest, self::reading($version));
    }

    /** The version a reader is answered from today, which this one would take the place of. */
    /**
     * What came of trying it out, as a client shows it. The rules one by one only where asked for.
     *
     * @return array<string, mixed>|null
     */
    public static function told(?CountryPackDryRun $run, CountryPackVersion $version, bool $whole = false): ?array
    {
        if ($run === null) {
            return null;
        }

        $run->loadMissing(['runner:id,name', 'comparedWith:id,version_label']);

        return [
            'id' => (int) $run->id,
            'verdict' => $run->verdict,
            // Something may have changed since, and then this says nothing about what is written now.
            'is_current' => self::isOf($run, $version),
            'rules' => (int) $run->rules,
            'cases_passed' => (int) $run->cases_passed,
            'cases_failed' => (int) $run->cases_failed,
            'rules_without_cases' => (int) $run->rules_without_cases,
            'compared_with' => $run->comparedWith?->only(['id', 'version_label']),
            'ran_by' => $run->runner?->name,
            'ran_at' => $run->ran_at->toIso8601String(),
            ...($whole ? ['results' => $run->results] : []),
        ];
    }

    public static function inForceBeside(CountryPackVersion $version): ?CountryPackVersion
    {
        return CountryPackVersion::query()
            ->where('country_pack_id', $version->country_pack_id)
            ->where('status', CountryPackVersion::ACTIVE)
            ->whereKeyNot($version->id)
            ->first();
    }

    /** One digest over everything a run looks at. */
    private static function reading(CountryPackVersion $version): string
    {
        $rules = LegalRuleVersion::query()
            ->where('country_pack_version_id', $version->id)
            ->with('citations:id,legal_rule_version_id,legal_source_version_id,article_note')
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalRuleVersion $rule): array => [
                (int) $rule->id,
                $rule->saying(),
                RuleExpression::digest($rule->cases ?? []),
                $rule->effective_from?->toDateString(),
                $rule->effective_to?->toDateString(),
                $rule->citations->sortBy('legal_source_version_id')
                    ->map(static fn ($citation): array => [(int) $citation->legal_source_version_id, $citation->article_note])->values()->all(),
            ])
            ->all();

        return RuleExpression::digest([
            $rules,
            $version->effective_from?->toDateString(),
            $version->effective_to?->toDateString(),
            self::inForceBeside($version)?->id,
        ]);
    }
}
