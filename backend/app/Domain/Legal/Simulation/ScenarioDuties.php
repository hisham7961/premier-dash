<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Closure;

/**
 * What the approved rules of one place would ask of one supposed situation.
 *
 * Registrations, licences, returns, records to keep: every governing rule of those kinds is put to
 * the situation, and each answers yes, no or not settled. The ones that answer no are kept, because
 * "this was asked and does not apply" is what tells an owner that the list is short for a reason and
 * not for want of looking.
 */
final class ScenarioDuties
{
    /** Rule kinds that state something a business must hold, do or keep. */
    public const KINDS = [
        RuleOutcome::APPLICABILITY,
        RuleOutcome::REGISTRATION_THRESHOLD,
        RuleOutcome::FILING_REQUIREMENT,
        RuleOutcome::RECORD_KEEPING,
    ];

    private const GRAVITY = [
        ScenarioEntries::REGISTRATION => RiskVocabulary::HIGH,
        ScenarioEntries::LICENCE => RiskVocabulary::HIGH,
        ScenarioEntries::PERMANENT_ESTABLISHMENT => RiskVocabulary::HIGH,
        ScenarioEntries::RECORD_KEEPING => RiskVocabulary::LOW,
    ];

    public function __construct(
        private readonly ScenarioThresholds $thresholds = new ScenarioThresholds,
        private readonly ScenarioPenalties $penalties = new ScenarioPenalties,
    ) {}

    /**
     * @param  string|(Closure(RuleReading): (string|Metric|null))|null  $turnover  the supposed figure, or how to find it for the window a limit is measured over
     * @param  list<string>|null  $topics  only packs about these, or every pack
     * @param  bool  $asks  whether a rule nobody can settle should become a question to the author
     * @param  (Closure(LegalRuleVersion): bool)|null  $about  the rules this question is about, where it is not every one
     * @return array{asked: list<array<string, mixed>>, entries: list<array<string, mixed>>, ruled_out: list<array<string, mixed>>, readings: list<RuleReading>}
     */
    public function at(
        ScenarioRun $run,
        int $place,
        Supposition $supposition,
        ?LegalEntity $entity = null,
        ?string $side = null,
        string|Closure|null $turnover = null,
        ?string $currency = null,
        ?array $topics = null,
        bool $asks = true,
        ?Closure $about = null,
    ): array {
        // A rule about another subject is not read at all. Read and set aside, it would still ask the
        // author its question and hold the plan to its version.
        $within = $topics === null ? $about : static fn (LegalRuleVersion $version): bool => in_array(RuleReading::topicOf($version), $topics, true)
            && ($about === null || $about($version));

        $readings = $run->read($place, self::KINDS, $supposition, $entity, $asks, $within);

        $asked = array_map(
            fn (RuleReading $r): array => $r->kind() === RuleOutcome::REGISTRATION_THRESHOLD
                ? $this->thresholds->stand($run, $r, $turnover instanceof Closure ? $turnover($r) : $turnover, $currency, $entity, $side)
                : ScenarioEntries::duty($r, $side),
            $readings,
        );

        // Two answers of "no" stay on the list. How much room is left below a limit is what an owner
        // came for, and whether a taxable presence would arise is never left to be inferred.
        $applies = static fn (array $entry): bool => $entry['applies'] !== RuleEvaluator::NO
            || $entry['kind'] === RuleOutcome::REGISTRATION_THRESHOLD
            || $entry['category'] === ScenarioEntries::PERMANENT_ESTABLISHMENT;

        return [
            'asked' => $asked,
            'entries' => array_values(array_filter($asked, $applies)),
            'ruled_out' => array_values(array_filter($asked, static fn (array $e): bool => ! $applies($e))),
            'readings' => $readings,
        ];
    }

    /**
     * A line for each subject the question turns on that no approved rule here speaks to.
     *
     * @param  list<RuleReading>  $readings
     * @param  array<string, string>  $topics  topic => the category its absence is listed under
     * @return list<array<string, mixed>>
     */
    public function silences(ScenarioRun $run, int $place, array $readings, array $topics): array
    {
        $heard = array_unique(array_map(static fn (RuleReading $r): string => $r->topic(), $readings));
        $silent = [];

        foreach ($topics as $topic => $category) {
            if (! in_array($topic, $heard, true)) {
                $silent[] = ScenarioEntries::uncovered($place, $topic, $category);
            }
        }

        return $silent;
    }

    /**
     * Whether being there would create a taxable presence, always answered one way or another.
     *
     * The question that is asked least and costs most, so it is never left to be noticed by its
     * absence: a rule answers it, or the line says no rule does.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    public function presence(ScenarioRun $run, int $place, array $entries): array
    {
        foreach ($entries as $entry) {
            if (($entry['category'] ?? null) === ScenarioEntries::PERMANENT_ESTABLISHMENT) {
                return [];
            }
        }

        return [ScenarioEntries::unknown(
            $place,
            ScenarioEntries::PERMANENT_ESTABLISHMENT,
            'No approved rule here says when activity creates a taxable presence. Whether this would '
                .'create one is unknown, and it is a question for an adviser.',
            'لا توجد هنا قاعدة معتمدة تقول متى ينشئ النشاط وجوداً خاضعاً للضريبة. وهل ينشئه هذا أمرٌ '
                .'غير معروف، ويُسأل عنه مستشار.',
            ScenarioEntries::PERMANENT_ESTABLISHMENT,
        )];
    }

    /**
     * What it could cost to miss the duties that would apply, one line for each subject.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    public function risks(ScenarioRun $run, int $place, Supposition $supposition, array $entries, ?string $side = null): array
    {
        $byTopic = [];

        foreach ($entries as $entry) {
            if (($entry['applies'] ?? null) === RuleEvaluator::YES && ($entry['topic'] ?? '') !== '') {
                $byTopic[$entry['topic']][] = $entry;
            }
        }

        $risks = [];

        foreach ($byTopic as $topic => $duties) {
            $label = ScenarioEntries::topics()[$topic] ?? ['en' => str_replace('_', ' ', $topic), 'ar' => str_replace('_', ' ', $topic)];

            $risks[] = $this->penalties->risk(
                $run,
                $place,
                $supposition,
                $topic,
                [
                    'en' => 'Missing a duty about '.$label['en'],
                    'ar' => 'الإخلال بواجب في باب '.$label['ar'],
                ],
                self::gravestOf($duties),
                $side,
            );
        }

        return $risks;
    }

    /** @param  list<array<string, mixed>>  $duties */
    private static function gravestOf(array $duties): string
    {
        $order = [RiskVocabulary::HIGH, RiskVocabulary::MEDIUM, RiskVocabulary::LOW];
        $found = array_map(
            static fn (array $duty): string => self::GRAVITY[$duty['category'] ?? ''] ?? RiskVocabulary::MEDIUM,
            $duties,
        );

        foreach ($order as $severity) {
            if (in_array($severity, $found, true)) {
                return $severity;
            }
        }

        return RiskVocabulary::MEDIUM;
    }
}
