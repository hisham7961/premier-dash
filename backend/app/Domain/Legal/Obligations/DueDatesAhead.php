<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * When a duty that comes back will be due the next times, by the rules approved so far.
 *
 * Nothing is written down. Each date is worked out under the version that will be the law by then,
 * as far as anybody has approved one, and moved off a day off where that version says so. Where no
 * version reaches that far the line says why, and no date is carried over from the one before.
 */
final readonly class DueDatesAhead
{
    public const HOW_MANY = 3;

    public function __construct(private DeadlineResolver $deadlines) {}

    /**
     * @return list<array{period_key: string, due_on: ?string, moved_from: ?string, because: ?string, rule_version_id: ?int}>
     *                                                                                                                        empty for a duty that does not come back
     */
    public function of(LegalObligation $duty, LegalEntity $entity, int $howMany = self::HOW_MANY): array
    {
        $rule = $duty->loadMissing(['rule', 'jurisdiction'])->rule;

        return match (true) {
            ! $rule instanceof LegalRule || $duty->jurisdiction === null => [],
            // It does not come back while its place is switched off.
            in_array((int) $duty->jurisdiction_id, Jurisdiction::idsSwitchedOff(), true) => [],
            $rule->kind === RuleOutcome::RENEWAL_CYCLE => $this->renewals($duty, $rule, $howMany),
            $rule->kind === RuleOutcome::FILING_REQUIREMENT && $duty->period_end !== null => $this->returns($duty, $entity, $rule, $howMany),
            default => [],
        };
    }

    /** @return list<array{period_key: string, due_on: ?string, moved_from: ?string, because: ?string, rule_version_id: ?int}> */
    private function returns(LegalObligation $duty, LegalEntity $entity, LegalRule $rule, int $howMany): array
    {
        $ends = CarbonImmutable::parse($duty->period_end->toDateString());
        $cycles = new FilingCycles($entity);
        $ahead = [];

        for ($i = 0; $i < $howMany; $i++) {
            $day = $ends->addDay()->startOfDay();
            $version = $this->versionOn($rule, $day);
            $says = is_array($version?->outcome) ? $version->outcome : [];
            [$period] = $cycles->periodOf($rule, $says, (int) $duty->jurisdiction_id, $day);

            if ($period?->end === null) {
                break;
            }

            $ends = CarbonImmutable::parse($period->end->toDateString());
            $ahead[] = self::line($period->key, $this->deadlines->resolve($entity, $duty->jurisdiction, $rule, $says, $period, $ends));
        }

        return $ahead;
    }

    /**
     * The renewals after this one, as if each is renewed for the whole of the rule's own cycle.
     *
     * @return list<array{period_key: string, due_on: ?string, moved_from: ?string, because: ?string, rule_version_id: ?int}>
     */
    private function renewals(LegalObligation $duty, LegalRule $rule, int $howMany): array
    {
        $from = $duty->applicability_reason['event']['on'] ?? null;
        $version = is_string($from) ? $this->versionOn($rule, CarbonImmutable::parse($from)) : null;
        $months = (int) ($version?->outcome['every_months'] ?? 0);
        $ahead = [];

        for ($i = 1; $version !== null && $months > 0 && $i <= $howMany; $i++) {
            $ends = CarbonImmutable::parse($from)->addMonthsNoOverflow($months * $i);
            $then = $this->versionOn($rule, $ends);
            $ahead[] = self::line($ends->toDateString(), $then === null
                ? Deadline::none('no_version_of_the_rule_reaches_that_day')
                : $this->deadlines->ofRenewal($duty->jurisdiction, $rule, $then, $ends));
        }

        return $ahead;
    }

    private function versionOn(LegalRule $rule, CarbonImmutable $day): ?LegalRuleVersion
    {
        $settled = (new RulesInForce)->ofRule($rule, $day->toDateString());

        return $settled['ambiguous'] === [] ? ($settled['governing'][0][1] ?? null) : null;
    }

    /** @return array{period_key: string, due_on: ?string, moved_from: ?string, because: ?string, rule_version_id: ?int} */
    private static function line(string $key, Deadline $deadline): array
    {
        $said = $deadline->columns();

        return [
            'period_key' => $key,
            'due_on' => $said['due_on'],
            'moved_from' => $said['due_moved_from'],
            'because' => $deadline->absent,
            'rule_version_id' => $said['due_rule_version_id'],
        ];
    }
}
