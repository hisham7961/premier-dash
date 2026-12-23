<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\HeldSet;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\SetCompleteness;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * The evidence a rule is given when it is asked about a supposition.
 *
 * `Obligations\FactEvidence` answers a rule from what is recorded about an entity. This answers it from what the
 * author supposes, falls back to the record where the scenario is about an entity that exists, and
 * says for each input which of the two it was. Nothing is defaulted: an input nobody supposed, nobody
 * recorded and nobody answered is left out, and `RuleEvaluator` reports it missing — which is what
 * makes the rule undecided rather than satisfied.
 *
 * ## Who may say a list is whole
 *
 * A company nobody has formed does exactly what its author says it does, so the activities supposed
 * for it are all of them. An entity on record is different: `legal_entity_facts` can never say its
 * list is complete, so the supposed members join an open list and a rule asking whether *none* of
 * them is regulated stays undecided. The first claim is the author's to make and the second is not.
 *
 * ## Protected facts are never supposed
 *
 * A rule reading a shareholder or a director reads the record or nothing. An answer to one would put
 * a protected value in a row other readers of a shared scenario can open.
 */
final class SupposedEvidence
{
    /** The author supposed it. */
    public const SUPPOSED = 'supposed';

    /** The author answered it, because a rule asked. */
    public const ANSWERED = 'answered';

    /** It is on record about the entity this scenario names. */
    public const RECORDED = 'recorded';

    private const NEEDS_FINANCE = 'reading_this_figure_needs_permission_to_view_finance';

    /**
     * @param  array<string, bool|int|string|list<string>>  $answers  by the name a rule declares
     */
    public function __construct(
        private readonly Supposition $supposition,
        private readonly CarbonImmutable $asOf,
        private readonly array $answers = [],
        private readonly ?LegalEntity $entity = null,
        private readonly bool $mayReadFigures = false,
        private readonly ?ScenarioRecord $record = null,
    ) {}

    /**
     * What this supposition answers of one rule version's declared inputs.
     *
     * `declared` comes back because one thing in it may change: an input the record would answer and
     * the author answered instead is re-declared as supplied, so that the evaluator treats the claim
     * as the caller's and the trace says so. The stored rule is untouched.
     *
     * @return array{declared: array<string, mixed>, evidence: array<string, mixed>, basis: array<string, string>, gaps: array<string, string>}
     */
    public function for(LegalRuleVersion $version): array
    {
        /** @var array<string, mixed> $declared */
        $declared = is_array($version->inputs) ? $version->inputs : [];
        $evidence = [];
        $basis = [];
        $gaps = [];

        foreach ($declared as $name => $spec) {
            if (! is_string($name) || ! is_array($spec)) {
                continue;
            }

            if ($this->isProtected($spec)) {
                $this->fromTheRecord($version, $name, $spec, $evidence, $basis, $gaps, 'this_question_reads_protected_information');

                continue;
            }

            if (array_key_exists($name, $this->answers)) {
                [$value, $gap] = self::inShape($spec, $this->answers[$name], closed: true);

                if ($gap === null) {
                    $declared[$name] = self::asSupplied($spec);
                    $evidence[$name] = $value;
                    $basis[$name] = self::ANSWERED;

                    continue;
                }
            }

            [$value, $closed] = $this->supposed($version, $name, $spec);

            if ($value === Supposition::NOT_KNOWN && ($spec['source'] ?? null) === RuleInputs::FROM_DERIVED) {
                $gaps[$name] = $this->mayReadFigures ? 'this_figure_cannot_be_worked_out' : self::NEEDS_FINANCE;

                continue;
            }

            if ($value === null) {
                $this->fromTheRecord($version, $name, $spec, $evidence, $basis, $gaps, 'nobody_supposed_it');

                continue;
            }

            [$rendered, $gap] = self::inShape($spec, $value, $closed);

            if ($gap !== null) {
                $gaps[$name] = $gap;

                continue;
            }

            if ($closed && $this->countsOrListsTheRecord($spec)) {
                $declared[$name] = self::asSupplied($spec);
            }

            $evidence[$name] = $rendered;
            $basis[$name] = self::SUPPOSED;
        }

        return ['declared' => $declared, 'evidence' => $evidence, 'basis' => $basis, 'gaps' => $gaps];
    }

    /**
     * What the author supposed that answers this input, and whether it is all of it.
     *
     * @param  array<string, mixed>  $spec
     * @return array{0: mixed, 1: bool}
     */
    private function supposed(LegalRuleVersion $asking, string $name, array $spec): array
    {
        $isASet = RuleInputs::isASetReading((string) ($spec['reads'] ?? RuleInputs::READS_ONE));

        return match ((string) ($spec['source'] ?? '')) {
            RuleInputs::FROM_SUPPLIED => [$this->supposition->named[$name] ?? null, true],
            // What a scenario supposes is sold in all does not say how much of it is of one kind.
            RuleInputs::FROM_DERIVED => [
                PartOfTrade::read($spec) === null ? $this->supposition->figure((string) ($spec['derived_key'] ?? ''), (string) ($spec['period'] ?? '')) : null, true,
            ],
            RuleInputs::FROM_SALE => [$this->supposition->sale[(string) ($spec['sale_key'] ?? '')] ?? null, true],
            RuleInputs::FROM_FACT => $this->supposedFact($asking, (string) ($spec['fact_key'] ?? ''), (string) ($spec['type'] ?? ''), $isASet),
            // The form a scenario is about. What it is registered for and where it keeps a branch is
            // on record or is asked.
            RuleInputs::FROM_ENTITY => [
                ($spec['entity_key'] ?? null) === EntityAttribute::LEGAL_FORM ? ($this->supposition->named[SuppositionName::ENTITY_FORM] ?? null) : null, true,
            ],
            default => [null, false],
        };
    }

    /** @return array{0: mixed, 1: bool} */
    private function supposedFact(LegalRuleVersion $asking, string $key, string $type, bool $isASet): array
    {
        $members = $this->supposition->sets[$key] ?? null;

        if ($type === RuleInputs::INTEGER) {
            return [
                $this->supposition->counts[$key]
                    ?? ($members !== null && $this->entity === null ? count($members) : null),
                $this->entity === null,
            ];
        }

        if (! $isASet) {
            // A rule that reads one activity is asked about the one the author is considering, not
            // about whichever the list happens to start with.
            return [
                $this->supposition->singles[$key] ?? ($members !== null && count($members) === 1 ? $members[0] : null),
                true,
            ];
        }

        if ($members === null) {
            return [null, false];
        }

        if ($this->entity === null) {
            return [$members, true];
        }

        return [array_values(array_unique([...$this->recordedMembers($asking, $key, $type), ...$members])), false];
    }

    /**
     * What is already recorded, to join what is supposed. Empty where the record cannot be read.
     *
     * @return list<string>
     */
    private function recordedMembers(LegalRuleVersion $asking, string $key, string $type): array
    {
        [$recorded] = ($this->record ?? ScenarioRecord::live())->evidence($this->entity, [
            'type' => $type,
            'source' => RuleInputs::FROM_FACT,
            'fact_key' => $key,
            'reads' => RuleInputs::READS_SET,
        ], $this->asOf, $asking);

        return HeldSet::fromEvidence($recorded)?->members ?? [];
    }

    /**
     * Answer one input from the entity's own record, or say why not.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $evidence
     * @param  array<string, string>  $basis
     * @param  array<string, string>  $gaps
     */
    private function fromTheRecord(
        LegalRuleVersion $asking,
        string $name,
        array $spec,
        array &$evidence,
        array &$basis,
        array &$gaps,
        string $withoutAnEntity,
    ): void {
        $source = (string) ($spec['source'] ?? '');

        if ($this->entity === null || ! in_array($source, [RuleInputs::FROM_FACT, RuleInputs::FROM_DERIVED, RuleInputs::FROM_ENTITY], true)) {
            $gaps[$name] = $withoutAnEntity;

            return;
        }

        if ($source === RuleInputs::FROM_DERIVED && ! $this->mayReadFigures) {
            // This business's own turnover, which costs a grant wherever else it appears.
            $gaps[$name] = self::NEEDS_FINANCE;

            return;
        }

        [$found, $gap] = ($this->record ?? ScenarioRecord::live())->evidence($this->entity, $spec, $this->asOf, $asking);

        if ($found !== null || $gap === null) {
            $evidence[$name] = $found;
            $basis[$name] = self::RECORDED;
        }

        if ($gap !== null) {
            $gaps[$name] = $gap;
        }
    }

    /**
     * What a person said, in the shape the rule declared, or why it cannot take that shape.
     *
     * @param  array<string, mixed>  $spec
     * @return array{0: mixed, 1: string|null}
     */
    public static function inShape(array $spec, mixed $value, bool $closed): array
    {
        $type = (string) ($spec['type'] ?? '');
        $reads = (string) ($spec['reads'] ?? RuleInputs::READS_ONE);

        if ($reads === RuleInputs::READS_ORDERED_SET) {
            return [null, 'an_ordered_list_is_not_taken_here'];
        }

        if ($reads === RuleInputs::READS_SET) {
            $members = array_map(
                static fn (mixed $m): string => $type === RuleInputs::COUNTRY_CODE ? mb_strtoupper((string) $m) : (string) $m,
                is_array($value) && array_is_list($value) ? $value : [$value],
            );

            return [(new HeldSet(
                array_values($members),
                $closed ? SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST : SetCompleteness::THE_RECORD_IS_OPEN,
            ))->toEvidence(), null];
        }

        $isAFigure = is_array($value) && array_key_exists('value', $value) && array_key_exists('unit', $value);

        if (is_array($value) && ! $isAFigure) {
            // Several, and the rule reads one. Answering from the first would be an arbitrary pick
            // presented as the situation.
            return count($value) === 1
                ? self::inShape($spec, array_values($value)[0], $closed)
                : [null, 'several_were_supposed_and_the_rule_reads_one'];
        }

        if ($type === RuleInputs::DECIMAL) {
            return [
                $isAFigure ? $value : ['value' => is_bool($value) ? '' : (string) $value, 'unit' => (string) ($spec['unit'] ?? '')],
                null,
            ];
        }

        if ($isAFigure) {
            return [null, 'an_amount_does_not_answer_this_question'];
        }

        return [match ($type) {
            RuleInputs::INTEGER => is_string($value) && ctype_digit($value) ? (int) $value : $value,
            RuleInputs::COUNTRY_CODE => is_string($value) ? mb_strtoupper($value) : $value,
            RuleInputs::STRING => is_int($value) ? (string) $value : $value,
            default => $value,
        }, null];
    }

    /**
     * The same declaration, answered by the caller instead of by the record.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public static function asSupplied(array $spec): array
    {
        unset(
            $spec['fact_key'], $spec['derived_key'], $spec['sale_key'], $spec['record_key'], $spec['entity_key'],
            $spec['registration'], $spec['where'], $spec['country'], $spec['state'], $spec['of'], $spec['category'],
        );

        return [...$spec, 'source' => RuleInputs::FROM_SUPPLIED];
    }

    /**
     * Whether the evaluator would treat this input as a view of a record that may be incomplete.
     *
     * A set of recorded facts, or a count of them. Both are lower bounds when they come from the
     * record, and neither is when the author has said this is all there is.
     *
     * @param  array<string, mixed>  $spec
     */
    private function countsOrListsTheRecord(array $spec): bool
    {
        return RuleInputs::isASetReading((string) ($spec['reads'] ?? RuleInputs::READS_ONE))
            || (($spec['source'] ?? null) === RuleInputs::FROM_FACT && ($spec['type'] ?? null) === RuleInputs::INTEGER);
    }

    /** @param  array<string, mixed>  $spec */
    private function isProtected(array $spec): bool
    {
        $key = $spec['fact_key'] ?? null;

        return is_string($key) && LegalFactKey::isSensitive($key);
    }
}
