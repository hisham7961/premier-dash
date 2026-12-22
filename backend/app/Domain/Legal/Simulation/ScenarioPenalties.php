<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;

/**
 * What it could cost to miss a duty the scenario would bring.
 *
 * Every penalty an approved rule states for the subject is listed by itself, with its own citation.
 * They are never added together: a fixed penalty and a daily one for the same default are usually
 * alternatives, and nothing in a rule says otherwise. Where several are priced in one currency, the
 * lowest and the highest single one bound the answer.
 *
 * A penalty filed under no subject is not put against one. "Late return: 100 a month" beside the
 * risk of trading without a licence would be a price nobody has stated. Those are listed apart, in
 * the rule's own words ({@see ScenarioPenalties::namingNoDuty()}).
 *
 * The words around them are §21's, read and not restated: `assumed` is the weakest claim a penalty
 * can rest on, and nothing here is ever `actual` or `confirmed`, which mean an authority has acted.
 */
final class ScenarioPenalties
{
    /** The heading for penalties whose pack does not say which subject they belong to. */
    private const GENERAL = 'penalties';

    /**
     * The risk of missing one subject's duties, with what approved rules say it could cost.
     *
     * @param  array{en: string, ar: string}  $title
     * @return array<string, mixed>
     */
    public function risk(
        ScenarioRun $run,
        int $jurisdictionId,
        Supposition $supposition,
        string $topic,
        array $title,
        string $severity,
        ?string $side = null,
    ): array {
        $penalties = [];

        foreach ($run->read($jurisdictionId, [RuleOutcome::PENALTY], $supposition, asks: false) as $reading) {
            if (! $reading->verdict->isNo() && $reading->topic() === $topic) {
                $penalties[] = $this->penalty($run, $reading);
            }
        }

        return [
            ...self::shell($title, $severity),
            'jurisdiction_id' => $jurisdictionId,
            'topic' => $topic,
            'side' => $side,
            'potential_penalty' => $run->disclosure->modelled($this->bounds($penalties, $run->asOf())),
            'penalties' => array_map(static function (array $penalty): array {
                unset($penalty['priced']);

                return $penalty;
            }, $penalties),
            'penalty_rules' => array_map(
                static fn (array $p): array => ['rule_key' => $p['rule_key'], 'rule_version_id' => $p['rule_version_id']],
                $penalties,
            ),
        ];
    }

    /**
     * The penalties approved rules of these places state without saying which duty they are for.
     *
     * @param  list<int>  $places
     * @return list<array<string, mixed>>
     */
    public function namingNoDuty(ScenarioRun $run, array $places): array
    {
        $stated = [];

        foreach (array_unique($places) as $place) {
            foreach ($run->read($place, [RuleOutcome::PENALTY], new Supposition, asks: false) as $reading) {
                if (! $reading->verdict->isNo() && $reading->topic() === self::GENERAL) {
                    // One entry for a country's rule, however many of its cities were asked about.
                    $stated[(int) $reading->version->id] ??= [
                        ...ScenarioEntries::cite($reading),
                        'applies' => $reading->answer(),
                        'terms' => PenaltySchedule::read($reading->outcome())[0]?->terms(),
                    ];
                }
            }
        }

        return array_values($stated);
    }

    /**
     * A risk no rule prices, with the reason in place of an amount.
     *
     * @param  array{en: string, ar: string}  $title
     * @return array<string, mixed>
     */
    public static function unpriced(array $title, string $severity, Metric $why, ?int $jurisdictionId = null): array
    {
        return [
            ...self::shell($title, $severity),
            'jurisdiction_id' => $jurisdictionId,
            'topic' => null,
            'side' => null,
            'potential_penalty' => $why,
            'penalties' => [],
            'penalty_rules' => [],
        ];
    }

    /**
     * @param  array{en: string, ar: string}  $title
     * @return array<string, mixed>
     */
    private static function shell(array $title, string $severity): array
    {
        return [
            'title' => $title['en'],
            'title_ar' => $title['ar'],
            'severity' => $severity,
            'severity_note' => 'Set by the kind of duty. No rule grades it.',
            'severity_note_ar' => 'تُحدَّد بحسب نوع الالتزام، ولا قاعدة تصنّفها.',
            'determination' => RiskVocabulary::POSSIBLE,

            // A band here would be this platform guessing whether the owner's own plan will happen.
            'likelihood' => null,
            'likelihood_reason' => 'This scenario supposes a figure rather than measuring one, so '
                .'there is nothing here from which a likelihood could be judged.',
            'likelihood_reason_ar' => 'يفترض هذا السيناريو رقماً ولا يقيسه، فلا شيء هنا يُقدَّر منه '
                .'احتمال.',
            'penalty_basis' => RiskVocabulary::ASSUMED,
            'is_imposed' => false,
            'is_determined' => false,
        ];
    }

    /** @return array<string, mixed> */
    private function penalty(ScenarioRun $run, RuleReading $reading): array
    {
        $outcome = $reading->outcome();
        $unit = isset($outcome['unit']) ? (string) $outcome['unit'] : '';
        $currency = str_starts_with($unit, 'currency:') ? mb_strtoupper(substr($unit, 9)) : null;
        $amount = isset($outcome['amount']) ? (string) $outcome['amount'] : null;
        $priced = $amount !== null && $currency !== null ? Money::of($amount, $currency) : null;
        $meta = ['rule_key' => $reading->key(), 'rule_version_id' => (int) $reading->version->id];

        return [
            ...ScenarioEntries::cite($reading),
            'applies' => $reading->answer(),
            'amount' => $run->disclosure->modelled($priced !== null
                ? SimulatedBasis::estimated($priced, $meta)
                : SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This penalty is a share of an amount this scenario does not state.',
                    'هذه الغرامة حصة من مبلغ لا يذكره هذا السيناريو.',
                    $meta,
                )),
            // The rule's own words, which are public law and withheld from nobody.
            'terms' => PenaltySchedule::read($outcome)[0]?->terms(),
            'priced' => $priced,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $penalties
     */
    private function bounds(array $penalties, string $asOf): Metric
    {
        if ($penalties === []) {
            return SimulatedBasis::noCoverage(
                'No approved rule states a penalty for this in this jurisdiction on '.$asOf.'.',
                'لا توجد قاعدة معتمدة تنصّ على غرامة لهذا في هذه الولاية القضائية في '.$asOf.'.',
            );
        }

        $priced = array_values(array_filter($penalties, static fn (array $p): bool => $p['priced'] instanceof Money));

        if ($priced === []) {
            return SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Approved rules state penalties for this, and none of them as a plain amount.',
                'تنصّ قواعد معتمدة على غرامات لهذا، وليس فيها ما هو مبلغ محدَّد.',
            );
        }

        if (count($priced) === 1) {
            return SimulatedBasis::estimated($priced[0]['priced'], [
                'rule_key' => $priced[0]['rule_key'],
                'rule_version_id' => $priced[0]['rule_version_id'],
                'unpriced' => count($penalties) - 1,
            ]);
        }

        $currencies = array_unique(array_map(static fn (array $p): string => $p['priced']->currency, $priced));

        if (count($currencies) > 1) {
            return SimulatedBasis::unavailable(
                Unavailable::UNITS_DO_NOT_CONVERT,
                'These penalties are stated in different currencies. Each is listed by itself.',
                'هذه الغرامات منصوصة بعملات مختلفة. وكلٌّ منها مذكورة على حدة.',
                ['currencies' => array_values($currencies)],
            );
        }

        usort($priced, static fn (array $a, array $b): int => $a['priced']->compareTo($b['priced']));

        return SimulatedBasis::range($priced[0]['priced'], $priced[count($priced) - 1]['priced'], [
            'alternatives' => count($priced),
            'reading' => 'The lowest and the highest single penalty. They are not added together.',
            'reading_ar' => 'أدنى غرامة منفردة وأعلاها. ولا تُجمع معاً.',
        ]);
    }
}
