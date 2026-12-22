<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * What the approved rules make of one supply, or of one transfer of data.
 *
 * Three questions with one shape: where the supply is taxed, what crossing the border asks for, and
 * on what footing the data may leave. Each is put to the countries the record names and to no other,
 * and a country with no approved rule is said to have none.
 */
final readonly class SupplyQuestion
{
    /** Whose rules are asked, by the field of the record that names the country. */
    private const PUT_TO = [
        CrossBorderVocabulary::PLACE_OF_SUPPLY => [
            RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY,
            RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
        ],
        CrossBorderVocabulary::CUSTOMS_AND_ORIGIN => [
            RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
        ],
        // The country the data leaves is the one that lets it go.
        CrossBorderVocabulary::DATA_TRANSFER_BASIS => [RecordAttribute::DISPATCH_COUNTRY],
    ];

    /** What has to be recorded before the question can be put at all. */
    private const NEEDED = [
        CrossBorderVocabulary::PLACE_OF_SUPPLY => [],
        CrossBorderVocabulary::CUSTOMS_AND_ORIGIN => [
            RecordAttribute::SUPPLY_KIND, RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
        ],
        CrossBorderVocabulary::DATA_TRANSFER_BASIS => [
            RecordAttribute::DATA_CATEGORY, RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
        ],
    ];

    /** Where several rules answer, the strictest is what has to be met. */
    private const STRICTEST_FIRST = [
        CrossBorderVocabulary::CUSTOMS_AND_ORIGIN => ['prohibited', 'restricted', 'document_required', 'no_formality'],
        CrossBorderVocabulary::DATA_TRANSFER_BASIS => ['prohibited', 'permitted_with_safeguards', 'permitted'],
    ];

    public function __construct(private AskedRules $rules) {}

    /**
     * The questions there are to ask about it.
     *
     * Goods nobody has said crossed a border are still asked about customs when they may have. A
     * service has nothing to declare.
     *
     * @return list<string>
     */
    public static function about(Supply $supply): array
    {
        return match (true) {
            $supply->moves === CrossBorderVocabulary::DATA_TRANSFER => [CrossBorderVocabulary::DATA_TRANSFER_BASIS],
            $supply->moves === CrossBorderVocabulary::GOODS && $supply->direction !== CrossBorderVocabulary::DOMESTIC => [
                CrossBorderVocabulary::PLACE_OF_SUPPLY, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN,
            ],
            default => [CrossBorderVocabulary::PLACE_OF_SUPPLY],
        };
    }

    /**
     * Everything an answer will rest on, in a form that can be written down.
     *
     * @return array<string, mixed>
     */
    public function put(string $question, Supply $supply, LegalEntity $entity): array
    {
        $register = self::register(self::countriesOf($question, $supply->values));
        $asked = $this->rules->put(
            RuleOutcome::CROSS_BORDER_TREATMENT,
            static fn (LegalRuleVersion $version): bool => ($version->outcome['question'] ?? null) === $question,
            array_values(array_filter($register)),
            $supply->values,
            $entity,
            $supply->on,
        );

        return [
            'question' => $question,
            'values' => $supply->values,
            'rests_on' => $supply->restsOn(),
            'stated_place' => $question === CrossBorderVocabulary::PLACE_OF_SUPPLY ? $supply->statedPlace : null,
            'countries' => $register,
            ...$asked,
        ];
    }

    /**
     * Read from the case alone, so that the same case always comes to the same answer.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions  keyed by id
     */
    public static function decide(array $case, Collection $versions): Decision
    {
        $missing = array_values(array_filter(
            self::NEEDED[$case['question']],
            static fn (string $field): bool => ($case['values'][$field] ?? null) === null,
        ));

        if ($missing !== []) {
            return Decision::open([['key' => 'something_is_not_recorded', 'names' => $missing]]);
        }

        if ($case['countries'] === []) {
            return Decision::open([['key' => 'no_country_is_recorded']]);
        }

        $stopped = self::cannotBeAnswered($case);

        if ($stopped instanceof Decision) {
            return $stopped;
        }

        $said = [];

        foreach ($case['asked'] as $asked) {
            if ($asked['answer'] === RuleEvaluator::YES) {
                $outcome = $versions->get($asked['rule_version_id'])?->outcome ?? [];
                $said[] = [
                    'jurisdiction_id' => $asked['jurisdiction_id'],
                    'rule_version_id' => $asked['rule_version_id'],
                    'answer' => (string) ($outcome['answer'] ?? ''),
                    'names' => $outcome['names'] ?? null,
                ];
            }
        }

        if ($said === []) {
            return Decision::open([['key' => 'no_approved_rule_covers_it']], reviewer: Permissions::LEGAL_APPROVE_RULES);
        }

        return $case['question'] === CrossBorderVocabulary::PLACE_OF_SUPPLY
            ? self::place($case, $said)
            : self::strictest($case, $said);
    }

    /**
     * Why no answer may be given, whatever the rules that did answer say.
     *
     * @param  array<string, mixed>  $case
     */
    private static function cannotBeAnswered(array $case): ?Decision
    {
        if ($case['ambiguous'] !== []) {
            return Decision::forReview([[
                'key' => 'two_versions_of_a_rule_both_claim_the_date',
                'names' => array_values(array_unique(array_column($case['ambiguous'], 'rule_key'))),
            ]], reviewer: Permissions::LEGAL_APPROVE_RULES);
        }

        $unread = [];

        foreach ($case['asked'] as $asked) {
            if ($asked['answer'] === RuleEvaluator::UNKNOWN) {
                $unread = [...$unread, ...$asked['needs']];
            }
        }

        $places = $case['question'] === CrossBorderVocabulary::PLACE_OF_SUPPLY;
        $unanswered = in_array(RuleEvaluator::UNKNOWN, array_column($case['asked'], 'answer'), true);
        $reasons = [];

        if ($unanswered) {
            $reasons[] = $unread === []
                ? ['key' => 'a_rule_could_not_be_run']
                : ['key' => 'something_is_not_recorded', 'names' => array_values(array_unique($unread))];
        }

        // Every country a customs or a data question is put to has to have answered. A place of
        // supply can be settled by one of them, and is refused below if that one is silent.
        $unregistered = array_keys(array_filter($case['countries'], static fn (?int $id): bool => $id === null));
        $silent = array_keys(array_filter($case['countries'], static fn (?int $id): bool => in_array($id, $case['silent'], true)));

        if ($unregistered !== [] && (! $places || $case['asked'] === [])) {
            $reasons[] = ['key' => 'the_country_is_not_on_the_register', 'names' => $unregistered];
        }

        if ($silent !== [] && (! $places || $case['asked'] === [])) {
            $reasons[] = ['key' => 'no_approved_rule_in_that_country', 'names' => $silent];
        }

        return $reasons === [] ? null : Decision::open(
            $reasons,
            reviewer: $unanswered ? Permissions::LEGAL_MANAGE_OBLIGATIONS : Permissions::LEGAL_APPROVE_RULES,
        );
    }

    /**
     * Which recorded country the supply is taxed in.
     *
     * @param  array<string, mixed>  $case
     * @param  non-empty-list<array{jurisdiction_id: int, rule_version_id: int, answer: string, names: mixed}>  $said
     */
    private static function place(array $case, array $said): Decision
    {
        $fields = array_values(array_unique(array_column($said, 'answer')));
        $unrecorded = array_values(array_filter($fields, static fn (string $field): bool => ($case['values'][$field] ?? null) === null));

        if ($unrecorded !== []) {
            return Decision::open([['key' => 'something_is_not_recorded', 'names' => $unrecorded]]);
        }

        $countries = array_values(array_unique(array_map(
            static fn (string $field): string => (string) $case['values'][$field],
            $fields,
        )));

        if (count($countries) > 1) {
            return Decision::forReview([['key' => 'the_rules_name_different_countries', 'names' => $countries]]);
        }

        $country = $countries[0];
        $jurisdictionId = $case['countries'][$country] ?? null;

        if ($jurisdictionId === null) {
            return Decision::open([['key' => 'the_country_is_not_on_the_register', 'names' => [$country]]], reviewer: Permissions::LEGAL_APPROVE_RULES);
        }

        // One country may not decide that another one taxes the supply. Where the country named has
        // no approved rule of its own, that is an opinion about foreign law.
        if (in_array($jurisdictionId, $case['silent'], true)) {
            return Decision::forReview([['key' => 'the_country_named_has_no_approved_rule', 'names' => [$country]]]);
        }

        if ($case['stated_place'] !== null && $case['stated_place'] !== $country) {
            return Decision::forReview([['key' => 'the_recorded_place_is_another_one', 'names' => [$case['stated_place'], $country]]]);
        }

        return Decision::settled($country, $jurisdictionId, [
            'by' => $fields,
            'rule_version_ids' => array_column($said, 'rule_version_id'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $case
     * @param  non-empty-list<array{jurisdiction_id: int, rule_version_id: int, answer: string, names: mixed}>  $said
     */
    private static function strictest(array $case, array $said): Decision
    {
        $order = self::STRICTEST_FIRST[$case['question']];
        $answers = array_values(array_intersect($order, array_column($said, 'answer')));

        return $answers === []
            ? Decision::open([['key' => 'no_approved_rule_covers_it']], reviewer: Permissions::LEGAL_APPROVE_RULES)
            : Decision::settled($answers[0], null, [
                'says' => $said,
                'rule_version_ids' => array_column($said, 'rule_version_id'),
            ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private static function countriesOf(string $question, array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (string $field): ?string => $values[$field] ?? null,
            self::PUT_TO[$question],
        ))));
    }

    /**
     * Each country, and its entry on the register where it has one.
     *
     * @param  list<string>  $codes
     * @return array<string, int|null>
     */
    private static function register(array $codes): array
    {
        $known = Jurisdiction::query()
            ->whereIn('country_code', $codes)
            ->where('level', 'country')
            ->pluck('id', 'country_code');

        $register = [];

        foreach ($codes as $code) {
            $register[$code] = isset($known[$code]) ? (int) $known[$code] : null;
        }

        ksort($register);

        return $register;
    }
}
