<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Legal\Derived\LimitPassages;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\Happening;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Worded;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRun;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * What the periods of one audit were compared by, as its reader is shown it.
 *
 * A period of a tax says how the tax of each company in each place stood. A year of duties says how many
 * stood which way, and is opened to be read duty by duty: ten years of monthly returns in one answer would
 * be more than a page can show.
 *
 * A limit that was passed says how much was sold, and so does one that was not. Those lines are for whoever
 * may see the sales, and how a tax on profit came out is for whoever may see the profit. Beside a limit, and
 * beside a tax registration that ended, stands whether the company registered and on which day. Those lines
 * are for whoever may see its tax registrations.
 */
final readonly class WhatWasCompared
{
    /** Said by the register of duties about its evidence, in its own words. */
    private const SAID_OF_EVIDENCE = [
        StatusJudgement::FAILURE_SHOWN, StatusJudgement::AWAITING_REVIEW, StatusJudgement::EVIDENCE_RULE_CHANGED, StatusJudgement::EVIDENCE_FILE_CHANGED,
    ];

    private const OWN_REASONS = [
        DutiesOnRecord::TURNED_DOWN, DutiesOnRecord::ONLY_MARKED, DutiesOnRecord::CLOSED, DutiesOnRecord::PREPARED,
        DutiesOnRecord::OF_OTHER_DAYS, DutiesOnRecord::TAX_WITHOUT_A_RETURN, DutiesOnRecord::NOTHING_FOLLOWED, DutiesOfAYear::NOT_ALL_KNOWN,
    ];

    /** @var list<int> the tax registrations whose end this reader is not told about */
    private array $registrationsKept;

    public function __construct(private LegalAuditRun $run, private bool $showsSales, private bool $showsRegistrations, private bool $showsTaxes)
    {
        $this->registrationsKept = $showsRegistrations || ! $this->isOfDuties() ? [] : LegalEntityRegistration::query()
            ->where('legal_entity_id', $run->legal_entity_id)->whereIn('kind', LegalRegistrationKind::TAXES)
            ->pluck('id')->map(intval(...))->values()->all();
    }

    /**
     * How the lines of one period stand, or null where it was compared by a single figure and has none.
     *
     * @return array{counts: object, gaps: int, taxes: list<array<string, mixed>>|null}|null
     */
    public function inShort(LegalAuditPeriod $period): ?array
    {
        $compared = $period->compared;

        if (! is_array($compared) || (! $this->isOfDuties() && ! $this->showsTaxes)) {
            return null;
        }

        $lines = $this->linesOf($compared);

        return [
            'counts' => self::counted($lines),
            'gaps' => count($compared['gaps'] ?? []),
            'taxes' => $this->isOfDuties() ? null : self::taxes($lines),
        ];
    }

    /**
     * One year duty by duty, under the rule that asked for each, and what the year could not be asked about.
     *
     * @param  Collection<int, LegalAuditFinding>  $findings  those of the run, so that each rule leads to its own
     * @return array{key: string, rules: list<array<string, mixed>>, gaps: list<array<string, mixed>>}
     */
    public function inFull(LegalAuditPeriod $period, Collection $findings): array
    {
        $compared = is_array($period->compared) && $this->isOfDuties() ? $period->compared : [];
        $lines = $this->linesOf($compared);
        $gaps = $compared['gaps'] ?? [];
        $versions = LegalRuleVersion::query()->with('rule')->findMany(array_unique(array_column($lines, 'rule_version_id')))->keyBy('id');
        $rules = LegalRule::query()->findMany(array_filter(array_unique(array_column($gaps, 'rule_id'))))->keyBy('id');
        $places = self::placesOf([...$lines, ...$gaps]);
        $findings = $findings->where('legal_audit_period_id', $period->id);
        $byRule = [];

        foreach ($lines as $line) {
            $byRule[$line['rule_id'].'|'.$line['jurisdiction_id']][] = $line;
        }

        return [
            'key' => (string) $period->period_key,
            'rules' => array_values(array_map(fn (array $those): array => [
                'rule_id' => $those[0]['rule_id'],
                'kind' => $those[0]['kind'],
                'title' => $versions->get($those[0]['rule_version_id'])?->rule?->titleIn('en'),
                'title_ar' => $versions->get($those[0]['rule_version_id'])?->rule?->titleIn('ar'),
                'jurisdiction' => self::place($places->get($those[0]['jurisdiction_id'])),
                'counts' => self::counted($those),
                'finding_ids' => $findings->filter(static fn (LegalAuditFinding $finding): bool => [$finding->evidence[0]['rule_id'] ?? null, $finding->evidence[0]['jurisdiction_id'] ?? null]
                    === [$those[0]['rule_id'], $those[0]['jurisdiction_id']])->map(static fn (LegalAuditFinding $finding): int => (int) $finding->id)->values()->all(),
                'duties' => array_map(fn (array $line): array => $this->duty($line, $versions->get($line['rule_version_id'])), $those),
            ], $byRule)),
            'gaps' => array_values(array_map(static fn (array $gap): array => self::gap($gap, $rules->get($gap['rule_id'] ?? 0), $places->get($gap['jurisdiction_id'] ?? 0)), $gaps)),
        ];
    }

    /** Whether this reader is shown a finding of this period. One made of lines that are kept back tells what they do. */
    public function shows(LegalAuditFinding $finding, ?LegalAuditPeriod $period): bool
    {
        $about = $finding->evidence[0] ?? [];

        return ! array_any($this->keptBack($period), static fn (array $line): bool => [$line['rule_id'], $line['jurisdiction_id']]
            === [$about['rule_id'] ?? null, $about['jurisdiction_id'] ?? null]);
    }

    /** Whether lines of this period are there that this reader is not shown because they may not see the sales. */
    public function keepsLimitsBack(LegalAuditPeriod $period): bool
    {
        return ! $this->showsSales && array_any($this->keptBack($period), self::isALimit(...));
    }

    /** The same for whoever may not see the tax registrations. */
    public function keepsRegistrationsBack(LegalAuditPeriod $period): bool
    {
        return ! $this->showsRegistrations && $this->keptBack($period) !== [];
    }

    /** @return list<array<string, mixed>> */
    private function keptBack(?LegalAuditPeriod $period): array
    {
        return array_values(array_filter($period?->compared['items'] ?? [], $this->isKeptBack(...)));
    }

    /** @param  array<string, mixed>  $line */
    private function isKeptBack(array $line): bool
    {
        $event = $line['event'] ?? null;

        return (self::isALimit($line) && ! ($this->showsSales && $this->showsRegistrations))
            || (($event['code'] ?? null) === DutyEvent::REGISTRATION_ENDING && in_array((int) ($event['record']['id'] ?? 0), $this->registrationsKept, true));
    }

    /** @param  array<string, mixed>  $line */
    private static function isALimit(array $line): bool
    {
        return ($line['kind'] ?? null) === RuleOutcome::REGISTRATION_THRESHOLD;
    }

    private function isOfDuties(): bool
    {
        return $this->run->subject === AuditSubject::DUTIES;
    }

    /**
     * @param  array<string, mixed>  $compared
     * @return list<array<string, mixed>>
     */
    private function linesOf(array $compared): array
    {
        return array_values(array_filter($compared['items'] ?? [], fn (array $line): bool => ! $this->isKeptBack($line)));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return object so that no line at all is still a list of none by name
     */
    private static function counted(array $lines): object
    {
        return (object) array_count_values(array_column($lines, 'stands'));
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function duty(array $line, ?LegalRuleVersion $version): array
    {
        $entity = (int) $this->run->legal_entity_id;
        $undated = $line['due_on'] === null && is_string($line['no_date']) ? explode(':', $line['no_date'], 2)[0] : null;

        return [
            ...array_intersect_key($line, array_flip(['from', 'to', 'happened_on', 'due_on', 'shown_on', 'shown_by', 'stands', 'rule_version_id'])),
            'followed' => is_array($line['event']) ? Happening::said($line['event'], $entity) : null,
            'no_date' => $undated !== null && isset(MissingFacts::NO_DATE[$undated]) ? Worded::of('no_date', $undated) : null,
            'reason' => is_string($line['reason']) ? self::reason($line['reason'], $line['kind']) : null,
            'missing' => $line['missing'] === [] ? [] : MissingFacts::forARule($entity, (array) $version?->inputs, [], $line['missing'], []),
            'link' => $line['duty_id'] === null ? null : RecordPage::of(RecordPage::PAGES[LegalObligation::class].$line['duty_id'], $entity),
        ];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function reason(string $code, string $kind): array
    {
        return match (true) {
            in_array($code, self::SAID_OF_EVIDENCE, true) => StatusJudgement::explain($code),
            in_array($code, self::OWN_REASONS, true) || $kind !== RuleOutcome::REGISTRATION_THRESHOLD => ['code' => $code, ...self::say('reason.'.$code)],
            default => LimitPassages::said($code),
        };
    }

    /**
     * @param  array{why: string, rule_id: int|null, jurisdiction_id: int|null, from: string|null, to: string|null}  $gap
     * @return array<string, mixed>
     */
    private static function gap(array $gap, ?LegalRule $rule, ?Jurisdiction $place): array
    {
        $said = $place === null ? NotWorkedOut::say($gap['why'], $rule) : ['code' => $gap['why'], ...self::say('gap.'.$gap['why'], static fn (string $locale): array => [
            'place' => $place->displayName($locale),
            'days' => $gap['from'] === null || $gap['to'] === null ? '' : PeriodName::between($gap['from'], $gap['to'], $locale, within: true),
        ])];

        return [...$said, 'jurisdiction' => self::place($place), 'from' => $gap['from'], 'to' => $gap['to']];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private static function taxes(array $lines): array
    {
        $places = self::placesOf($lines);
        $companies = Company::query()->findMany(array_filter(array_unique(array_column($lines, 'company_id'))), ['id', 'name'])->keyBy('id');

        return array_map(static fn (array $line): array => [
            ...array_intersect_key($line, array_flip(['tax', 'stands', 'beside', 'reason'])),
            'company' => ($company = $companies->get($line['company_id'] ?? 0)) === null ? null : ['id' => (int) $company->id, 'name' => (string) $company->name],
            'jurisdiction' => self::place($places->get($line['jurisdiction_id'] ?? 0)),
        ], $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $of
     * @return Collection<int, Jurisdiction>
     */
    private static function placesOf(array $of): Collection
    {
        return Jurisdiction::query()->findMany(array_filter(array_unique(array_column($of, 'jurisdiction_id'))))->keyBy('id');
    }

    /** @return array{id: int, code: string, name: string, name_ar: string}|null */
    private static function place(?Jurisdiction $place): ?array
    {
        return $place === null ? null : [
            'id' => (int) $place->id, 'code' => (string) $place->code, 'name' => $place->displayName('en'), 'name_ar' => $place->displayName('ar'),
        ];
    }

    /**
     * @param  (callable(string): array<string, string>)|null  $with
     * @return array{en: string, ar: string}
     */
    private static function say(string $key, ?callable $with = null): array
    {
        return [
            'en' => (string) __('legal_audit.'.$key, $with === null ? [] : $with('en'), 'en'),
            'ar' => (string) __('legal_audit.'.$key, $with === null ? [] : $with('ar'), 'ar'),
        ];
    }
}
