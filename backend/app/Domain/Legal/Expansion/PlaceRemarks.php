<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\ExpansionStudy;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * What follows for the places a study compares: what to find out or to do next, place by place.
 *
 * Every remark is drawn from the comparison its reader was given, so it cannot tell them more than
 * that did. It names what it rests on: what the study asks, what somebody found, the approved rule,
 * the official text behind either, and the facts on the company's own file.
 *
 * None of them says that a place is allowed, safe or better than another. A place without a remark
 * has not been approved of: the comparison only leaves nothing open there that this study asks.
 *
 * What a model proposed about a place is never reasoned from. That it waits to be checked is said.
 */
final class PlaceRemarks
{
    public const HAVE_THE_RULES_REVIEWED = 'have_the_rules_reviewed';

    public const HAVE_THE_TAX_RULES_WRITTEN = 'have_the_tax_rules_written';

    public const HAVE_THE_TAX_RATES_LOOKED_UP = 'have_the_tax_rates_looked_up';

    public const SAY_WHICH_VERSION_HOLDS = 'say_which_version_holds';

    public const ASK_WHO_MAY_OWN_IT = 'ask_who_may_own_it';

    public const ASK_HOW_TO_HOLD_THE_SHARE = 'ask_how_to_hold_the_share';

    public const CONFIRM_THE_LIMIT_IS_FOR_OTHERS = 'confirm_the_limit_is_for_others';

    public const SAY_WHAT_EACH_OWNER_WOULD_HOLD = 'say_what_each_owner_would_hold';

    public const CHOOSE_A_FORM_THAT_FITS = 'choose_a_form_that_fits';

    public const ASK_ABOUT_ANOTHER_FORM = 'ask_about_another_form';

    public const ASK_ABOUT_A_CLOSED_ACTIVITY = 'ask_about_a_closed_activity';

    public const FIND_OUT_WHAT_THE_ACTIVITY_TAKES = 'find_out_what_the_activity_takes';

    public const LOOK_UP_THE_ACTIVITY = 'look_up_the_activity';

    public const FIND_ANOTHER_WAY_TO_RESIDE = 'find_another_way_to_reside';

    public const FIND_OUT_WHAT_RESIDENCE_TAKES = 'find_out_what_residence_takes';

    public const COUNT_ON_AN_AUDIT = 'count_on_an_audit';

    public const NARROW_THE_TURNOVER = 'narrow_the_turnover';

    public const SAY_THE_TURNOVER = 'say_the_turnover';

    public const LOOK_UP_WHAT_IS_MISSING = 'look_up_what_is_missing';

    public const SETTLE_WHAT_WAS_LEFT_OPEN = 'settle_what_was_left_open';

    public const ANSWER_WHAT_THE_TAX_TURNS_ON = 'answer_what_the_tax_turns_on';

    public const ASK_WHETHER_A_RELIEF_HOLDS = 'ask_whether_a_relief_holds';

    public const FIND_OUT_WHAT_THE_MARKETS_ASK = 'find_out_what_the_markets_ask';

    public const RECORD_AN_EXCHANGE_RATE = 'record_an_exchange_rate';

    public const ASK_HOW_A_RISK_IS_AVOIDED = 'ask_how_a_risk_is_avoided';

    public const HAVE_IT_CHECKED = 'have_it_checked';

    /** About several places at once: two answers to two different questions. */
    public const LOOK_UP_UNDER_THE_SAME_CONDITIONS = 'look_up_under_the_same_conditions';

    /** What makes two answers answers to different questions, whichever subject they are about. */
    private const SET_APART_BY = ['zone', 'entity_form'];

    /** @var array<string, mixed> the place being spoken of, as the comparison lists it */
    private array $place = [];

    /** @var array<string, array<string, mixed>> what the comparison says of it, by subject */
    private array $cells = [];

    private ExpansionProfile $profile;

    private string $currency = '';

    /** The day whose rules the comparison read. */
    private string $on = '';

    /** @var array<string, array{en: string, ar: string}> */
    private array $called = [];

    /** @var array<string, Collection<int, LegalEntityFact>> the checked facts on the company's file, by kind */
    private array $onFile = [];

    /** @var array<int, LegalRuleVersion> each rule a remark may rest on, with its texts */
    private array $rules = [];

    public function __construct(private readonly ActivityNames $names = new ActivityNames) {}

    /**
     * @param  array<string, mixed>  $comparison  what {@see ComparisonMatrix::for()} told this reader
     * @return array{rules_as_of: string, places: list<array{id: int, name: string, name_ar: string|null, remarks: list<array<string, mixed>>}>, together: list<array<string, mixed>>}
     */
    public function for(array $comparison, ExpansionStudy $study, ExpansionProfile $profile): array
    {
        $this->profile = $profile;
        $this->currency = (string) $comparison['reporting_currency'];
        $this->on = (string) $comparison['rules_as_of'];
        $this->called = $this->names->of($profile->activities);
        $this->onFile = StudyRecommendations::onFile($study, [LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY]);
        $this->rules = $this->rulesIn($comparison);
        $places = [];

        foreach ($comparison['jurisdictions'] as $place) {
            $this->place = $place;
            $this->cells = array_combine(
                array_column($comparison['dimensions'], 'dimension'),
                array_map(static fn (array $row): array => $row['cells'][(string) $place['id']], $comparison['dimensions']),
            );

            $places[] = [
                'id' => (int) $place['id'],
                'name' => $place['name'],
                'name_ar' => $place['name_ar'],
                'remarks' => $place['contributes'] ? $this->aboutThePlace() : [$this->remark(self::HAVE_THE_RULES_REVIEWED, [], [$this->thePlace()])],
            ];
        }

        return ['rules_as_of' => $this->on, 'places' => $places, 'together' => $this->aboutSeveral($comparison)];
    }

    /**
     * What may stop the plan first, then what is not known, then what being there would bring.
     *
     * @return list<array<string, mixed>>
     */
    private function aboutThePlace(): array
    {
        return [
            ...$this->ownership(),
            ...$this->activities(),
            ...$this->residence(),
            ...$this->notLookedUp(),
            ...$this->leftOpen(),
            ...$this->taxes(),
            ...$this->reliefs(),
            ...$this->audit(),
            ...$this->markets(),
            ...$this->risks(),
            ...$this->costs(),
            ...$this->notSettled(),
            ...$this->unchecked(),
        ];
    }

    // ── Whether the company can be there at all ──

    /** @return list<array<string, mixed>> */
    private function ownership(): array
    {
        $asked = ['intended_ownership_percent', 'owner_nationalities'];
        $cell = $this->found(ExpansionDimension::FOREIGN_OWNERSHIP);
        $limited = in_array($cell['outcome'] ?? null, [ExpansionDimension::NOT_PERMITTED, ExpansionDimension::CAPPED], true);
        $abroad = $this->fromAbroad();

        if ($abroad === []) {
            return $limited
                ? [$this->remark(self::CONFIRM_THE_LIMIT_IS_FOR_OTHERS, [ExpansionDimension::FOREIGN_OWNERSHIP], [...$this->asked(['owner_nationalities']), $this->finding($cell)])]
                : [];
        }

        $byAnswer = [];

        foreach ($this->cells[ExpansionDimension::FOREIGN_OWNERSHIP]['by_form']['forms'] ?? [] as $form) {
            $byAnswer[$form['answer']['code']][] = $form;
        }

        if (count($abroad) < count($this->profile->ownerNationalities)) {
            $rules = $this->ruled($byAnswer[PlaceForms::OWNERS_ARE_MIXED] ?? [], 'rule');

            // Nothing on file limits anybody, so how the shares are split changes nothing here.
            return $limited || $rules !== []
                ? [$this->remark(self::SAY_WHAT_EACH_OWNER_WOULD_HOLD, [ExpansionDimension::FOREIGN_OWNERSHIP], [...$this->asked($asked), ...($limited ? [$this->finding($cell)] : []), ...$rules])]
                : [];
        }

        $about = [ExpansionDimension::FOREIGN_OWNERSHIP];
        $closed = $limited && $cell['outcome'] === ExpansionDimension::NOT_PERMITTED;
        $over = $limited && $cell['for_this_study']['outcome'] === ExpansionDimension::CAPPED;
        $fits = $byAnswer[FormsOfCompany::FITS] ?? [];
        $above = [...$byAnswer[FormsOfCompany::ABOVE_THE_LIMIT] ?? [], ...$byAnswer[FormsOfCompany::WANTS_A_LOCAL_PARTNER] ?? []];
        $forms = [...$fits, ...$above];
        $rests = [...$this->asked($asked), ...$over ? [$this->finding($cell)] : [], ...$this->ruled($forms, 'rule')];
        $with = ['share' => $this->wanted(), ...$over ? ['limit' => AskedFor::percent((string) $cell['cap_percent'])] : []];

        return [
            ...$closed ? [$this->remark(self::ASK_WHO_MAY_OWN_IT, $about, [...$this->asked($asked), $this->finding($cell)])] : [],

            // One remark about the share, the most exact there is: a form the rules let it be held in,
            // else that they name none, else the limit somebody found.
            ...match (true) {
                $fits !== [] && $above !== [] => [$this->remark(self::CHOOSE_A_FORM_THAT_FITS, $about, $rests, [...$with, 'fits' => self::listed($fits, 'name'), 'above' => self::listed($above, 'name')])],
                $fits !== [] && $over => [$this->remark(self::CHOOSE_A_FORM_THAT_FITS, $about, $rests, [...$with, 'fits' => self::listed($fits, 'name'), 'as' => 'beside_a_limit'])],
                $fits === [] && $above !== [] => [$this->remark(self::ASK_ABOUT_ANOTHER_FORM, $about, $rests, [...$with, 'above' => self::listed($above, 'name')])],
                $fits === [] && $over => [$this->remark(self::ASK_HOW_TO_HOLD_THE_SHARE, $about, $rests, $with)],
                default => [],
            },
        ];
    }

    /** @return list<array<string, mixed>> */
    private function activities(): array
    {
        $cell = $this->found(ExpansionDimension::PERMITTED_ACTIVITIES);

        // Answered in general and settled by nobody: that is said with the rest that was left open.
        if (($cell['outcome'] ?? ExpansionDimension::UNKNOWN) === ExpansionDimension::UNKNOWN) {
            return [];
        }

        $mine = $cell['for_this_study'];
        $lookedUp = $mine['basis']['researched_activities'] ?? [];
        $covered = array_values(array_intersect($this->profile->activities, $lookedUp));
        $missing = array_values(array_diff($this->profile->activities, $lookedUp));
        $say = fn (string $key, array $activities, array $with = []): array => $this->remark(
            $key,
            [ExpansionDimension::PERMITTED_ACTIVITIES],
            [...$this->asked(['activities', ...isset($with['share']) ? ['intended_ownership_percent'] : []]), $this->finding($cell), ...$this->carriedOn($activities)],
            ['activities' => ActivityNames::listed(ActivityNames::among($this->called, $activities)), ...$with],
        );

        // The share a licence stops at is the share of foreigners, so it is read against what the
        // owners want to hold only where all of them are.
        $cap = $cell['cap_percent'] === null || $this->fromAbroad() !== $this->profile->ownerNationalities ? null : (string) $cell['cap_percent'];

        return [
            ...$covered !== [] && $cell['outcome'] === ExpansionDimension::NOT_PERMITTED ? [$say(self::ASK_ABOUT_A_CLOSED_ACTIVITY, $covered)] : [],
            ...$covered !== [] && $cell['outcome'] === ExpansionDimension::CAPPED ? [
                $cap === null
                    ? $say(self::FIND_OUT_WHAT_THE_ACTIVITY_TAKES, $covered)
                    : $say(self::FIND_OUT_WHAT_THE_ACTIVITY_TAKES, $covered, [
                        'share' => $this->wanted(), 'limit' => AskedFor::percent($cap),
                        'as' => BigDecimal::of($this->profile->intendedOwnershipPercent)->isGreaterThan($cap) ? 'above' : 'within',
                    ]),
            ] : [],
            ...$missing !== [] ? [$say(self::LOOK_UP_THE_ACTIVITY, $missing)] : [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function residence(): array
    {
        $cell = $this->found(ExpansionDimension::RESIDENCE);

        if (! $this->profile->residenceNeeded || ! in_array($cell['outcome'] ?? null, [ExpansionDimension::NOT_PERMITTED, ExpansionDimension::CAPPED], true)) {
            return [];
        }

        $about = [ExpansionDimension::RESIDENCE];
        $asked = $this->asked(['residence_needed']);

        if ($cell['outcome'] === ExpansionDimension::NOT_PERMITTED) {
            return [$this->remark(self::FIND_ANOTHER_WAY_TO_RESIDE, $about, [...$asked, $this->finding($cell)])];
        }

        // A condition on residence is a share that has to be held, which is a floor and not a ceiling.
        $floor = $cell['cap_percent'] === null ? null : (string) $cell['cap_percent'];

        return [$this->remark(
            self::FIND_OUT_WHAT_RESIDENCE_TAKES,
            $about,
            [...$asked, ...$floor === null ? [] : $this->asked(['intended_ownership_percent']), $this->finding($cell)],
            $floor === null ? [] : [
                'share' => $this->wanted(), 'limit' => AskedFor::percent($floor),
                'as' => BigDecimal::of($this->profile->intendedOwnershipPercent)->isLessThan($floor) ? 'below' : 'reached',
            ],
        )];
    }

    // ── What is not known ──

    /** @return list<array<string, mixed>> */
    private function notLookedUp(): array
    {
        $missing = [];
        $asked = [];

        foreach ($this->askedAbout() as $dimension => $fields) {
            $cell = $this->cells[$dimension];

            if ($cell['statement'] === null && ($cell['by_form']['forms'] ?? []) === []) {
                $missing[] = $cell;
                $asked = [...$asked, ...$fields];
            }
        }

        return $missing === [] ? [] : [$this->remark(
            self::LOOK_UP_WHAT_IS_MISSING,
            array_column($missing, 'dimension'),
            $this->asked($asked),
            ['subjects' => self::listed($missing)],
        )];
    }

    /**
     * The subjects this study asks about, each with the part of the question that asks for it.
     *
     * @return array<string, list<string>>
     */
    private function askedAbout(): array
    {
        $asks = $this->profile;

        return array_filter([
            ExpansionDimension::FOREIGN_OWNERSHIP => $this->fromAbroad() === [] ? [] : ['owner_nationalities', 'intended_ownership_percent'],
            ExpansionDimension::PERMITTED_ACTIVITIES => ['activities'],
            ExpansionDimension::RESIDENCE => $asks->residenceNeeded ? ['residence_needed'] : [],
            ExpansionDimension::FORMATION_COST => ['reporting_currency'],
            ExpansionDimension::OPERATING_AND_RENEWAL_COSTS => ['reporting_currency'],
            ExpansionDimension::AUDIT_REQUIREMENTS => array_keys(array_filter(['turnover_band' => $asks->turnoverBandLow !== null, 'headcount' => $asks->headcount !== null])),
            ExpansionDimension::IMPORT_EXPORT => $asks->targetMarkets === [] ? [] : ['target_markets'],
            ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES => $asks->targetMarkets === [] ? [] : ['target_markets'],
            ExpansionDimension::WAREHOUSES_AND_EMPLOYMENT => array_keys(array_filter([
                'premises_needed' => $asks->premisesNeeded, 'warehousing_needed' => $asks->warehousingNeeded, 'headcount' => ($asks->headcount ?? 0) > 0,
            ])),
        ]);
    }

    /** What somebody looked up without coming to an answer. @return list<array<string, mixed>> */
    private function leftOpen(): array
    {
        $open = array_filter(
            array_intersect_key($this->cells, $this->askedAbout()),
            fn (array $cell): bool => $this->isFound($cell) && ($cell['for_this_study']['outcome'] ?? null) === ExpansionDimension::UNKNOWN
                && match ($cell['dimension']) {
                    // An activity nobody looked up, and a size the study does not state, are remarks of their own.
                    ExpansionDimension::PERMITTED_ACTIVITIES => $cell['outcome'] === ExpansionDimension::UNKNOWN,
                    ExpansionDimension::AUDIT_REQUIREMENTS => ($cell['for_this_study']['basis']['turnover_threshold'] ?? null) === null,
                    default => true,
                },
        );

        return $open === [] ? [] : [$this->remark(
            self::SETTLE_WHAT_WAS_LEFT_OPEN,
            array_keys($open),
            array_map($this->finding(...), array_values($open)),
            ['subjects' => self::listed(array_values($open))],
        )];
    }

    // ── What being there would bring ──

    /** @return list<array<string, mixed>> */
    private function taxes(): array
    {
        $about = [ExpansionDimension::TAXES];

        if (! $this->place['has_rules']) {
            return [$this->remark(self::HAVE_THE_TAX_RULES_WRITTEN, $about, [$this->thePlace()], ['day' => $this->day()])];
        }

        $groups = $this->cells[ExpansionDimension::TAXES]['rules']['groups'];
        $turning = array_values(array_filter($this->linesOf(ExpansionDimension::TAXES), static fn (array $line): bool => $line['depends_on'] !== []));
        $silent = array_values(array_filter($groups, static fn (array $group): bool => $group['state'] === PlaceTaxRules::SILENT));

        return [
            ...$turning === [] ? [] : [$this->remark(
                self::ANSWER_WHAT_THE_TAX_TURNS_ON, $about, [...$this->asked(['activities']), ...$this->ruled($turning)], ['questions' => self::questionsOf($turning)],
            )],

            // A tax no rule speaks of is not a tax that is not charged.
            ...$silent === [] ? [] : [$this->remark(
                self::HAVE_THE_TAX_RATES_LOOKED_UP, $about, [$this->thePlace()],
                ['day' => $this->day(), ...count($silent) === count($groups) ? [] : ['taxes' => self::listed($silent), 'as' => 'some']],
            )],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function reliefs(): array
    {
        $lines = $this->linesOf(ExpansionDimension::RELIEFS);

        return $lines === [] ? [] : [$this->remark(
            self::ASK_WHETHER_A_RELIEF_HOLDS,
            [ExpansionDimension::RELIEFS],
            [...$this->asked(['activities']), ...$this->ruled($lines)],
            ['reliefs' => self::listed($lines, 'title'), ...($questions = self::questionsOf($lines))['en'] === '' ? [] : ['questions' => $questions, 'as' => 'turning']],
        )];
    }

    /** @return list<array<string, mixed>> */
    private function audit(): array
    {
        $cell = $this->found(ExpansionDimension::AUDIT_REQUIREMENTS);
        $mine = $cell['for_this_study'] ?? null;
        $key = match ($mine['outcome'] ?? null) {
            ExpansionDimension::NOT_PERMITTED => self::COUNT_ON_AN_AUDIT,
            ExpansionDimension::CAPPED => self::NARROW_THE_TURNOVER,
            ExpansionDimension::UNKNOWN => ($mine['basis']['turnover_threshold'] ?? null) !== null && $this->profile->turnoverBandLow === null ? self::SAY_THE_TURNOVER : null,
            default => null,
        };

        return $key === null ? [] : [$this->remark($key, [ExpansionDimension::AUDIT_REQUIREMENTS], [...$this->asked(['turnover_band', 'headcount']), $this->finding($cell)])];
    }

    /** @return list<array<string, mixed>> */
    private function markets(): array
    {
        $asking = [];
        $markets = [];

        foreach (MarketRequirements::MARKET_DEPENDENT as $dimension) {
            $cell = $this->found($dimension);

            foreach ($this->profile->targetMarkets === [] ? [] : $cell['for_these_markets']['requirements'] ?? [] as $one) {
                $asking[$dimension] = $cell;
                $markets = [...$markets, ...$one['triggered_by'] ?? $this->profile->targetMarkets];
            }
        }

        if ($asking === []) {
            return [];
        }

        $markets = array_values(array_intersect($this->profile->targetMarkets, $markets));

        return [$this->remark(
            self::FIND_OUT_WHAT_THE_MARKETS_ASK,
            array_keys($asking),
            [...$this->asked(['target_markets']), ...array_map($this->finding(...), array_values($asking)), ...$this->soldInto($markets)],
            ['markets' => AskedFor::countries($markets), 'subjects' => self::listed(array_values($asking))],
        )];
    }

    /** @return list<array<string, mixed>> */
    private function risks(): array
    {
        $cell = $this->found(ExpansionDimension::RISKS);
        $grave = array_values(array_filter(
            $cell['risks'] ?? [],
            static fn (array $one): bool => in_array($one['severity'], [RiskVocabulary::CRITICAL, RiskVocabulary::HIGH], true),
        ));

        return $grave === [] ? [] : [$this->remark(
            self::ASK_HOW_A_RISK_IS_AVOIDED,
            [ExpansionDimension::RISKS],
            [
                // Each as it was read, and where: they come from different pages of different texts.
                ...array_map(fn (array $one): array => [
                    ...$this->finding($cell),
                    'label' => $one['category_label'], 'label_ar' => $one['category_label_ar'],
                    'says' => $one['statement'], 'says_ar' => $one['statement_ar'],
                    'read_in' => $one['source_locator'],
                ], $grave),
                ...$this->ruled(array_filter(array_column($grave, 'penalty'), static fn (?array $rule): bool => ($rule['rule_version_id'] ?? null) !== null)),
            ],
            ['risks' => self::listed($grave, 'category_label')],
        )];
    }

    /** What was quoted in a currency nobody has a rate for, for whoever may see what it costs. @return list<array<string, mixed>> */
    private function costs(): array
    {
        $quoted = [];
        $currencies = [];

        foreach ($this->cells as $dimension => $cell) {
            $these = $this->isFound($cell) ? $this->withoutARate($cell) : [];

            if ($these !== []) {
                $quoted[$dimension] = $cell;
                $currencies = [...$currencies, ...$these];
            }
        }

        return $quoted === [] ? [] : [$this->remark(
            self::RECORD_AN_EXCHANGE_RATE,
            array_keys($quoted),
            [...$this->asked(['reporting_currency']), ...array_map($this->finding(...), array_values($quoted))],
            [
                'subjects' => self::listed(array_values($quoted)),
                'currencies' => ActivityNames::listed(array_map(static fn (string $code): array => ['en' => $code, 'ar' => $code], array_values(array_unique($currencies)))),
                'to' => $this->currency,
            ],
        )];
    }

    // ── What to make sure of before any of it is acted on ──

    /** @return list<array<string, mixed>> */
    private function notSettled(): array
    {
        $rules = [
            ...$this->contested(ExpansionDimension::TAXES),
            ...$this->contested(ExpansionDimension::RELIEFS),
            ...$this->cells[ExpansionDimension::FOREIGN_OWNERSHIP]['by_form']['unsettled'] ?? [],
        ];

        return $rules === [] ? [] : [$this->remark(
            self::SAY_WHICH_VERSION_HOLDS,
            [],
            [$this->thePlace(), ...$this->ruledBy(array_merge(...array_map(static fn (array $rule): array => $rule['rule_version_ids'] ?? [], $rules)))],
            ['rules' => self::listed($rules, 'title'), 'day' => $this->day()],
        )];
    }

    /** @return list<array<string, mixed>> */
    private function unchecked(): array
    {
        $unsure = array_values(array_filter(
            $this->cells,
            static fn (array $cell): bool => $cell['statement'] !== null && ($cell['needs_expert_verification'] || ! $cell['authoritative']),
        ));

        return $unsure === [] ? [] : [$this->remark(
            self::HAVE_IT_CHECKED,
            array_column($unsure, 'dimension'),
            array_map($this->finding(...), $unsure),
            ['subjects' => self::listed($unsure)],
        )];
    }

    /**
     * The subjects whose answers hold in different parts of a country or for different kinds of company.
     *
     * @param  array<string, mixed>  $comparison
     * @return list<array<string, mixed>>
     */
    private function aboutSeveral(array $comparison): array
    {
        $places = array_column(array_filter($comparison['jurisdictions'], static fn (array $place): bool => $place['contributes']), null, 'id');
        $apart = [];
        $where = [];
        $findings = [];

        foreach ($comparison['dimensions'] as $row) {
            $found = array_filter(array_intersect_key($row['cells'], $places), $this->isFound(...));
            $under = array_map(static fn (array $cell): array => array_intersect_key($cell['applicability'], array_flip(self::SET_APART_BY)), $found);

            if (count(array_unique($under, SORT_REGULAR)) < 2) {
                continue;
            }

            $apart[] = reset($found);

            foreach ($found as $id => $cell) {
                $where[$id] = $places[$id];
                $findings[] = $this->finding($cell, $places[$id]);
            }
        }

        // In the order the places were written, whichever subject they were met under first.
        $where = array_values(array_intersect_key($places, $where));

        return $apart === [] ? [] : [self::said(
            self::LOOK_UP_UNDER_THE_SAME_CONDITIONS,
            array_column($apart, 'dimension'),
            $findings,
            ['subjects' => self::listed($apart), 'places' => self::listed($where, 'name')],
        )];
    }

    // ── What a remark rests on ──

    /**
     * One subject as somebody found it, or null where nobody has, or only a model has.
     *
     * @return array<string, mixed>|null
     */
    private function found(string $dimension): ?array
    {
        return $this->isFound($this->cells[$dimension]) ? $this->cells[$dimension] : null;
    }

    /** @param  array<string, mixed>  $cell */
    private function isFound(array $cell): bool
    {
        return $cell['statement'] !== null && $cell['provenance'] !== LegalFactKey::AI_PROPOSED;
    }

    /**
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    private function asked(array $fields): array
    {
        return AskedFor::in($this->profile, $fields, $this->currency, $this->called);
    }

    /**
     * What somebody found, the day they read it and where, and the official text where it was read in one.
     *
     * @param  array<string, mixed>  $cell
     * @param  array<string, mixed>|null  $place  where the remark is about more than one
     * @return array<string, mixed>
     */
    private function finding(array $cell, ?array $place = null): array
    {
        return [
            'kind' => 'finding',
            'jurisdiction_id' => (int) ($place ?? $this->place)['id'],
            'place' => $place === null ? null : $place['name'],
            'place_ar' => $place === null ? null : $place['name_ar'],
            'dimension' => $cell['dimension'],
            'label' => $cell['label'],
            'label_ar' => $cell['label_ar'],
            'says' => $cell['statement'],
            'says_ar' => $cell['statement_ar'],
            'read_on' => $cell['as_of'],
            'read_in' => $cell['source_locator'],
            'provenance' => $cell['provenance'],
            'is_checked' => ! $cell['needs_expert_verification'],
            'source' => $cell['source'],
        ];
    }

    /**
     * The approved rules behind some published lines.
     *
     * @param  array<array-key, array<string, mixed>>  $lines
     * @param  string|null  $under  the key a line keeps its citation under, where it is not the line itself
     * @return list<array<string, mixed>>
     */
    private function ruled(array $lines, ?string $under = null): array
    {
        return $this->ruledBy(array_column($under === null ? $lines : array_column($lines, $under), 'rule_version_id'));
    }

    /**
     * @param  list<int>  $versions
     * @return list<array<string, mixed>>
     */
    private function ruledBy(array $versions): array
    {
        return array_values(array_map(static fn (LegalRuleVersion $version): array => [
            'kind' => 'rule',
            'rule_version_id' => (int) $version->id,
            'title' => (string) $version->rule?->title,
            'title_ar' => (string) $version->rule?->title_ar,
            'version' => (string) $version->version_label,
            'effective_from' => $version->effective_from?->toDateString(),
            'texts' => RuleCitation::texts($version),
        ], array_intersect_key($this->rules, array_flip($versions))));
    }

    /** What is on file about the place itself, where that is what a remark is about. @return array<string, mixed> */
    private function thePlace(): array
    {
        return [
            'kind' => 'place',
            'jurisdiction_id' => (int) $this->place['id'],
            'name' => $this->place['name'],
            'name_ar' => $this->place['name_ar'],
            'is_covered' => $this->place['contributes'],
        ];
    }

    /**
     * That the company does this today, where somebody checked it against its licence.
     *
     * @param  list<string>  $activities
     * @return list<array<string, mixed>>
     */
    private function carriedOn(array $activities): array
    {
        return $this->factsWhere([LegalFactKey::ACTUAL_ACTIVITY], static fn (array $value): bool => in_array($value['code'] ?? null, $activities, true));
    }

    /**
     * That the company sells there today, where somebody checked it.
     *
     * @param  list<string>  $markets
     * @return list<array<string, mixed>>
     */
    private function soldInto(array $markets): array
    {
        return $this->factsWhere(
            [LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY],
            static fn (array $value): bool => Places::within(mb_strtoupper((string) ($value['country'] ?? '')), $markets) === true,
        );
    }

    /**
     * @param  list<string>  $kinds
     * @param  callable(array<string, mixed>): bool  $holds
     * @return list<array<string, mixed>>
     */
    private function factsWhere(array $kinds, callable $holds): array
    {
        $cited = [];

        foreach ($kinds as $kind) {
            foreach ($this->onFile[$kind] ?? [] as $fact) {
                if ($holds((array) $fact->value)) {
                    $cited[] = ['kind' => 'fact', ...StudyRecommendations::cite($fact)];
                }
            }
        }

        return $cited;
    }

    // ── Reading the comparison ──

    /** @return list<string> the owners' countries but for the place's own */
    private function fromAbroad(): array
    {
        $here = mb_strtoupper((string) $this->place['country_code']);

        return array_values(array_filter($this->profile->ownerNationalities, static fn (string $code): bool => $code !== $here));
    }

    /** @return list<array<string, mixed>> what the approved rules state on one of the two subjects read from them */
    private function linesOf(string $dimension): array
    {
        return array_merge(...array_column($this->cells[$dimension]['rules']['groups'] ?? [], 'lines'), ...[[]]);
    }

    /** @return list<array<string, mixed>> the rules two versions of which claim the day */
    private function contested(string $dimension): array
    {
        return array_merge(...array_column($this->cells[$dimension]['rules']['groups'] ?? [], 'not_settled'), ...[[]]);
    }

    /**
     * The currencies one subject is quoted in that no rate on file turns into the study's.
     *
     * @param  array<string, mixed>  $cell
     * @return list<string>
     */
    private function withoutARate(array $cell): array
    {
        $figure = $cell['figure'];
        $limit = $cell['for_this_study'] ?? null;

        return array_values(array_filter([
            $figure instanceof Metric && $figure->reason === Unavailable::MISSING_EXCHANGE_RATE ? $figure->meta['native_currency'] ?? null : null,
            ...array_column($cell['breakdown']['unpriceable'] ?? [], 'currency'),

            // A size from which an audit is called for, which is measured against the turnover expected.
            $cell['dimension'] === ExpansionDimension::AUDIT_REQUIREMENTS && ($limit['outcome'] ?? null) === ExpansionDimension::UNKNOWN
                && ($limit['basis']['turnover_threshold'] ?? null) !== null && $this->profile->turnoverBandLow !== null ? $limit['basis']['threshold_currency'] ?? null : null,
        ]));
    }

    /**
     * Every rule the comparison quotes, read once for all the places.
     *
     * @param  array<string, mixed>  $comparison
     * @return array<int, LegalRuleVersion>
     */
    private function rulesIn(array $comparison): array
    {
        $ids = [];

        foreach ($comparison['dimensions'] as $row) {
            foreach ($row['cells'] as $cell) {
                foreach ($cell['rules']['groups'] ?? [] as $group) {
                    $ids = [...$ids, ...array_column($group['lines'], 'rule_version_id'), ...array_merge(...array_column($group['not_settled'], 'rule_version_ids'), ...[[]])];
                }

                $ids = [
                    ...$ids,
                    ...array_column(array_column($cell['by_form']['forms'] ?? [], 'rule'), 'rule_version_id'),
                    ...array_filter(array_column(array_filter(array_column($cell['risks'], 'penalty')), 'rule_version_id')),
                ];
            }
        }

        return PlaceTaxRules::versions($ids, ['rule', 'sourceVersions.source']);
    }

    // ── Saying it ──

    /**
     * @param  list<string>  $about  the subjects it is about
     * @param  list<array<string, mixed>>  $restsOn
     * @param  array<string, string|array{en: string, ar: string}>  $with
     * @return array<string, mixed>
     */
    private function remark(string $key, array $about, array $restsOn, array $with = []): array
    {
        return self::said($key, $about, $restsOn, [...$with, 'place' => ['en' => Figures::name($this->place['name']), 'ar' => Figures::name($this->place['name_ar'] ?: $this->place['name'])]]);
    }

    /**
     * @param  list<string>  $about
     * @param  list<array<string, mixed>>  $restsOn
     * @param  array<string, string|array{en: string, ar: string}>  $with  what stands in the sentence. `as` chooses between the ways of saying it
     * @return array<string, mixed>
     */
    private static function said(string $key, array $about, array $restsOn, array $with): array
    {
        $line = 'legal_studies.remark.'.$key.(isset($with['as']) ? '_'.$with['as'] : '');
        $in = static fn (string $language): string => (string) __($line, array_map(
            static fn (string|array $one): string => is_array($one) ? $one[$language] : $one,
            array_diff_key($with, ['as' => true]),
        ), $language);

        return ['key' => $key, 'subjects' => $about, 'statement' => $in('en'), 'statement_ar' => $in('ar'), 'rests_on' => $restsOn];
    }

    /**
     * What some rows are called, in one sentence. One that several share is named once.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{en: string, ar: string}
     */
    private static function listed(array $rows, string $by = 'label'): array
    {
        $names = array_map(static fn (array $row): array => ['en' => (string) $row[$by], 'ar' => (string) ($row[$by.'_ar'] ?: $row[$by])], $rows);

        return ActivityNames::listed(array_values(array_unique($names, SORT_REGULAR)));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{en: string, ar: string}
     */
    private static function questionsOf(array $lines): array
    {
        return self::listed(array_merge(...array_column($lines, 'depends_on'), ...[[]]));
    }

    private function wanted(): string
    {
        return AskedFor::percent($this->profile->intendedOwnershipPercent);
    }

    /** @return array{en: string, ar: string} */
    private function day(): array
    {
        return ['en' => PeriodName::day($this->on, 'en'), 'ar' => PeriodName::day($this->on, 'ar')];
    }
}
