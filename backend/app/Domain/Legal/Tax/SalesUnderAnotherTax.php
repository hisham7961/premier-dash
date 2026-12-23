<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\AskedRules;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Crossings;
use App\Domain\Legal\CrossBorder\Supply;
use App\Domain\Legal\NamedPlaces;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Facades\DB;

/**
 * What the law of an entity's own country makes of sales that fall under its registration in another.
 *
 * Whether such a sale is still among those taxed at home is for the approved rules of the home country,
 * in force on the day of the sale. One that says it leaves takes it out of the estimate and out of the
 * record beside it. Where none is approved, two contradict each other or one asks what nobody recorded,
 * nothing is taken out: the sale stays where the books have it, and stands here as unsettled with the
 * reason. The rules of the other country are not asked, for they say what is taxed there and not here.
 *
 * A credit note is asked about as the document it takes back, on that document's day, so that the two
 * never part.
 */
final readonly class SalesUnderAnotherTax
{
    /** The rule takes them out of what is taxed at home. */
    public const LEAVES = 'leaves';

    /** The rule keeps them in. */
    public const STAYS = 'stays';

    /** No rule says, so they are still in. */
    public const UNSETTLED = 'unsettled';

    /** Whether they fall under the other country at all is not settled, so nothing was asked. */
    public const PLACE_OPEN = 'place_open';

    /** @var list<string> what somebody has to look at first */
    public const TREATMENTS = [self::UNSETTLED, self::PLACE_OPEN, self::STAYS, self::LEAVES];

    public const NO_RULE = 'no_rule';

    public const NOT_COVERED = 'not_covered';

    public const TWO_VERSIONS = 'two_versions';

    public const CONTRADICTED = 'contradicted';

    public const NOT_RECORDED = 'not_recorded';

    public const NOT_READ = 'not_read';

    public const TOO_MANY = 'too_many';

    public const SEVERAL_PLACES = 'several_places';

    public const PLACE_NOT_SETTLED = 'place_not_settled';

    /** @var list<string> why the rules did not settle it */
    public const REASONS = [
        self::NO_RULE, self::NOT_COVERED, self::TWO_VERSIONS, self::CONTRADICTED, self::NOT_RECORDED, self::NOT_READ,
        self::TOO_MANY, self::SEVERAL_PLACES, self::PLACE_NOT_SETTLED,
    ];

    /** The taxes on a sale that an entity can be registered for in another country. */
    private const ON_SALES = [TaxType::VAT, TaxType::SALES];

    private const AT_A_TIME = 500;

    public function __construct(
        private PlacedDocuments $documents,
        private Crossings $crossings,
        private AskedRules $asked,
        private RulesInForce $rules,
    ) {}

    /**
     * @param  list<int>  $companies  whose books are meant
     * @return list<array{
     *     place: RegisteredPlace, treatment: string, reason: ?string, names: list<string>,
     *     rule_version_ids: list<int>, documents: list<int>, kinds: array<string, int>,
     * }> one row for each place, treatment and reason. `kinds` counts the documents by what was supplied,
     *    with nothing for a name where nobody said
     */
    public function of(LegalEntity $entity, array $companies, string $from, string $to): array
    {
        $places = $companies === [] ? [] : array_merge(...array_map(
            static fn (string $tax): array => RegisteredPlaces::abroad($entity, $tax, $from, $to), self::ON_SALES,
        ));

        if ($places === []) {
            return [];
        }

        [$there, $open] = $this->placed($places, $entity, $companies);
        $rows = [];

        foreach ($open as $document => [$at, $reason]) {
            self::add($rows, $places, $at, self::PLACE_OPEN, $reason, [], [], [$document], null);
        }

        foreach ($there as $at => $documents) {
            if (count($documents) > PlacedDocuments::MOST_ASKED) {
                self::add($rows, $places, $at, self::UNSETTLED, self::TOO_MANY, [], [], $documents, null);

                continue;
            }

            $this->ask($rows, $places, $at, $documents, $entity, $to);
        }

        $rows = array_values($rows);
        $order = array_flip(self::TREATMENTS);
        usort($rows, static fn (array $one, array $other): int => $order[$one['treatment']] <=> $order[$other['treatment']]);

        return $rows;
    }

    /**
     * One row without its amounts: where the sales fall, what the home law makes of them and by which rule,
     * or why that is not settled. It names no count, for whoever may not be told what is in the books.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function told(array $row, LegalEntity $entity): array
    {
        /** @var RegisteredPlace $place */
        $place = $row['place'];
        $home = $entity->loadMissing('jurisdiction')->jurisdiction;
        $with = static fn (string $locale): array => [
            'home' => (string) ($locale === 'ar' ? $home?->name_ar ?? $home?->name : $home?->name) ?: __('legal.sales_abroad.home', [], $locale),
            'place' => $place->names()[$locale === 'ar' ? 1 : 0],
            'names' => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $name): string => RecordAttribute::exists($name) ? (string) __('legal_rules.record.'.$name, [], $locale) : $name, $row['names'])),
        ];
        $say = static fn (string $key): array => ['en' => (string) __('legal.sales_abroad.'.$key, $with('en'), 'en'), 'ar' => (string) __('legal.sales_abroad.'.$key, $with('ar'), 'ar')];

        return [
            'place' => $place->told(),
            'tax' => $place->tax,
            // The registrations by their numbers in the register. What an authority called them is another right.
            'registration_ids' => array_column($place->registrations, 'id'),
            'treatment' => $row['treatment'],
            'label' => $say('treatment.'.$row['treatment']),
            'reason' => $row['reason'],
            'why' => $row['reason'] === null ? $say('because.'.$row['treatment']) : $say('why.'.$row['reason']),
            'rules' => array_map(static fn (LegalRuleVersion $version): array => [
                'rule_version_id' => (int) $version->id,
                'title' => (string) $version->rule?->title,
                'title_ar' => (string) ($version->rule?->title_ar ?? $version->rule?->title),
                'version' => (string) $version->version_label,
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
            ], LegalRuleVersion::query()->with('rule')->whereKey($row['rule_version_ids'])->orderBy('id')->get()->all()),
        ];
    }

    /** @param  list<int>  $documents */
    public static function digestOf(array $documents): string
    {
        sort($documents);

        return substr(hash('sha256', implode(',', $documents)), 0, 16);
    }

    /**
     * What somebody has to answer for before a return that holds such sales is handed on, once for each place.
     *
     * It carries the documents it is about, so an answer does not stand for others that come later.
     *
     * @param  array<array{0: int, 1: string}>  $unsettled  the place of each row, and the digest of its documents
     * @return list<array{key: string, place: string, place_ar: string}>
     */
    public static function questions(array $unsettled): array
    {
        $about = $asked = [];

        foreach ($unsettled as [$place, $digest]) {
            $about[$place][] = $digest;
        }

        $named = $about === [] ? [] : NamedPlaces::of(array_keys($about));

        foreach ($about as $place => $digests) {
            sort($digests);
            $asked[] = [
                'key' => 'sales_abroad_'.$place.'_'.substr(hash('sha256', implode(',', $digests)), 0, 16),
                'place' => $named[$place]['name'] ?? '', 'place_ar' => $named[$place]['name_ar'] ?? $named[$place]['name'] ?? '',
            ];
        }

        return $asked;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{kind: ?string, label: array{en: string, ar: string}, documents: int}> what was supplied on them, as somebody classified it
     */
    public static function kindsOf(array $row): array
    {
        $kinds = [];

        foreach ($row['kinds'] as $kind => $documents) {
            $named = $kind === '' ? 'nobody_said' : $kind;
            $kinds[] = [
                'kind' => $kind === '' ? null : (string) $kind,
                'label' => ['en' => (string) __('legal.sales_abroad.kind.'.$named, [], 'en'), 'ar' => (string) __('legal.sales_abroad.kind.'.$named, [], 'ar')],
                'documents' => $documents,
            ];
        }

        return $kinds;
    }

    /**
     * Each document under the one place it falls, whichever of the places were asked about it.
     *
     * @param  non-empty-list<RegisteredPlace>  $places
     * @param  list<int>  $companies
     * @return array{0: array<int, list<int>>, 1: array<int, array{0: int, 1: string}>} those settled, by place, and
     *                                                                                  the open ones with the first
     *                                                                                  place that may be meant and why
     */
    private function placed(array $places, LegalEntity $entity, array $companies): array
    {
        $claimed = $open = $there = [];

        foreach ($places as $at => $place) {
            $found = $this->documents->under($place, $entity, $companies, ofSales: true);

            foreach ($found->sales as $document) {
                $claimed[$document][$place->country()] ??= $at;
            }

            foreach ($found->openSales as $document) {
                $open[$document] ??= [$at, match (true) {
                    $place->isOneOfSeveral() => self::SEVERAL_PLACES,
                    $found->areTooMany => self::TOO_MANY,
                    default => self::PLACE_NOT_SETTLED,
                }];
            }
        }

        foreach ($claimed as $document => $countries) {
            if (count($countries) === 1) {
                $there[reset($countries)][] = $document;
                unset($open[$document]);
            } else {
                $open[$document] = [reset($countries), self::SEVERAL_PLACES];
            }
        }

        ksort($there);
        ksort($open);

        return [$there, $open];
    }

    /**
     * Put the question to the home country about every document of one place, once for those the rules
     * cannot tell apart.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  non-empty-list<RegisteredPlace>  $places
     * @param  list<int>  $documents
     */
    private function ask(array &$rows, array $places, int $at, array $documents, LegalEntity $entity, string $to): void
    {
        $about = $alike = [];

        foreach ($this->takenBack($documents) as $document => $first) {
            $about[$first][] = $document;
        }

        /** @var array<int, Supply> $supplies */
        $supplies = [];

        foreach (array_chunk(array_keys($about), self::AT_A_TIME) as $some) {
            foreach ($this->crossings->named($entity, $some) as $supply) {
                $supplies[$supply->id] = $supply;
            }
        }

        $home = $entity->jurisdiction_id === null ? [] : LawOfAPlace::reaching((int) $entity->jurisdiction_id);
        $first = array_reduce($supplies, static fn (string $first, Supply $one): string => min($first, $one->on->toDateString()), $places[$at]->from);
        $law = $this->lawOn($home, $first, $to);
        $byTheDay = self::readsMoreThanTheSale($law);

        foreach ($supplies as $id => $supply) {
            $day = $supply->on->toDateString();
            $under = max(array_filter(array_column($law, 'from'), static fn (string $from): bool => $from <= $day) ?: [$first]);
            $values = [
                ...$supply->values,
                RecordAttribute::PLACE_OF_SUPPLY_COUNTRY => $places[$at]->country(),
                RecordAttribute::IS_REGISTERED_THERE => $places[$at]->covers($day),
            ];
            $key = json_encode([$under, $values, $byTheDay ? $day : null], JSON_THROW_ON_ERROR);
            $alike[$key] ??= ['on' => $supply->on, 'values' => $values, 'kind' => $supply->values[RecordAttribute::SUPPLY_KIND] ?? null, 'documents' => []];
            array_push($alike[$key]['documents'], ...$about[$id]);
            unset($about[$id]);
        }

        foreach ($alike as ['on' => $on, 'values' => $values, 'kind' => $kind, 'documents' => $same]) {
            [$treatment, $reason, $names, $versions] = $law === []
                ? [self::UNSETTLED, self::NO_RULE, [], []]
                : self::read($this->asked->put(RuleOutcome::CROSS_BORDER_TREATMENT, self::speaksToIt(...), $home, $values, $entity, $on));

            self::add($rows, $places, $at, $treatment, $reason, $names, $versions, $same, $kind);
        }

        // Posted a moment ago and gone since: still in the books' figures if they are, and asked about by nobody.
        if ($about !== []) {
            self::add($rows, $places, $at, self::UNSETTLED, self::NOT_READ, [], [], array_merge(...array_values($about)), null);
        }
    }

    /**
     * What the answers of the home country come to.
     *
     * @param  array<string, mixed>  $case  as {@see AskedRules::put()} gives it
     * @return array{0: string, 1: ?string, 2: list<string>, 3: list<int>} the treatment, why there is none, what
     *                                                                     that names, and the rule versions behind it
     */
    private static function read(array $case): array
    {
        if ($case['ambiguous'] !== []) {
            return [
                self::UNSETTLED, self::TWO_VERSIONS, [],
                array_values(array_unique(array_merge(...array_column($case['ambiguous'], 'version_ids')))),
            ];
        }

        $of = static fn (string $answer): array => array_values(array_filter($case['asked'], static fn (array $one): bool => $one['answer'] === $answer));
        [$unread, $said] = [$of(RuleEvaluator::UNKNOWN), $of(RuleEvaluator::YES)];

        if ($unread !== []) {
            $needs = array_values(array_unique(array_merge(...array_column($unread, 'needs'))));
            sort($needs);

            return [self::UNSETTLED, self::NOT_RECORDED, $needs, array_column($unread, 'rule_version_id')];
        }

        $versions = array_column($said, 'rule_version_id');
        $answers = LegalRuleVersion::query()->whereKey($versions)->get()
            ->map(static fn (LegalRuleVersion $version): string => (string) ($version->outcome['answer'] ?? ''))->unique()->values()->all();

        return match (true) {
            $case['asked'] === [] => [self::UNSETTLED, self::NO_RULE, [], []],
            $answers === [] => [self::UNSETTLED, self::NOT_COVERED, [], array_column($case['asked'], 'rule_version_id')],
            count($answers) > 1 => [self::UNSETTLED, self::CONTRADICTED, [], $versions],
            $answers[0] === CrossBorderVocabulary::LEAVES_HOME => [self::LEAVES, null, [], $versions],
            $answers[0] === CrossBorderVocabulary::STAYS_AT_HOME => [self::STAYS, null, [], $versions],
            default => [self::UNSETTLED, self::NOT_COVERED, [], $versions],
        };
    }

    /**
     * The law of the home country on this question over these days, cut where it moved, or nothing where no
     * approved rule speaks to it on any of them.
     *
     * @param  list<int>  $home
     * @return list<array<string, mixed>>
     */
    private function lawOn(array $home, string $from, string $to): array
    {
        $stretches = $home === [] ? [] : $this->rules->stretchesOf(
            $home, $from, $to, [RuleOutcome::CROSS_BORDER_TREATMENT],
            static fn (LegalRule $rule, LegalRuleVersion $version): bool => self::speaksToIt($version),
        );

        return array_filter($stretches, static fn (array $one): bool => $one['governing'] !== [] || $one['ambiguous'] !== []) === [] ? [] : $stretches;
    }

    private static function speaksToIt(LegalRuleVersion $version): bool
    {
        return (((array) $version->outcome)['question'] ?? null) === CrossBorderVocabulary::SALE_ABROAD;
    }

    /**
     * Whether one of these rules reads something of the entity, which can change from one day to the next.
     *
     * @param  list<array<string, mixed>>  $law
     */
    private static function readsMoreThanTheSale(array $law): bool
    {
        foreach ($law as $stretch) {
            foreach ($stretch['governing'] as [, $version]) {
                foreach ((array) $version->inputs as $input) {
                    if (($input['source'] ?? null) !== RuleInputs::FROM_RECORD) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Each document with the one it is asked about: itself, or the document a credit note takes back.
     *
     * @param  list<int>  $documents
     * @return array<int, int>
     */
    private function takenBack(array $documents): array
    {
        $first = [];

        foreach (array_chunk($documents, self::AT_A_TIME) as $some) {
            $first += DB::table('invoices as document')
                ->join('invoices as first', static fn ($join) => $join
                    ->on('first.odoo_id', '=', 'document.reversed_entry_odoo_id')->on('first.odoo_connection_id', '=', 'document.odoo_connection_id')
                    ->on('first.company_id', '=', 'document.company_id')->whereNull('first.removed_at'))
                ->whereIn('document.id', $some)
                ->pluck('first.id', 'document.id')->map(intval(...))->all();
        }

        return $first + array_combine($documents, $documents);
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @param  non-empty-list<RegisteredPlace>  $places
     * @param  list<string>  $names
     * @param  list<int>  $versions
     * @param  list<int>  $documents
     */
    private static function add(array &$rows, array $places, int $at, string $treatment, ?string $reason, array $names, array $versions, array $documents, ?string $kind): void
    {
        sort($versions);
        $key = json_encode([$at, $treatment, $reason, $names, $versions], JSON_THROW_ON_ERROR);
        $rows[$key] ??= [
            'place' => $places[$at], 'treatment' => $treatment, 'reason' => $reason, 'names' => $names,
            'rule_version_ids' => $versions, 'documents' => [], 'kinds' => [],
        ];
        array_push($rows[$key]['documents'], ...$documents);
        $rows[$key]['kinds'][(string) $kind] = ($rows[$key]['kinds'][(string) $kind] ?? 0) + count($documents);
    }
}
