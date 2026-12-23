<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Obligations\ObligationMerge;
use App\Domain\Legal\Rules\RuleExpression;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalRuleVersion;
use Throwable;

/**
 * Works an old answer out again from what was kept with it, and says whether it comes out the same.
 *
 * Nothing current is read except the text of the rule versions it names, and a version whose text
 * has moved since is reported rather than used. What the rules read is opened here and goes no
 * further: the answer names statuses, reasons and ids.
 */
final class EvaluationReplay
{
    public const SAME = 'same';

    public const DIFFERENT = 'different';

    /** Something it needs is no longer readable, so neither claim can be made. */
    public const CANNOT_TELL = 'cannot_tell';

    /**
     * @return array{verdict: string, status: ?string, because: ?string, applicability: ?string, problems: list<string>}
     */
    public function replay(LegalObligationEvaluation $kept): array
    {
        $basis = is_array($kept->basis) ? $kept->basis : [];

        if (($basis['edition'] ?? null) !== StatusJudgement::EDITION) {
            return self::cannotTell('judged_under_another_edition');
        }

        [$applicability, $problems] = $this->applicability($kept, $basis);

        if ($applicability === null) {
            return self::cannotTell(...$problems);
        }

        $again = StatusJudgement::of(StatusBasis::fromArray($basis, $applicability));

        $same = $again->status === $kept->computed_status
            && $again->because === $kept->status_because
            && $applicability === $kept->applicability
            && $problems === [];

        return [
            'verdict' => $same ? self::SAME : self::DIFFERENT,
            'status' => $again->status,
            'because' => $again->because,
            'applicability' => $applicability,
            'problems' => $problems,
        ];
    }

    /**
     * @param  array<string, mixed>  $basis
     * @return array{0: ?string, 1: list<string>}
     */
    private function applicability(LegalObligationEvaluation $kept, array $basis): array
    {
        /** @var list<array{contribution_id: int, rule_version_id: int, says: ?string, answered: string, reasoned: string, doubt?: string|list<string>, not_asked?: string}> $rules */
        $rules = array_values((array) ($basis['rules'] ?? []));

        if ($rules === []) {
            // Recorded by hand: no rule ran, so there is nothing to run again.
            return [$kept->applicability, []];
        }

        $inputs = ObligationJudge::open($kept->inputs_sealed);

        if ($inputs === null) {
            return [null, ['what_the_rules_read_cannot_be_opened']];
        }

        $lines = [];
        $problems = [];
        $versions = LegalRuleVersion::query()
            ->whereKey(array_column($rules, 'rule_version_id'))
            ->get()
            ->keyBy('id');

        foreach ($rules as $rule) {
            $version = $versions->get($rule['rule_version_id']);

            if (! $version instanceof LegalRuleVersion) {
                return [null, ['a_rule_version_is_no_longer_on_record']];
            }

            if ($version->saying() !== $rule['says']) {
                return [null, ['the_text_of_a_rule_version_changed']];
            }

            $read = $inputs[(string) $rule['contribution_id']] ?? null;

            if (! is_array($read)) {
                return [null, ['what_the_rules_read_cannot_be_opened']];
            }

            try {
                $verdict = $version->evaluate($read);

                foreach (array_filter((array) ($rule['doubt'] ?? []), is_string(...)) as $doubt) {
                    $verdict = $doubt === ObligationEngine::NOTHING_ENDED_IT ? $verdict->keptOpenBecause($doubt) : $verdict->leftOpenBecause($doubt);
                }

                $verdict = isset($rule['not_asked']) ? $verdict->notAskedFor() : $verdict;
            } catch (Throwable) {
                return [null, ['a_rule_version_could_not_be_evaluated']];
            }

            if ($verdict->answer !== $rule['answered']) {
                $problems[] = 'a_rule_answers_differently';
            } elseif (self::reasoning($verdict->toArray()) !== $rule['reasoned']) {
                $problems[] = 'a_rule_gives_another_reason';
            }

            $line = new LegalObligationContribution;
            $line->forceFill(['id' => $rule['contribution_id'], 'applicability' => $verdict->answer]);
            $lines[] = $line;
        }

        [$answer] = ObligationMerge::decide($lines);

        return [($basis['exemptions'] ?? []) === [] ? $answer : 'exempt', array_values(array_unique($problems))];
    }

    /**
     * One digest over how a rule reached its answer, step by step.
     *
     * Only the rule's own reasoning. Why an input was missing is said by whoever gathered it, and
     * nothing is gathered again here.
     *
     * @param  array<string, mixed>  $reason
     */
    public static function reasoning(array $reason): string
    {
        return RuleExpression::digest(array_map(
            static fn (string $part): mixed => $reason[$part] ?? [],
            ['trace' => 'trace', 'missing' => 'missing', 'refused' => 'refused', 'unused' => 'unused'],
        ));
    }

    /** @return array{verdict: string, status: null, because: null, applicability: null, problems: list<string>} */
    private static function cannotTell(string ...$problems): array
    {
        return [
            'verdict' => self::CANNOT_TELL,
            'status' => null,
            'because' => null,
            'applicability' => null,
            'problems' => array_values($problems),
        ];
    }
}
