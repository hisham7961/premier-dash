<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\NamedPlaces;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Worded;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\ExpansionFact;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sixteen dimensions against two or more jurisdictions — V4 §19 R19.3, R19.6, R19.9, R19.10.
 *
 * *"Compute a comparison matrix of dimension x jurisdiction … where every cell is an honest envelope
 * — available, estimated with a stated basis, or unavailable with a reason — and an unresearched
 * cell is never rendered as blank, zero or compliant."*
 *
 * That last clause is the whole engine. A comparison is read by somebody deciding where to put a
 * company, and the three ways a blank cell misleads are all fatal:
 *
 * - read as **nothing to pay**, when nobody has researched the fee;
 * - read as **no restriction**, when nobody has researched the restriction;
 * - read as **compliant**, which is the specific mistake §4 forbids about coverage and which is no
 *   better here.
 *
 * So every cell of every column comes back, and a cell nobody has researched says
 * `not_yet_measured` in both languages rather than being absent from the payload.
 *
 * ## A jurisdiction nobody has covered contributes nothing
 *
 * R19.6: coverage that is not `verified`, `reviewed` or `active` yields `unknown` for every
 * dimension and may not enter a ranking. The engine does not read that jurisdiction's facts at all —
 * not because they are wrong, but because nobody has said they are right, and a column of
 * researched-but-unreviewed figures beside a column of reviewed ones is a comparison whose two
 * halves mean different things.
 *
 * ## Money is normalised, and a missing rate refuses the cell
 *
 * R19.9: each figure is converted into the study's reporting currency through the existing
 * converter, the rate date travels in the trace, and a cell whose rate is missing comes back
 * `unavailable` — never dropped, never zeroed. The amount in the jurisdiction's OWN currency travels
 * too, because an owner reading a Bahraini formation cost wants to know what it is in dinars as well
 * as in their own money.
 *
 * ## Taxes and reliefs come from the approved rules, never from a researched cell
 *
 * {@see PlaceTaxRules} reads them from the versions in force on the day asked about, which are the
 * ones the tax centre reads for that day. A place whose rules say nothing about a tax is shown
 * saying nothing about it.
 *
 * ## Nothing here ranks anything
 *
 * There is no score, no order and no recommendation. Sixteen incommensurable dimensions have no
 * single number behind them, and R19.10 adds the reason this engine could not produce one honestly
 * even for a single dimension: two cells whose applicability conditions differ are not comparable
 * head to head, and the engine says so rather than ordering them.
 */
final class ComparisonMatrix
{
    /** What a row's answers are to each other, with the sentence a reader is given. */
    private const COMPARABILITY = [
        'same_conditions' => ['note' => null, 'note_ar' => null],
        'conditions_differ' => [
            'note' => 'These answers hold under different conditions, so they are not set against each other.',
            'note_ar' => 'تصحّ هذه الأجوبة بشروط مختلفة، فلا يُقابَل بعضها ببعض.',
        ],
        'one_side_only' => [
            'note' => 'Fewer than two of these places have an answer, so there is nothing to compare.',
            'note_ar' => 'أقلّ من ولايتين قضائيتين هنا لديهما جواب، فلا شيء يُقارَن.',
        ],
        'rates_are_not_ranked' => [
            'note' => 'A lower rate is not a lower tax: what each is charged on, and who pays it, differ. Nothing here is put in order.',
            'note_ar' => 'النسبة الأقل ليست ضريبة أقل: فما تُحتسب عليه كلٌّ منها ومن يدفعها مختلفان. ولا يُرتَّب هنا شيء.',
        ],
    ];

    /** The reporting currency of the matrix being computed, set by {@see self::for()}. */
    private string $currency = '';

    /**
     * Whether this matrix's reader may see money at all, decided ONCE by {@see self::for()}.
     *
     * Once, rather than per cell: a gate asked sixteen times a column is a gate with sixteen
     * chances to be forgotten, and the one that is forgotten is the one that publishes.
     */
    private bool $mayReadMoney = true;

    /** The company whose exchange rates are used, or null for the shared ones alone. */
    private ?int $ratesOf = null;

    /** @var array<string, array{en: string, ar: string}> what each activity named in this matrix is called */
    private array $called = [];

    /** The day whose rules are read. */
    private string $on = '';

    /** @var array<int, array<int, array<string, mixed>>> the penalty rules of each place on that day, by rule */
    private array $penalties = [];

    /** @var array<int, array{forms: list<array<string, mixed>>, unsettled: list<array<string, mixed>>}> the forms of company of each place on that day */
    private array $forms = [];

    public function __construct(
        private readonly ?CurrencyConverter $converter = null,
        private readonly ProfileOutcome $outcomes = new ProfileOutcome,
        private readonly ?CostTotals $totals = null,
        private readonly MarketRequirements $markets = new MarketRequirements,
        private readonly PlaceTaxRules $taxRules = new PlaceTaxRules,
        private readonly ActivityNames $activities = new ActivityNames,
        private readonly PlaceForms $placeForms = new PlaceForms,
    ) {}

    /**
     * The matrix for one study.
     *
     * @param  list<int>  $jurisdictionIds  as the replay resolved them, in the order the owner wrote
     * @param  int|null  $ratesOf  the company whose exchange rates price a cost, from {@see StudyRates}
     * @param  string|null  $on  the day whose rules are read, today where none is given. What people looked up keeps
     *                           the day it was looked up on.
     * @return array<string, mixed>
     */
    public function for(
        ExpansionStudy $study,
        array $jurisdictionIds,
        ExpansionProfile $profile,
        ?User $reader = null,
        ?int $ratesOf = null,
        ?string $on = null,
    ): array {
        $currency = (string) $study->reporting_currency;
        $this->currency = $currency;
        $this->ratesOf = $ratesOf;

        /*
         * ── R19.22's money gate ──
         *
         * A formation cost and a renewal schedule are what it costs this business to be somewhere,
         * and §4 puts that class of figure behind `legal.view_financial_exposure` wherever it
         * appears. A caller passing no reader is an engine test or an internal composition, which
         * is the only case in which the gate is open by default.
         */
        $this->mayReadMoney = $reader === null
            || $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);
        $comparable = NamedPlaces::covered($jurisdictionIds);
        $jurisdictions = $this->jurisdictionsIn($jurisdictionIds);
        $facts = $this->factsFor(array_keys($comparable));
        $this->called = $this->activities->of(self::activitiesIn($facts, $profile));
        $on ??= CarbonImmutable::now(BusinessTime::zone())->toDateString();
        $this->on = $on;
        $this->penalties = [];
        $this->forms = [];
        $writes = $reader?->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS) === true;
        $rules = [];
        $toName = [];

        foreach (array_keys($comparable) as $id) {
            $rules[$id] = $this->taxRules->for($id, $on);
            $this->penalties[$id] = array_column($rules[$id]['penalties'], null, 'rule_id');
            $toName[$id] = $writes ? $this->taxRules->penaltyRulesOf($id) : [];
        }

        foreach ($jurisdictions as $place) {
            if (isset($comparable[(int) $place->id])) {
                $this->forms[(int) $place->id] = $this->placeForms->for($place, $on, $profile);
            }
        }

        $rows = [];

        foreach (ExpansionDimension::catalogue() as $dimension => $spec) {
            $cells = [];

            $fromRules = ExpansionDimension::isReadFromRules($dimension);

            foreach ($jurisdictionIds as $id) {
                $cells[(string) $id] = $fromRules && isset($rules[$id])
                    ? $this->ruled($dimension, $spec, $id, $rules[$id], $profile)
                    : $this->cell(
                        $dimension,
                        $spec,
                        $id,
                        isset($comparable[$id]),
                        $facts[$id][$dimension] ?? null,
                        $currency,
                        $profile,
                    );
            }

            $set = $fromRules ? 'rates_are_not_ranked' : $this->setAgainstEachOther($facts, $dimension, array_keys($comparable));

            $rows[] = [
                'dimension' => $dimension,
                'shape' => $spec['shape'],
                'group' => $spec['group'],
                'evaluated' => $spec['evaluated'],
                'cells' => $cells,

                /*
                 * R19.10, said per row rather than left to a client to work out: where two cells of
                 * one dimension hold under different conditions, they are not comparable head to
                 * head and nothing may rank them. A free-zone formation cost against a mainland one
                 * is a different question, not a cheaper answer.
                 */
                'comparable' => $set === 'same_conditions',
                'comparability' => ['state' => $set, ...self::COMPARABILITY[$set]],
            ];
        }

        return [
            'study_id' => (int) $study->id,
            'reporting_currency' => $currency,

            // Whose rates turned a quoted cost into the study's currency. Another company's could
            // give another figure.
            'converted_with' => $ratesOf === null ? null : Company::query()->whereKey($ratesOf)->value('name'),
            'rules_as_of' => $on,
            'jurisdictions' => array_values(array_map(
                fn (Jurisdiction $j): array => [
                    'id' => (int) $j->id,
                    'country_code' => $j->country_code,
                    'level' => $j->level,
                    'code' => $j->code,
                    'name' => $j->name,
                    'name_ar' => $j->name_ar,
                    'coverage_status' => (string) $j->coverage_status,

                    /*
                     * R19.6 on the face of the payload. A client must be able to grey a column
                     * out, and a reader must be able to see that a column is empty because nobody
                     * has covered the place rather than because the place asks for nothing.
                     */
                    'contributes' => isset($comparable[(int) $j->id]),

                    // What the approved rules of the place speak on, and what they are silent on.
                    // Empty for a place nobody has reviewed, whose rules are not read at all.
                    'has_rules' => $rules[(int) $j->id]['has_rules'] ?? false,
                    'topics' => $rules[(int) $j->id]['topics'] ?? [],

                    // What a finding about its risks may name, for whoever may write one down.
                    'penalty_rules' => $toName[(int) $j->id] ?? [],

                    // What a finding may be said to hold for, by the names the approved rules use.
                    'forms_of_company' => FormsOfCompany::offered($this->forms[(int) $j->id]['forms'] ?? []),
                ],
                $jurisdictions,
            )),
            'dimensions' => $rows,

            // R19.18, attached to every response rather than to a screen.
            ...$this->notice(),
        ];
    }

    /**
     * The activities the study intends and the ones a place was looked up for.
     *
     * @param  array<int, array<string, ExpansionFact>>  $facts
     * @return list<string>
     */
    private static function activitiesIn(array $facts, ExpansionProfile $profile): array
    {
        $these = $profile->activities;

        foreach ($facts as $ofAPlace) {
            foreach ($ofAPlace as $fact) {
                $these = [...$these, ...array_filter((array) ($fact->conditions()['activities'] ?? []), is_string(...))];
            }
        }

        return array_values(array_unique($these));
    }

    private function currencyFor(): string
    {
        return $this->currency;
    }

    /** A cost withheld from this reader, said and never shown as nought. */
    private static function withheld(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'This cost needs permission to view estimated liability and exposure.',
            ['permission' => Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE],
            'تتطلب هذه التكلفة صلاحية عرض الالتزام المقدَّر والتعرُّض.',
        );
    }

    /**
     * A cell answered by the approved rules of the place: its taxes, or its reliefs.
     *
     * No figure, ever. A rate is not an amount until something is charged on it, and this study is
     * about a company that has sold nothing.
     *
     * @param  array{shape: string, group: string, evaluated: bool, en: string, ar: string, note: string, note_ar: string}  $spec
     * @param  array{as_of: string, has_rules: bool, topics: list<array<string, mixed>>, taxes: list<array<string, mixed>>, reliefs: list<array<string, mixed>>, penalties: list<array<string, mixed>>}  $said
     * @return array<string, mixed>
     */
    private function ruled(string $dimension, array $spec, int $jurisdictionId, array $said, ExpansionProfile $profile): array
    {
        $groups = $dimension === ExpansionDimension::TAXES ? $said['taxes'] : $said['reliefs'];
        $states = array_column($groups, 'state');
        $stated = in_array(PlaceTaxRules::STATED, $states, true);

        $silence = $stated ? null : $this->saysNothing(
            $dimension,
            $jurisdictionId,
            $said['as_of'],
            $said['has_rules'],
            in_array(PlaceTaxRules::NOT_SETTLED, $states, true),
        );

        return [
            ...$this->envelope($dimension, $spec, $silence ?? Metric::ok(0, ['not_a_figure' => true]), null, $profile),
            'as_of' => $said['as_of'],

            // Approved and in force, each with an accepted source behind it, or there is no line.
            // Whether one of them falls on this company is still for an adviser.
            'authoritative' => $stated,
            'rules' => ['as_of' => $said['as_of'], 'groups' => $groups],
        ];
    }

    /** Why the rules of a place answer nothing, in the reader's words and never as a nought. */
    private function saysNothing(string $dimension, int $jurisdictionId, string $on, bool $hasRules, bool $contested): Metric
    {
        $meta = ['jurisdiction_id' => $jurisdictionId, 'as_of' => $on];

        if (! $hasRules) {
            return Metric::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                'No approved rule of this place is in force on '.PeriodName::day($on, 'en').', so what it charges is unknown.',
                [...$meta, 'reason' => 'no_rules'],
                'لا قاعدة معتمدة لهذه الولاية القضائية سارية في '.PeriodName::day($on, 'ar').'، فما تفرضه غير معروف.',
            );
        }

        if ($contested) {
            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                'Two approved versions of a rule claim '.PeriodName::day($on, 'en').' and nothing recorded says which replaced the other, so neither is quoted.',
                $meta,
                'نسختان معتمدتان من قاعدة واحدة تسريان في '.PeriodName::day($on, 'ar').' ولا سجلّ يبيّن أيّهما حلّت محلّ الأخرى، فلا يُستشهد بأيّ منهما.',
            );
        }

        return $dimension === ExpansionDimension::TAXES
            ? Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'The approved rules of this place state no rate of tax on '.PeriodName::day($on, 'en').'. That is not a rate of nought.',
                $meta,
                'لا تنصّ القواعد المعتمدة لهذه الولاية القضائية على أي نسبة ضريبة في '.PeriodName::day($on, 'ar').'. وهذا لا يعني أن النسبة صفر.',
            )
            : Metric::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'The approved rules of this place state no relief. Whether the law offers one is not known here.',
                $meta,
                'لا تنصّ القواعد المعتمدة لهذه الولاية القضائية على أي إعفاء. ولا يُعرف هنا هل يتيح القانون إعفاءً.',
            );
    }

    /**
     * One cell: an honest envelope, whatever the dimension.
     *
     * @param  array{shape: string, group: string, evaluated: bool, en: string, ar: string, note: string, note_ar: string}  $spec
     * @return array<string, mixed>
     */
    private function cell(
        string $dimension,
        array $spec,
        int $jurisdictionId,
        bool $contributes,
        ?ExpansionFact $fact,
        string $currency,
        ExpansionProfile $profile,
    ): array {
        if (! $contributes) {
            /*
             * R19.6. Not "no requirement" and not blank: nobody has reviewed this jurisdiction's
             * content, so there is nothing here that may be acted on or ranked. The distinction
             * from "researched and there is nothing" is the one this cell exists to keep.
             */
            return $this->envelope($dimension, $spec, Metric::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                'This jurisdiction has no reviewed coverage, so nothing about it is compared.',
                ['jurisdiction_id' => $jurisdictionId, 'reason' => 'coverage'],
                'لا تغطية مُراجَعة لهذا الاختصاص، فلا يُقارَن عنه شيء.',
            ), null, $profile);
        }

        if (! $fact instanceof ExpansionFact) {
            // Nobody has researched this cell. Said, not left blank — a blank reads as nothing to
            // pay, no restriction, or compliant, and all three are wrong.
            return $this->ownedBy($dimension, $jurisdictionId) + $this->envelope($dimension, $spec, Metric::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'Nobody has researched this yet. It is not a statement that there is no requirement.',
                ['jurisdiction_id' => $jurisdictionId],
                'لم يبحث أحد هذا بعد. وليس هذا قولاً بأنه لا يوجد متطلَّب.',
            ), null, $profile);
        }

        return $this->ownedBy($dimension, $jurisdictionId) + $this->envelope($dimension, $spec, $this->figure($fact, $currency), $fact, $profile);
    }

    /**
     * What the approved rules say of each form of company, beside what somebody looked up.
     *
     * A limit on foreign ownership usually belongs to a form and not to a place, so one answer for
     * the place is wrong about some of them.
     *
     * @return array{by_form?: array{forms: list<array<string, mixed>>, unsettled: list<array<string, mixed>>}}
     */
    private function ownedBy(string $dimension, int $jurisdictionId): array
    {
        return $dimension === ExpansionDimension::FOREIGN_OWNERSHIP && isset($this->forms[$jurisdictionId])
            ? ['by_form' => $this->forms[$jurisdictionId]]
            : [];
    }

    /**
     * The figure on a cell, converted into the reporting currency — R19.9, R19.7.
     *
     * A band stays a band: `Metric::range` is what §21's penalty work added, and R19.7 asks for the
     * same thing here rather than for a second money object. A point amount is `estimated` and never
     * `ok`, because a published fee is what a schedule said on a day and this platform has not paid
     * it — the as-of date in the trace is what a reader weighs that with.
     */
    private function figure(ExpansionFact $fact, string $currency): Metric
    {
        $bounds = $fact->bounds();

        if ($bounds === null) {
            /*
             * Not a money cell. The statement is the answer, and an eligibility outcome travels
             * beside it in the envelope — `Metric` is for figures, and forcing a permission through
             * it would be publishing "permitted" as though it were a quantity.
             */
            return Metric::ok(0, ['not_a_figure' => true]);
        }

        $converter = $this->converter ?? CurrencyConverter::make();
        $asOf = $fact->as_of ?? CarbonImmutable::now();
        $priced = [];

        // The figure in the place's own money, whether or not it can be converted: a reader without
        // a rate still learns what the schedule says, and one with a rate sees which way it went.
        $native = [
            'native_amount' => $bounds[0] === $bounds[1] ? $bounds[0] : null,
            'native_low' => $bounds[0] === $bounds[1] ? null : $bounds[0],
            'native_high' => $bounds[0] === $bounds[1] ? null : $bounds[1],
            'native_currency' => $fact->currency,
        ];

        foreach ($bounds as $bound) {
            try {
                $priced[] = $converter->convertRaw($bound, (string) $fact->currency, $currency, $asOf, $this->ratesOf);
            } catch (\Throwable) {
                /*
                 * R19.9: unavailable, never dropped and never zeroed. A comparison missing one
                 * jurisdiction's formation cost reads as a jurisdiction that charges nothing, which
                 * is the cheapest-looking column on the screen.
                 */
                return Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    'No exchange rate on file from '.$fact->currency.' to '.$currency.' for '.PeriodName::day($asOf->toDateString(), 'en').'.',
                    ['from' => $fact->currency, 'to' => $currency, 'as_of' => $asOf->toDateString(), ...$native],
                    'لا يوجد سعر صرف مسجَّل من '.$fact->currency.' إلى '.$currency.' بتاريخ '.PeriodName::day($asOf->toDateString(), 'ar').'.',
                );
            }
        }

        $meta = ['as_of' => $asOf->toDateString(), ...$native, 'items' => $fact->items ?? []];

        if ($bounds[0] === $bounds[1]) {
            /*
             * `estimated`, never `ok`. A published fee is what a schedule said on a day; this
             * platform has not paid it, and the as-of date beside it is what a reader weighs.
             */
            return Metric::estimated(
                Money::of($priced[0]->amount, $currency),
                'As read on '.PeriodName::day($asOf->toDateString(), 'en').'.',
                $meta,
                'كما قُرئ في '.PeriodName::day($asOf->toDateString(), 'ar').'.',
            );
        }

        return Metric::range(
            Money::of($priced[0]->amount, $currency),
            Money::of($priced[1]->amount, $currency),
            'As read on '.PeriodName::day($asOf->toDateString(), 'en').'.',
            $meta,
            'كما قُرئ في '.PeriodName::day($asOf->toDateString(), 'ar').'.',
        );
    }

    private function asQuoted(ExpansionFact $fact): ?Metric
    {
        [$low, $high] = $fact->bounds() ?? [null, null];
        $quoted = (string) $fact->currency;

        return match (true) {
            $low === null || $quoted === $this->currency => null,
            $low === $high => Metric::ok(Money::of($low, $quoted)),
            default => Metric::range(
                Money::of($low, $quoted), Money::of($high, $quoted),
                'As read on '.PeriodName::day((string) $fact->as_of?->toDateString(), 'en').'.',
                [],
                'كما قُرئ في '.PeriodName::day((string) $fact->as_of?->toDateString(), 'ar').'.',
            ),
        };
    }

    /**
     * Everything a reader needs beside the figure.
     *
     * @param  array{shape: string, group: string, evaluated: bool, en: string, ar: string, note: string, note_ar: string}  $spec
     * @return array<string, mixed>
     */
    private function envelope(
        string $dimension,
        array $spec,
        Metric $figure,
        ?ExpansionFact $fact,
        ExpansionProfile $profile,
    ): array {
        // Set for the length of one matrix by `for()`; the envelope needs it for the breakdown and
        // threading it through four signatures would say nothing the field does not.
        $shape = $spec['shape'];
        $isFigure = $shape === ExpansionDimension::MONEY && $fact?->hasMoney() === true;

        /*
         * ── R19.22's money gate, applied ──
         *
         * A reader without the grant still gets the cell: its statement, its conditions, its
         * as-of date, whether an expert is needed. Only the figure is withheld, BY NAME, so they
         * can see a number exists and ask for the grant. Zeroing it would say the place is free,
         * and dropping the cell would say nobody had researched it. Where nobody has, that is what
         * they are told: there is no number to withhold.
         */
        $withheld = $shape === ExpansionDimension::MONEY && ! $this->mayReadMoney
            && ($isFigure || array_filter(array_column($fact?->items ?? [], 'amount'), is_numeric(...)) !== []);
        $instead = $this->mayReadMoney ? null : self::withheld();

        return [
            'dimension' => $dimension,
            'statement' => $fact?->statement,
            'statement_ar' => $fact?->statement_ar,

            // Only where there is money. A permission forced through a Metric would be publishing
            // "permitted" as though it were a quantity.
            'figure' => match (true) {
                $withheld => self::withheld(),
                $isFigure => $figure,
                default => null,
            },

            // The same cost in the money it was quoted in, where that is another currency.
            'native_figure' => $isFigure && ! $withheld ? $this->asQuoted($fact) : null,

            /*
             * An eligibility dimension answers one of four words and never prose — R19.11. The
             * outcome the cell holds is the general answer, and `answered_against` below says
             * which of the study's own profile fields narrow it.
             */
            'outcome' => $fact?->outcome,
            'cap_percent' => $fact?->cap_percent === null ? null : (string) $fact->cap_percent,

            // What it rests on and what it holds under — R19.4, R19.10.
            'as_of' => $fact?->as_of?->toDateString(),
            'assumptions' => $fact?->assumptions ?? [],
            'applicability' => $fact?->conditions() ?? [],
            'holds_under' => Conditions::inWords($fact, $this->called, $this->forms[(int) $fact?->jurisdiction_id]['forms'] ?? []),

            /*
             * R19.5. A cell is `authoritative` only where somebody has looked: not a model's
             * proposal, and where it cites a source, one a rule may cite. Published as its own
             * boolean so a client cannot infer it from the provenance string and get it wrong.
             */
            'provenance' => $fact?->provenance,
            'source_status' => $fact?->sourceVersion?->status,
            // The text itself, where it was read in one that is on file, for a reader who wants to open it.
            'source' => $fact?->sourceVersion === null ? null : self::textBehind($fact->sourceVersion),
            'authoritative' => $fact !== null && $this->isAuthoritative($fact),
            'legal_source_version_id' => $fact?->legal_source_version_id === null ? null : (int) $fact->legal_source_version_id,
            'source_locator' => $fact?->source_locator,

            // R19.18, per figure rather than once per screen.
            'needs_expert_verification' => $fact?->needs_expert_verification ?? true,

            /*
             * Where there is no figure, why. Carried even on a cell that HAS one, because a money
             * cell whose rate is missing is a cell with a reason and no figure, and a client that
             * read only `figure` would print nothing at all.
             */
            'unavailable' => match (true) {
                $withheld => self::withheld(),
                $figure->isAvailable() || $figure->isRange() => null,
                default => $figure,
            },

            // What this dimension is, so the column can be headed without a second dictionary.
            'label' => $spec['en'],
            'label_ar' => $spec['ar'],
            'note' => $spec['note'],
            'note_ar' => $spec['note_ar'],

            // What the approved rules say, for the two dimensions that are read from them.
            'rules' => null,
            'by_form' => null,

            // Which of the profile's own fields this cell is answered against, where it is.
            'answered_against' => $spec['evaluated'] ? $this->profileFieldsFor($dimension, $profile) : [],

            /*
             * ── The answer to the question actually asked (R19.11, R19.12) ──
             *
             * A cell says what the jurisdiction allows. That is true of the jurisdiction and says
             * nothing about THIS study — "capped at 49%" beside an intention to hold 100% is two
             * facts a reader has to put together, and whoever does it in their head gets it wrong
             * when the two are close. So the narrowed answer travels BESIDE the general one, never
             * instead of it: a reader deciding between two places needs both what is allowed and
             * whether what they want is.
             */
            'for_this_study' => $spec['evaluated']
                ? $this->outcomes->for($dimension, $fact, $profile, $this->currency, $this->converter, $this->ratesOf, $this->called)
                : null,

            /*
             * ── The itemised total and the trace that explains it (R19.8) ──
             *
             * Only for the money dimensions, and the figure it publishes is NOT the same as
             * `figure` above: the cell's own `as_of` is the date the cell was read, and a total
             * built from items is only as current as its OLDEST item. A reader takes a single
             * figure's date to be a single date, so the trace names every item with its own.
             */
            /*
             * ── Narrowed to the markets this study declares (R19.14) ──
             *
             * A cell listing every trade requirement a jurisdiction has would be the same list for
             * every study, and a reader comparing two places would be comparing two complete legal
             * systems rather than two answers to their own question. Each surviving requirement
             * names the market that triggered it, because "a certificate of origin is required" is
             * actionable only once you know which destination requires it.
             */
            'for_these_markets' => $this->markets->for($dimension, $fact, $profile),

            'breakdown' => $shape === ExpansionDimension::MONEY && ! $withheld
                ? ($this->totals ?? new CostTotals($this->converter))->for($fact, $this->currencyFor(), $this->ratesOf)
                : null,

            // The way out, step by step, and how long the whole of it takes. A reader who may not
            // see costs still reads the steps.
            'steps' => $fact !== null && $dimension === ExpansionDimension::DISSOLUTION ? ExitSteps::of($fact, $instead) : [],
            'takes' => $fact !== null && $dimension === ExpansionDimension::DISSOLUTION ? ExitSteps::takes($fact) : null,

            // What could go wrong there, each with its source and marked as potential.
            'risks' => $fact !== null && $dimension === ExpansionDimension::RISKS
                ? PlaceRisks::of($fact, $this->penalties[(int) $fact->jurisdiction_id] ?? [], $this->on, $instead)
                : [],
        ];
    }

    /**
     * The official text a finding was read in, and whether anybody accepted it.
     *
     * @return array<string, mixed>
     */
    private static function textBehind(LegalSourceVersion $text): array
    {
        return [...RuleCitation::text($text), 'is_accepted' => $text->isCitable(), 'standing' => Worded::of('version_state', (string) $text->status)];
    }

    /** R19.5's rule, in one place: not a proposal, and citing a source a rule may cite. */
    private function isAuthoritative(ExpansionFact $fact): bool
    {
        if ($fact->isProposal()) {
            return false;
        }

        if ($fact->legal_source_version_id === null) {
            // §19's content is often a fee schedule a researcher read rather than a statute. What
            // makes that trustworthy is the provenance and the as-of date, both of which are here.
            return true;
        }

        return in_array(
            (string) $fact->sourceVersion?->status,
            LegalSourceVersion::CITABLE,
            true,
        );
    }

    /**
     * Which of the study's own profile fields an evaluated dimension is answered against.
     *
     * Published so a reader can see WHY a cell says what it does: a foreign-ownership answer that
     * depends on the owner's nationality is a different claim from one that does not, and the
     * difference is invisible unless the inputs travel.
     *
     * @return array<string, mixed>
     */
    private function profileFieldsFor(string $dimension, ExpansionProfile $profile): array
    {
        return match ($dimension) {
            ExpansionDimension::FOREIGN_OWNERSHIP => [
                'owner_nationalities' => $profile->ownerNationalities,
                'intended_ownership_percent' => $profile->intendedOwnershipPercent,
            ],
            ExpansionDimension::PERMITTED_ACTIVITIES => ['activities' => $profile->activities],
            ExpansionDimension::RESIDENCE => ['residence_needed' => $profile->residenceNeeded],
            ExpansionDimension::AUDIT_REQUIREMENTS => [
                'headcount' => $profile->headcount,
                'turnover_band' => $profile->turnoverBandLow === null ? null : [
                    'low' => $profile->turnoverBandLow,
                    'high' => $profile->turnoverBandHigh,
                ],
            ],
            default => [],
        };
    }

    /**
     * Whether a dimension's cells may be set against each other — R19.10.
     *
     * Not where two researched cells hold under different conditions. The engine says so and ranks
     * nothing; a client that drew a "cheapest" badge over such a row would be comparing a free-zone
     * cost with a mainland one.
     *
     * @param  array<int, array<string, ExpansionFact>>  $facts
     * @param  list<int>  $jurisdictionIds
     * @return key-of<self::COMPARABILITY>
     */
    private function setAgainstEachOther(array $facts, string $dimension, array $jurisdictionIds): string
    {
        $present = [];

        foreach ($jurisdictionIds as $id) {
            if (isset($facts[$id][$dimension])) {
                $present[] = $facts[$id][$dimension];
            }
        }

        if (count($present) < 2) {
            return 'one_side_only';
        }

        $first = array_shift($present);

        foreach ($present as $other) {
            if (! $first->comparableWith($other)) {
                return 'conditions_differ';
            }
        }

        return 'same_conditions';
    }

    /**
     * @param  list<int>  $ids
     * @return list<Jurisdiction>
     */
    private function jurisdictionsIn(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = Jurisdiction::query()->whereIn('id', $ids)->get()->keyBy('id');

        $out = [];

        foreach ($ids as $id) {
            // In the order the owner wrote them: a comparison re-ordered by id would put the place
            // they are minded towards wherever the database happened to insert it.
            if ($found->has($id)) {
                $out[] = $found->get($id);
            }
        }

        return $out;
    }

    /**
     * Every researched cell for the jurisdictions that may contribute, keyed for lookup.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, ExpansionFact>>
     */
    private function factsFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var Collection<int, ExpansionFact> $rows */
        $rows = ExpansionFact::query()
            ->whereIn('jurisdiction_id', $ids)
            // What names the text and says how it stands. Its words can be a whole law.
            ->with([
                'sourceVersion:id,legal_source_id,status,version_label,document_identifier,article_section,published_on,retrieved_at',
                'sourceVersion.source:id,name,name_ar',
            ])
            ->get();

        $out = [];

        foreach ($rows as $fact) {
            $out[(int) $fact->jurisdiction_id][(string) $fact->dimension] = $fact;
        }

        return $out;
    }

    /**
     * R19.18's notice, on every response.
     *
     * Not a screen's job. An expansion comparison is the most actionable thing this platform
     * publishes and the least verified — it is a summary of other countries' law, assembled from
     * public schedules — and a reader who takes it as advice has been misled by the format rather
     * than by any one figure.
     *
     * @return array<string, string>
     */
    private function notice(): array
    {
        return [
            'notice' => 'This comparison is assembled from recorded legal sources and published '
                .'schedules, each with the date it was read. It is not legal or tax advice, carries '
                .'no guarantee of completeness or currency, and every figure should be verified with '
                .'a qualified adviser in the jurisdiction before anything is acted on.',
            'notice_ar' => 'هذه المقارنة مجمَّعة من مصادر قانونية مسجَّلة وجداول منشورة، ولكلٍّ منها '
                .'تاريخ قراءته. وهي ليست استشارةً قانونية ولا ضريبية، ولا تضمن الاكتمال ولا الحداثة، '
                .'وينبغي التحقق من كل رقم مع مستشار مؤهَّل في ذلك الاختصاص قبل التصرُّف بناءً عليه.',
        ];
    }
}
