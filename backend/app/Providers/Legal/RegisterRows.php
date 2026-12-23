<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Status\StatusReport;
use App\Domain\Legal\Tower\CasesInScope;
use App\Domain\Legal\Tower\LicencesInScope;
use App\Domain\Legal\Tower\References;
use App\Domain\Legal\Tower\TowerScope;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Statements\StatementLine;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * The registers of the Legal Center as reports: duties, licences, filings, cases and rules.
 *
 * Each row is told by the engine its own page is drawn from and opens that page. A company with
 * nothing on record is named with that said, and so is a place no approved rule covers, because a
 * short list read as a whole one would be taken for good news.
 */
final readonly class RegisterRows implements LegalReports
{
    private const ANSWERED = [self::DUTIES, self::LICENCES, self::FILINGS, self::CASES, self::RULES];

    /** The registers kept by a part of the centre that can be turned off for a company. */
    private const KEPT_BY = [self::FILINGS => CapabilityRegister::FILINGS, self::CASES => 'cases'];

    public function __construct(
        private CompanyContext $companies,
        private StatusReport $status,
        private LicencesInScope $licences,
        private CasesInScope $cases,
        private CapabilityStates $states,
    ) {}

    public function answers(string $report): bool
    {
        return in_array($report, self::ANSWERED, true);
    }

    public function unmet(string $report, string $from, string $to): ?array
    {
        return $this->scope()->everyone->isEmpty()
            ? NoCompanyAnswers::because(['legal_entities' => [['', self::say('no_entity')]]])
            : null;
    }

    /** These are registers as they stand now, so the days asked about narrow nothing. */
    public function rows(string $report, string $from, string $to): array
    {
        $scope = $this->scope();

        if ($report === self::RULES) {
            return $this->rules($scope);
        }

        $licences = $report === self::LICENCES ? $this->licences->everyOne($scope) : [];

        return array_merge(...array_map(function (LegalEntity $entity) use ($report, $scope, $licences): array {
            $part = self::KEPT_BY[$report] ?? null;

            $isOff = $part !== null && ! $this->states->isOn($part, (int) $entity->id);

            if ($isOff && ! $this->states->staysOpen($part)) {
                return [self::remark($entity, self::saidOf($part, 'not_turned_on'))];
            }

            $rows = match ($report) {
                self::DUTIES => $this->duties($entity),
                self::LICENCES => self::of($licences, $entity, self::licence(...)),
                self::CASES => self::of($this->cases->everyOpen($scope), $entity, self::matter(...)),
                self::FILINGS => $this->filings($entity),
            };

            return [
                // Turned off, and what was recorded in it is listed all the same.
                ...($isOff ? [self::remark($entity, self::saidOf($part, 'takes_nothing_new'))] : []),
                ...($rows === [] ? [self::remark($entity, self::say('nothing.'.$report))] : $rows),
                ...($report === self::DUTIES ? $this->placesWithoutRules($scope, $entity) : []),
            ];
        }, $scope->everyone->sortBy(static fn (LegalEntity $entity): string => (string) $entity->name)->values()->all()));
    }

    public function about(string $report, string $from, string $to, bool $arabic): array
    {
        $everyone = $this->scope()->everyone;
        $names = $everyone->map(static fn (LegalEntity $entity): string => $entity->displayName($arabic ? 'ar' : 'en'))->values()->all();
        $restsOnRules = in_array($report, [self::DUTIES, self::RULES], true);
        // The licences say whether a paper is on file, and one that may not be opened is not said to be.
        $papers = $report === self::LICENCES && $this->companies->user()?->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED) === true;

        return [
            'entity' => $names === [] ? null : implode($arabic ? '، ' : ', ', $names),
            'rules' => $restsOnRules ? PackVersions::named(PackVersions::behind(array_keys($this->restOn($this->scope())))) : null,
            'legal_entity_ids' => $everyone->keys()->map(intval(...))->values()->all(),
            'relies_on' => $papers ? [Permissions::LEGAL_VIEW_PRIVILEGED] : [],
            'tax_numbers_of' => $report === self::LICENCES ? $this->taxNumbersOf() : [],
        ];
    }

    /** @return list<int> the legal entities a tax registration of which is in the file as it is */
    private function taxNumbersOf(): array
    {
        $open = array_filter($this->licences->everyOne($this->scope()), static fn (array $row): bool => ($row['is_tax'] ?? false) && $row['withheld_because'] === null);

        return array_values(array_unique(array_map(static fn (array $row): int => (int) $row['company']['id'], $open)));
    }

    private function scope(): TowerScope
    {
        return TowerScope::read(CarbonImmutable::now(), $this->companies->user(), false);
    }

    /** @return list<array<string, mixed>> */
    private function duties(LegalEntity $entity): array
    {
        return array_map(static fn (array $duty): array => [
            ...self::whose($entity),
            ...self::both('place', self::placeNamed($duty['jurisdiction'])),
            ...self::both('duty', $duty['title']),
            ...self::both('period', $duty['period_key'] === ObligationPeriod::ONCE ? self::say('once') : ['en' => $duty['period_key'], 'ar' => $duty['period_key']]),
            'due' => $duty['due_on'],
            ...self::both('status', $duty['label']),
            ...self::both('because', $duty['because']),
            ...self::both('proof', $duty['rests_on'] === null ? self::say('no_proof') : $duty['rests_on']['standing']),
            'proof_on' => $duty['rests_on']['occurred_on'] ?? null,
            ...self::both('rule', $duty['rule_version'] === null ? $duty['rule_approval_state'] : self::say('version', [
                'version' => $duty['rule_version']['version_label'],
            ])),
            'source' => self::opens(LegalObligation::class, $duty['id'], $entity),
        ], $this->status->everyDuty($entity));
    }

    /** @param  array<string, mixed>  $licence @return array<string, mixed> */
    private static function licence(array $licence, LegalEntity $entity): array
    {
        $paper = $licence['evidence'];

        return [
            ...self::both('place', self::placeNamed($licence['place'])),
            'licence' => $licence['label'],
            'licence_ar' => $licence['label_ar'],
            'number' => $licence['number'],
            ...self::both('authority', ['en' => $licence['authority']['name'] ?? null, 'ar' => $licence['authority']['name_ar'] ?? null]),
            'ends' => $licence['expires_on'],
            ...self::both('state', self::say('licence.'.$licence['state'], ['days' => LicenceRenewals::AHEAD_DAYS])),
            ...self::both('paper', $paper['state'] === References::WITHHELD ? ['en' => $paper['note'], 'ar' => $paper['note_ar']] : self::say('paper.'.$paper['state'])),
            ...self::both('note', $licence['withheld_because'] ?? ['en' => null, 'ar' => null]),
            'source' => ['type' => 'page', 'page' => $paper['link'] ?? $licence['link']],
        ];
    }

    /** @param  array<string, mixed>  $case @return array<string, mixed> */
    private static function matter(array $case, LegalEntity $entity): array
    {
        return [
            ...self::both('place', self::placeNamed($case['place'])),
            ...self::both('case', self::say('case.type.'.$case['type'])),
            ...self::both('forum', self::say('case.forum.'.$case['forum'])),
            ...self::both('stage', self::say('case.stage.'.$case['stage'])),
            'next' => $case['next_on'],
            ...self::both('next_is', self::say('case.next.'.match (true) {
                $case['next_is'] === null => 'none',
                $case['is_late'] => 'late',
                default => $case['next_is'],
            })),
            'source' => ['type' => 'page', 'page' => $case['link']],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function filings(LegalEntity $entity): array
    {
        return LegalFiling::query()->where('legal_entity_id', $entity->id)->soonestFirst()
            ->with(['company', 'jurisdiction', 'authority', 'form', 'obligation.rule', 'submissions'])
            ->get()
            ->map(static function (LegalFiling $filing) use ($entity): array {
                $handedIn = $filing->submissions->first();

                return [
                    ...self::whose($entity),
                    ...self::both('books', ['en' => $filing->whose()->displayName(), 'ar' => $filing->whose()->displayName('ar')]),
                    ...self::both('place', self::placeNamed(TowerScope::placed($filing->jurisdiction))),
                    ...self::both('authority', ['en' => $filing->authority?->name, 'ar' => $filing->authority?->name_ar]),
                    ...self::both('filing', $filing->obligation?->called() ?? self::say('filing')),
                    'from' => $filing->period_from?->toDateString(),
                    'to' => $filing->period_to?->toDateString(),
                    'due' => $filing->still_due_on === null ? null : substr((string) $filing->still_due_on, 0, 10),
                    ...self::both('state', LegalFiling::describe((string) $filing->status)),
                    'handed_in' => $handedIn?->submitted_at?->toDateString(),
                    'submission_reference' => $handedIn?->submission_reference,
                    'source' => self::opens(LegalFiling::class, (int) $filing->id, $entity),
                ];
            })->values()->all();
    }

    /**
     * Every rule version a duty of these companies rests on. A rule is the same rule for all of them,
     * so it is one row with how many duties stand on it.
     *
     * @return list<array<string, mixed>>
     */
    private function rules(TowerScope $scope): array
    {
        $duties = $this->restOn($scope);

        $rows = LegalRuleVersion::query()->whereKey(array_keys($duties))
            ->with(['rule.pack.jurisdiction', 'packVersion'])->orderBy('legal_rule_id')->orderBy('id')->get()
            ->map(static fn (LegalRuleVersion $version): array => [
                ...self::both('place', self::placeNamed(TowerScope::placed($version->rule?->pack?->jurisdiction))),
                ...self::both('rule', ['en' => $version->rule?->titleIn('en'), 'ar' => $version->rule?->titleIn('ar')]),
                'pack' => $version->rule?->pack?->code,
                'version' => $version->version_label,
                ...self::both('state', self::words('legal_rules.status.'.$version->status)),
                'from' => $version->effective_from?->toDateString(),
                'to' => $version->effective_to?->toDateString(),
                'duties' => $duties[(int) $version->id],
                'source' => ['type' => 'page', 'page' => RecordPage::about($version)],
            ])->values()->all();

        return $rows === [] ? [[...self::both('note', self::say('nothing.'.self::RULES)), 'level' => StatementLine::MEMO]] : $rows;
    }

    /** @return array<int, int> how many open duties rest on each rule version, by its id */
    private function restOn(TowerScope $scope): array
    {
        return LegalObligation::query()
            ->whereIn('legal_entity_id', $scope->everybodysIds())
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            ->whereNotNull('determined_rule_version_id')
            ->groupBy('determined_rule_version_id')->orderBy('determined_rule_version_id')
            ->selectRaw('determined_rule_version_id, count(*) as duties')
            ->pluck('duties', 'determined_rule_version_id')
            ->mapWithKeys(static fn ($duties, $version): array => [(int) $version => (int) $duties])
            ->all();
    }

    /** @return list<array<string, mixed>> what is owed there is not known, which an empty list would not say */
    private function placesWithoutRules(TowerScope $scope, LegalEntity $entity): array
    {
        $without = array_filter(
            EntityJurisdictions::on($entity, $scope->dayOf($entity)),
            static fn (Jurisdiction $place): bool => ! $place->hasCoverage(),
        );

        if ($without === []) {
            return [];
        }

        $named = static fn (string $in, string $between): string => implode($between, array_map(
            static fn (Jurisdiction $place): string => $place->displayName($in), $without,
        ));

        return [self::remark($entity, [
            'en' => (string) __('legal_registers.no_rules', ['places' => $named('en', ', ')], 'en'),
            'ar' => (string) __('legal_registers.no_rules', ['places' => $named('ar', '، ')], 'ar'),
        ])];
    }

    /**
     * One company's rows among those of all of them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>, LegalEntity): array<string, mixed>  $as
     * @return list<array<string, mixed>>
     */
    private static function of(array $rows, LegalEntity $entity, callable $as): array
    {
        return array_values(array_map(
            static fn (array $row): array => [...self::whose($entity), ...$as($row, $entity)],
            array_filter($rows, static fn (array $row): bool => $row['company']['id'] === (int) $entity->id),
        ));
    }

    /** @param class-string $kind @return array{type: string, page: string} */
    private static function opens(string $kind, int $id, LegalEntity $entity): array
    {
        return ['type' => 'page', 'page' => (string) RecordPage::of(RecordPage::PAGES[$kind].$id, (int) $entity->id)];
    }

    /** @return array<string, string> */
    private static function whose(LegalEntity $entity): array
    {
        return self::both('entity', ['en' => $entity->displayName('en'), 'ar' => $entity->displayName('ar')]);
    }

    /** @param  array{en: string, ar: string}  $said @return array<string, mixed> */
    private static function remark(LegalEntity $entity, array $said): array
    {
        return [...self::whose($entity), ...self::both('note', $said), 'level' => StatementLine::MEMO];
    }

    /** That it is off, so that a list nobody looked for is not taken for one with nothing on it. @return array{en: string, ar: string} */
    private static function saidOf(string $part, string $what): array
    {
        $called = self::words('legal_modules.name.'.$part);

        return [
            'en' => (string) __('legal_modules.'.$what, ['part' => $called['en']], 'en'),
            'ar' => (string) __('legal_modules.'.$what, ['part' => $called['ar']], 'ar'),
        ];
    }

    /** @param  array<string, mixed>|null  $place @return array{en: ?string, ar: ?string} */
    private static function placeNamed(?array $place): array
    {
        return ['en' => $place['name'] ?? null, 'ar' => $place['name_ar'] ?? null];
    }

    /** @param  array<string, mixed>  $said @return array<string, ?string> */
    private static function both(string $column, array $said): array
    {
        return [$column => $said['en'], $column.'_ar' => $said['ar']];
    }

    /** @param  array<string, string|int>  $with @return array{en: string, ar: string} */
    private static function say(string $what, array $with = []): array
    {
        return self::words('legal_registers.'.$what, $with);
    }

    /** @param  array<string, string|int>  $with @return array{en: string, ar: string} */
    private static function words(string $key, array $with = []): array
    {
        return ['en' => (string) __($key, $with, 'en'), 'ar' => (string) __($key, $with, 'ar')];
    }
}
