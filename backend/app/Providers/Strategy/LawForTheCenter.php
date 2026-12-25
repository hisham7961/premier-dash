<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Expansion\AskedFor;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionProfile;
use App\Domain\Legal\Expansion\ExpansionReading;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tower\RestsOn;
use App\Domain\Legal\Workspace\LawReading;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Domain\Support\KeptAnswer;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalSourceVersion;
use App\Models\User;
use App\Providers\Legal\TaxesOwedOnRecord;

/**
 * What the compliance center holds about a company going to a country, or being there.
 *
 * Read from its records and never concluded here: the reviewed research on the place, the approved rules in
 * force there, and how the company stands under them. Nothing on record is told as nothing on record, and a
 * country without an approved pack of rules of its own is one nobody has researched, whatever else is known
 * of it: what the bloc above it has approved is told, and does not stand for the country. What somebody read
 * is told with the day it was read on. No age is set here at which it stops counting.
 */
final readonly class LawForTheCenter implements ReadsTheLaw
{
    /** The part of the compliance center that keeps what is known about places. */
    private const PART = 'expansion';

    /** What a rule asks of whoever does business there, in the order a reader needs it. */
    private const ASKED = [
        RuleOutcome::REGISTRATION_THRESHOLD, RuleOutcome::ENTITY_FORM, RuleOutcome::RENEWAL_CYCLE, RuleOutcome::PRODUCT_REQUIREMENT,
        RuleOutcome::CROSS_BORDER_TREATMENT, RuleOutcome::RATE, RuleOutcome::FILING_REQUIREMENT,
    ];

    private const MOST_RULES = 40;

    public function __construct(
        private EntityClock $clock,
        private CapabilityStates $parts,
        private ExpansionReading $research,
        private LawReading $law,
        private ThresholdPosition $limits,
        private TaxesOwedOnRecord $taxes,
        private BetweenTwoCompanies $dealings,
        private RestsOn $rests,
        /** What a company passed and owes, which one page asks for once for every country it names. */
        private \ArrayObject $owed = new \ArrayObject,
    ) {}

    public function between(LegalEntity $one, LegalEntity $other): LegalStanding
    {
        return $this->dealings->standing($one, $other);
    }

    public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
    {
        $reader = WhoAsks::now();

        if (! app(AuthorityCeiling::class)->opens($reader, Permissions::LEGAL_VIEW)) {
            return new LegalStanding(LegalStanding::NOT_PERMITTED);
        }

        if (! $this->parts->isOn(self::PART, (int) $company->id)) {
            return new LegalStanding(LegalStanding::OFF);
        }

        $on = $this->clock->date($company)->toDateString();
        $place = Jurisdiction::query()->where('country_code', strtoupper($country))->where('level', 'country')->first();

        if ($place === null) {
            return new LegalStanding(LegalStanding::NOT_RESEARCHED, asOf: $on);
        }

        $found = new FoundInTheLaw;
        $this->researched($found, $company, $place, $activity, $reader);
        $current = max(1, (int) config('premier.legal.research_current_days'));

        if ($old = $found->oldestBefore($this->clock->date($company)->subDays($current)->toDateString())) {
            $found->condition(Said::of('strategy_bridges.law.read_long_ago', ['day' => $old, 'days' => (string) $current]), open: true);
        }

        $isCovered = $this->ruled($found, $place, $on);
        $this->ownPosition($found, $company, $place, $reader);

        return $found->standing(match (true) {
            $found->blockers !== [] => LegalStanding::BLOCKED,
            ! $isCovered => LegalStanding::NOT_RESEARCHED,
            $found->isOpen => LegalStanding::PARTLY_KNOWN,
            default => LegalStanding::CLEAR,
        }, $on);
    }

    /** What somebody looked up about the place and somebody else reviewed. */
    private function researched(FoundInTheLaw $found, LegalEntity $company, Jurisdiction $place, ?string $activity, ?User $reader): void
    {
        $held = BusinessScope::readByRules(BusinessScope::activities($company, $this->clock->date($company)));

        if ($activity !== null && ! in_array($activity, $held, true)) {
            $found->condition(Said::of('strategy_bridges.law.activity_not_verified', ['activity' => $activity]), open: true);
        }

        $activities = $activity === null ? $held : [$activity];
        $currency = EntityBooks::currencyFor($company, EntityBooks::verifiedCompanies($company)) ?? strtoupper((string) $place->currency);
        $study = new ExpansionStudy(['reporting_currency' => $currency, 'legal_entity_id' => $company->id]);
        // Of the plan only the activities are known, so only the row about activities is read against it.
        $told = $this->research->study($study, [(int) $place->id], ExpansionProfile::fromArray(['activities' => $activities]), $reader)['places'][0] ?? null;

        if ($told === null || ! $told['anything_approved']) {
            return;
        }

        // What comes back is named in words and not by its key.
        $isAboutActivities = ExpansionDimension::catalogue()[ExpansionDimension::PERMITTED_ACTIVITIES]['en'];
        $sources = [];

        foreach ($told['research'] as $row) {
            $about = ['en' => (string) $row['about'], 'ar' => (string) $row['about_ar']];
            $outcome = $row['about'] === $isAboutActivities && $activities !== [] ? $row['for_this_study']['outcome'] ?? $row['outcome'] : $row['outcome'];
            $with = ['about' => $about, 'text' => self::said($row), 'day' => (string) $row['as_of']];
            $found->restsOn((string) $row['as_of']);
            $sources[] = (int) ($row['legal_source_version_id'] ?? 0);

            match ($outcome) {
                ExpansionDimension::NOT_PERMITTED => $found->blockers[] = Said::of('strategy_bridges.law.not_permitted', $with),
                ExpansionDimension::CAPPED => $row['cap_percent'] === null
                    ? $found->condition(Said::of('strategy_bridges.law.depends', $with), open: true)
                    : $found->condition(Said::of('strategy_bridges.law.capped', [...$with, 'percent' => rtrim(AskedFor::percent((string) $row['cap_percent']), '%')])),
                ExpansionDimension::UNKNOWN => $found->condition(Said::of('strategy_bridges.law.open', ['about' => $about, 'day' => $with['day']]), open: true),
                default => $with['text']['en'] === '' || $outcome === ExpansionDimension::PERMITTED && $row['holds_where'] === []
                    ? null : $found->condition(Said::of('strategy_bridges.law.asked', $with)),
            };

            foreach ($row['potential_risks'] ?? [] as $risk) {
                $text = ['en' => (string) $risk['statement'], 'ar' => (string) $risk['statement_ar']];
                $found->condition(Said::of('strategy_bridges.law.risk', ['text' => $text, 'day' => $with['day']]));
            }

            if ($row['cost'] instanceof Metric) {
                $found->cost(Said::of('strategy_bridges.law.cost', ['about' => $about, 'day' => $with['day']]), $row['cost'], Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);
            }
        }

        // A country taxes a sale under one of these names. With one of them stated, that no rule states the
        // others is still said, and leaves nothing to look up.
        $names = array_column(array_intersect_key(RuleCitation::taxes(), array_flip(TaxType::ON_SALES)), 'en');
        $isStated = array_intersect($names, array_column($told['rules'], 'tax')) !== [];

        foreach ($told['not_on_record'] as $row) {
            $found->condition(Said::of('strategy_bridges.law.missing.'.$row['because'], [
                'about' => ['en' => (string) $row['about'], 'ar' => (string) $row['about_ar']],
            ]), open: ! ($isStated && $row['because'] === 'no_approved_rule_states_it' && in_array($row['about'], $names, true)));
        }

        foreach (LegalSourceVersion::query()->with('source')->whereIn('id', array_filter(array_unique($sources)))->orderBy('id')->get() as $text) {
            $title = (string) ($text->source?->name);
            $found->references[] = new LegalReference(
                'source', (int) $text->legal_source_id, (int) $text->id, $title, (string) ($text->source->name_ar ?? $title), RecordPage::about($text),
            );
        }
    }

    /**
     * The approved rules in force there, with those of what it is part of. False where nobody has approved any
     * of the country itself for the day.
     */
    private function ruled(FoundInTheLaw $found, Jurisdiction $place, string $on): bool
    {
        $read = $this->law->on($place, $on, self::ASKED);

        if (! $read['covered'] && $read['rules'] !== []) {
            $found->condition(Said::of('strategy_bridges.law.only_above', [
                'place' => ['en' => $place->displayName('en'), 'ar' => $place->displayName('ar')],
            ]), open: true);
        }

        $rows = $read['rules'];
        usort($rows, static fn (array $a, array $b): int => array_search($a['rule']->kind, self::ASKED, true) <=> array_search($b['rule']->kind, self::ASKED, true));

        foreach (array_slice($rows, 0, self::MOST_RULES) as $row) {
            $title = ['en' => (string) $row['rule']->title, 'ar' => (string) ($row['rule']->title_ar ?? $row['rule']->title)];
            $found->condition($row['states'] === null
                ? Said::of('strategy_bridges.law.rule', ['title' => $title])
                : Said::of('strategy_bridges.law.rule_states', ['title' => $title, 'states' => ['en' => $row['states']['en'], 'ar' => $row['states']['ar']]]));
            $found->references[] = new LegalReference(
                'rule', (int) $row['rule']->id, (int) $row['version']->id, $title['en'], $title['ar'], RecordPage::about($row['version']),
            );
        }

        if (count($rows) > self::MOST_RULES) {
            $found->condition(Said::of('strategy_bridges.law.more_rules', ['count' => count($rows) - self::MOST_RULES]));
        }

        foreach ($read['ambiguous'] as $clash) {
            $found->condition(Said::of('strategy_bridges.law.two_versions', [
                'title' => ['en' => (string) $clash['title'], 'ar' => (string) $clash['title_ar']],
            ]), open: true);
        }

        return $read['covered'];
    }

    /** How the company stands there today: what is late, which limits it has passed, what tax it owes. */
    private function ownPosition(FoundInTheLaw $found, LegalEntity $company, Jurisdiction $place, ?User $reader): void
    {
        $within = Jurisdiction::query()->where('country_code', $place->country_code)->get(['id', 'name']);
        $places = $within->pluck('id')->map(intval(...))->all();
        $late = LegalObligation::query()->where('legal_entity_id', $company->id)->whereIn('jurisdiction_id', $places)
            ->pastDueAt(now())->count();

        if ($late > 0) {
            $found->condition(Said::of('strategy_bridges.law.late', ['count' => $late]));
        }

        // Whoever may not read the turnover is not told that it passed a limit. Unattended work is not
        // told either: what it keeps would be read by people who may not know it.
        if ($reader?->hasPermission(Permissions::FINANCE_VIEW) !== true || EntityBooks::whyNotReadable(EntityBooks::verifiedCompanies($company)) !== null) {
            return;
        }

        $asked = implode('|', [$company->id, $reader->id, $this->clock->date($company)->toDateString(), app(AuthorityCeiling::class)->mark()]);
        $this->owed[$asked] ??= $this->ownFigures($company, $reader)[0];
        $own = $this->owed[$asked];

        foreach ($own['limits'] as $limit) {
            if (in_array($limit['place'], $places, true)) {
                $found->condition(Said::of('strategy_bridges.law.limit_passed', ['title' => $limit['title']]));
            }
        }

        foreach ($own['owed'] as $tax) {
            if ($within->contains('name', $tax['place'])) {
                $found->cost(Said::of('strategy_bridges.law.tax_owed', [
                    'tax' => $tax['label'], 'from' => $tax['from'], 'to' => $tax['to'],
                ]), Metric::fromKept($tax['outstanding']), Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE);
            }
        }
    }

    /**
     * The limits it has passed and the tax it owes, wherever that is.
     *
     * A year of its sales is walked for them, and every plan, market and opportunity asks. So they are kept for
     * this reader, under their rights and the state of every record and book behind them, until one of those is
     * another.
     *
     * @return array{0: array{limits: list<array{place: int, title: array{en: string, ar: string}}>, owed: list<array{place: string, label: array{en: string, ar: string}, from: string, to: string, outstanding: array<string, mixed>}>}, 1: string}
     */
    private function ownFigures(LegalEntity $company, User $reader): array
    {
        $today = $this->clock->date($company);

        return KeptAnswer::of(
            'law-for-the-center',
            implode('|', [$this->rests->behind(EntityBooks::verifiedCompanies($company), $reader, entityIds: [(int) $company->id]), $company->id, $today->toDateString()]),
            function () use ($company, $reader, $today): array {
                $limits = $owed = [];

                foreach ($this->limits->for($company, $today, maySeeRegistrations: false)['thresholds'] as $limit) {
                    if ($limit['position'] === ThresholdPosition::CROSSED) {
                        $limits[] = ['place' => (int) ($limit['jurisdiction']['id'] ?? 0), 'title' => ['en' => (string) $limit['title'], 'ar' => (string) ($limit['title_ar'] ?? $limit['title'])]];
                    }
                }

                foreach ($this->taxes->of($company, $today->subYear()->toDateString(), $today->toDateString(), $reader) as $tax) {
                    if ($tax['outstanding'] instanceof Metric && $tax['outstanding']->money()?->isPositive() === true) {
                        $owed[] = [
                            'place' => (string) $tax['place'], 'label' => ['en' => (string) $tax['label'], 'ar' => (string) $tax['label_ar']],
                            'from' => (string) $tax['from'], 'to' => (string) $tax['to'], 'outstanding' => $tax['outstanding']->toKept(),
                        ];
                    }
                }

                return ['limits' => $limits, 'owed' => $owed];
            },
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{en: string, ar: string}
     */
    private static function said(array $row): array
    {
        $en = trim((string) ($row['statement'] ?? ''));

        return ['en' => $en, 'ar' => trim((string) ($row['statement_ar'] ?? '')) ?: $en];
    }
}
