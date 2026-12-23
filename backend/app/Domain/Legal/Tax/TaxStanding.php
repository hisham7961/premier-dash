<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\AskedRules;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Decision;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\CrossBorder\RecordedDealings;
use App\Domain\Legal\CrossBorder\Withholding;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\Partner;
use App\Models\TaxTreaty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Where an entity stands in a country's tax law: resident there, answerable there through its
 * dealings, or paying a supplier a treaty may protect.
 *
 * The approved rules are asked and what they indicate is kept, with the facts they read. None of it
 * is ever settled here, in either direction: a rule that indicates nothing has not said that nothing
 * is owed, and only a qualified person's conclusion is an answer.
 */
final readonly class TaxStanding
{
    /** What is asked of a country. A treaty is asked about a supplier. */
    public const OF_A_COUNTRY = [CrossBorderVocabulary::RESIDENCE, CrossBorderVocabulary::ECONOMIC_NEXUS];

    public function __construct(
        private AskedRules $rules,
        private Determinations $determinations,
        private ReadableBooks $books,
        private RecordedDealings $dealings,
    ) {}

    /**
     * Ask about one country, or about one supplier, and keep what came of it.
     *
     * A treaty gives a rate for each kind of payment and from a day, so a supplier's claim may say
     * which kind it is about and from when. What is left out stays as it was last asked.
     *
     * @return array{0: CrossBorderDetermination|null, 1: list<string>}
     */
    public function ask(LegalEntity $entity, string $question, int $subject, CarbonImmutable $on, ?User $by, ?string $kind = null, ?string $from = null): array
    {
        if ($question === CrossBorderVocabulary::TREATY_ENTITLEMENT) {
            $supplier = $this->books->counterparty($entity, $subject);

            if ($supplier === null) {
                return [null, ['the_supplier_is_not_in_these_books']];
            }

            $about = [CrossBorderVocabulary::ABOUT_A_SUPPLIER, (int) $supplier->id];
            $asked = $this->determinations->standing($entity, $question, $about)?->case_put;

            return [$this->determinations->keep($entity, $about, $this->aboutASupplier(
                $entity, $supplier, $on, $kind ?? self::kindIn($asked), $from ?? $asked['covers_from'] ?? $on->toDateString(),
            ), $on, $by), []];
        }

        if (! Jurisdiction::query()->whereKey($subject)->exists()) {
            return [null, ['the_country_is_not_on_the_register']];
        }

        return [$this->determinations->keep($entity, [CrossBorderVocabulary::ABOUT_A_COUNTRY, $subject], $this->aboutAPlace($entity, $question, $subject, $on), $on, $by), []];
    }

    /**
     * Ask about residence and nexus in every place the entity is in, and every one it deals with.
     *
     * @return int how many places were asked about
     */
    public function askEverywhere(LegalEntity $entity, CarbonImmutable $on, ?User $by): int
    {
        $places = EntityJurisdictions::idsOn($entity, $on->toDateString());
        $everywhere = [...$places, ...array_keys(EntityJurisdictions::dealtWith($entity, $on, $places, $this->dealings->reach($entity, $on)))];

        foreach ($everywhere as $place) {
            foreach (self::OF_A_COUNTRY as $question) {
                $this->ask($entity, $question, $place, $on, $by);
            }
        }

        return count($everywhere);
    }

    /**
     * Everything already asked, asked again as the rules and the records stand today. An answer that
     * has not moved is kept as it is, with whatever somebody concluded from it.
     *
     * @return int how many answers changed
     */
    public function again(LegalEntity $entity, CarbonImmutable $on): int
    {
        $asked = CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('question', CrossBorderVocabulary::STANDING)
            ->standing()->orderBy('id')->get();
        $changed = 0;

        foreach ($asked as $row) {
            $id = (int) $row->subject_id;
            $isASupplier = $row->subject_type === CrossBorderVocabulary::ABOUT_A_SUPPLIER;

            // The answer was kept about a supplier of this entity's own books, and nobody is signed
            // in to hold those books at night.
            $subject = $isASupplier
                ? Partner::query()->withoutCompanyScope()->find($id)
                : Jurisdiction::query()->find($id);

            if ($subject === null) {
                continue;
            }

            if (! $isASupplier) {
                $now = $this->determinations->keep($entity, [$row->subject_type, $id], $this->aboutAPlace($entity, $row->question, $id, $on), $on, null);
                $changed += (int) ($now->id !== $row->id);

                continue;
            }

            // What changes today changes from today. What was concluded still answers for the days
            // before it, so last year's figures do not move when a new treaty comes into force.
            $case = $this->aboutASupplier($entity, $subject, $on, self::kindIn($row->case_put), $row->case_put['covers_from']);

            if ($this->determinations->moves($row, $case)) {
                $this->determinations->keep($entity, [$row->subject_type, $id], [...$case, 'covers_from' => $on->toDateString()], $on, null);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Every answer about each supplier's claim to a treaty's rate, the newest first. The one place
     * anything reads before it takes a relief off a figure.
     *
     * A replaced answer is among them, because it speaks for the days before the one that replaced it.
     *
     * @param  list<int>  $suppliers
     * @return array<int, list<CrossBorderDetermination>> keyed by supplier
     */
    public static function claimsOf(LegalEntity $entity, array $suppliers): array
    {
        return CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('question', CrossBorderVocabulary::TREATY_ENTITLEMENT)
            ->where('subject_type', CrossBorderVocabulary::ABOUT_A_SUPPLIER)
            ->whereIn('subject_id', $suppliers)
            ->with('treatyVersion.treaty', 'treatyVersion.rates')
            ->orderByDesc('id')->get()
            ->groupBy('subject_id')->map(static fn (Collection $rows): array => $rows->values()->all())->all();
    }

    /**
     * What a claim says the supplier is paid for, or null where nobody said.
     *
     * @param  array<string, mixed>|null  $case
     */
    public static function kindIn(?array $case): ?string
    {
        return $case['recorded'][0]['values'][RecordAttribute::PAYMENT_KIND] ?? null;
    }

    /** @return array<string, mixed> */
    private function aboutAPlace(LegalEntity $entity, string $question, int $where, CarbonImmutable $on): array
    {
        return [
            'question' => $question,
            'jurisdiction_id' => $where,
            'recorded' => [],
            ...$this->put($question, $where, [], $entity, $on),
        ];
    }

    /** @return array<string, mixed> */
    private function aboutASupplier(LegalEntity $entity, Partner $supplier, CarbonImmutable $on, ?string $kind, string $from): array
    {
        $home = strtoupper(trim((string) $entity->country_code));
        $theirs = strtoupper(trim((string) $supplier->country_code));
        $values = [
            RecordAttribute::PAYER_COUNTRY => $home === '' ? null : $home,
            RecordAttribute::RECIPIENT_COUNTRY => $theirs === '' ? null : $theirs,
            ...($kind === null ? [] : [RecordAttribute::PAYMENT_KIND => $kind]),
        ];
        $where = Jurisdiction::query()->where('country_code', $home)->where('level', 'country')->value('id');

        return [
            'question' => CrossBorderVocabulary::TREATY_ENTITLEMENT,
            'jurisdiction_id' => $where === null ? null : (int) $where,
            'recorded' => [['table' => 'partners', 'id' => (int) $supplier->id, 'values' => $values]],
            // The first day the claim is made for. A bill from before it was not part of what was asked.
            'covers_from' => $from,
            'treaty_version_ids' => in_array(null, $values, true) || $home === $theirs ? [] : self::treatyVersionsBetween($home, $theirs, $on),
            ...($where === null
                ? ['asked' => [], 'ambiguous' => [], 'silent' => []]
                : $this->put(CrossBorderVocabulary::TREATY_ENTITLEMENT, (int) $where, $values, $entity, $on)),
        ];
    }

    /**
     * What the rules asked come to, and never a settled answer.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions  keyed by id
     */
    public static function decide(array $case, Collection $versions): Decision
    {
        $where = $case['jurisdiction_id'];
        $unrecorded = array_keys(array_filter($case['recorded'][0]['values'] ?? [], static fn ($value): bool => $value === null));

        if ($where === null || $unrecorded !== []) {
            return Decision::open([[
                'key' => 'something_is_not_recorded', 'names' => $unrecorded === [] ? [RecordAttribute::PAYER_COUNTRY] : $unrecorded,
            ]], [], $where, Permissions::TAX_PREPARE_CALCULATIONS);
        }

        $treaties = $case['treaty_version_ids'] ?? null;

        if ($treaties === []) {
            return Decision::open([['key' => 'no_treaty_between_the_two_is_on_record']], [], $where, Permissions::LEGAL_APPROVE_RULES);
        }

        if ($treaties !== null && count($treaties) > 1) {
            return Decision::forReview([['key' => 'more_than_one_treaty_version_governs_the_date']], null, $where, [], Permissions::LEGAL_APPROVE_RULES);
        }

        $beside = $treaties === null ? [] : ['treaty_version_id' => $treaties[0]];

        if ($case['ambiguous'] !== []) {
            return Decision::forReview([[
                'key' => 'two_versions_of_a_rule_both_claim_the_date', 'names' => array_column($case['ambiguous'], 'rule_key'),
            ]], null, $where, $beside, Permissions::LEGAL_APPROVE_RULES);
        }

        [$yes, $no] = CrossBorderVocabulary::ANSWERS[$case['question']];
        $said = [$yes => [], $no => []];
        $needs = [];
        $unanswered = false;

        foreach ($case['asked'] as $asked) {
            if ($asked['answer'] === RuleEvaluator::UNKNOWN) {
                $unanswered = true;
                $needs = [...$needs, ...$asked['needs']];
            } elseif ($asked['answer'] === RuleEvaluator::YES) {
                $said[(string) ($versions->get($asked['rule_version_id'])?->outcome['answer'] ?? '')][] = (int) $asked['rule_version_id'];
            }
        }

        // One rule that indicates it is enough to have somebody look, whatever the others say.
        if ($said[$yes] !== []) {
            return Decision::forReview([['key' => 'a_rule_indicates_it']], $yes, $where, [...$beside, 'rule_version_ids' => $said[$yes]], Permissions::TAX_REVIEW_CALCULATIONS);
        }

        if ($unanswered) {
            return Decision::open([$needs === []
                ? ['key' => 'a_rule_could_not_be_run']
                : ['key' => 'something_is_not_recorded', 'names' => array_values(array_unique($needs))],
            ], $beside, $where, Permissions::TAX_PREPARE_CALCULATIONS);
        }

        if ($said[$no] !== []) {
            return Decision::forReview([['key' => 'the_rules_asked_indicate_nothing']], $no, $where, [...$beside, 'rule_version_ids' => $said[$no]], Permissions::TAX_REVIEW_CALCULATIONS);
        }

        return Decision::forReview([[
            'key' => $case['asked'] === [] ? 'nobody_has_approved_a_rule_on_this' : 'no_approved_rule_covers_it',
        ]], null, $where, $beside, Permissions::TAX_REVIEW_CALCULATIONS);
    }

    /** @return list<int> */
    public static function treatyVersionsBetween(string $one, string $other, CarbonImmutable $on): array
    {
        return Withholding::treatiesBetween($one, $other)
            ->flatMap(static fn (TaxTreaty $treaty): Collection => $treaty->versions()->governingOn($on)->orderBy('id')->pluck('id'))
            ->map(intval(...))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function put(string $question, int $where, array $values, LegalEntity $entity, CarbonImmutable $on): array
    {
        return $this->rules->put(
            RuleOutcome::CROSS_BORDER_TREATMENT,
            static fn (LegalRuleVersion $version): bool => ($version->outcome['question'] ?? null) === $question,
            [$where],
            $values,
            $entity,
            $on,
        );
    }
}
