<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\Rules\AskedPlace;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RecordQuestion;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * A duty that turns on what was supplied or who is where, asked of every such record there is.
 *
 * One shipment that puts the entity under the duty is enough. One nobody described properly leaves
 * the whole question open, because it may be the one that does. The records behind the answer are
 * kept beside it, so that a shipment can be shown with the duties it raised.
 */
final readonly class RecordedDealings
{
    /** The kinds of record an obligation may turn on. */
    public const ASKED_OF = [RecordAttribute::CROSSING, RecordAttribute::PRESENCE];

    /** How far back a document still brings the entity within reach of a country's rules. */
    private const REACH_IN_MONTHS = 12;

    private const SOMEWHERE_IN_THE_COUNTRY = 'it_is_recorded_only_for_a_wider_place';

    public function __construct(private Crossings $crossings) {}

    public static function decide(LegalRuleVersion $version): bool
    {
        return in_array(RuleReach::record($version), self::ASKED_OF, true);
    }

    /**
     * The countries these records reach, and by which kind of record.
     *
     * @return array<int, list<string>> keyed by jurisdiction
     */
    public function reach(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $reached = [];
        $codes = [];

        foreach ($this->crossings->recordedWithin($entity, $asOf->subMonths(self::REACH_IN_MONTHS), $asOf) as $supply) {
            $codes = [...$codes, ...self::countriesOf($supply)];
        }

        foreach (Jurisdiction::query()->whereIn('country_code', array_unique($codes))->where('level', 'country')->pluck('id') as $id) {
            $reached[(int) $id][] = RecordAttribute::CROSSING;
        }

        foreach (collect(OnTheGround::recordedOn($entity, $asOf))->pluck('jurisdiction')->unique('id') as $where) {
            foreach ($where->lineage() as $node) {
                $reached[(int) $node->id][] = RecordAttribute::PRESENCE;
            }
        }

        return array_map(static fn (array $kinds): array => array_values(array_unique($kinds)), $reached);
    }

    /**
     * Ask one rule about every record it could be about over its period, or null where there is none.
     *
     * `read` is everything the deciding record and the entity answered on the day `on`, protected
     * values among it. It is there to be sealed beside the answer and for nothing else.
     *
     * @return array{verdict: RuleVerdict, gaps: array<string, string>, left_open_by: list<string>, read: array<string, mixed>, on: CarbonImmutable, records: list<array{table: string, id: int, answer: string}>}|null
     */
    public function put(LegalRuleVersion $version, LegalEntity $entity, Jurisdiction $jurisdiction, ?CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $records = RuleReach::record($version) === RecordAttribute::PRESENCE
            ? $this->presences($entity, $jurisdiction, $to)
            : $this->supplies($entity, $jurisdiction, $from ?? $to->subMonths(self::REACH_IN_MONTHS), $to);

        $decided = null;
        $behind = [];

        foreach ($records as [$table, $id, $values, $on, $isThere]) {
            ['verdict' => $verdict, 'gaps' => $gaps] = RecordQuestion::ask($version, $values, $entity, $on);
            $doubts = [];

            // On record for the whole country, and one part of it is asking: it may be there or elsewhere.
            if (! $isThere && ! $verdict->isNo()) {
                $doubts = [self::SOMEWHERE_IN_THE_COUNTRY];
                $verdict = $verdict->leftOpenBecause(self::SOMEWHERE_IN_THE_COUNTRY);
                $gaps = array_fill_keys(RuleReach::readFromARecord($version), self::SOMEWHERE_IN_THE_COUNTRY) + $gaps;
            }

            if (! $verdict->isNo()) {
                $behind[] = ['table' => $table, 'id' => $id, 'answer' => $verdict->answer];
            }

            $decided = $decided === null || self::weighs($verdict) > self::weighs($decided['verdict'])
                ? ['verdict' => $verdict, 'gaps' => $gaps, 'left_open_by' => $doubts, 'values' => $values, 'on' => $on]
                : $decided;
        }

        if ($decided === null) {
            return null;
        }

        [$read] = RecordQuestion::gather(is_array($version->inputs) ? $version->inputs : [], $decided['values'], $entity, $decided['on'], $version);

        return [
            'verdict' => $decided['verdict'],
            'gaps' => $decided['gaps'],
            'left_open_by' => $decided['left_open_by'],
            'read' => $read,
            'on' => $decided['on'],
            'records' => $behind,
        ];
    }

    /**
     * The obligations a record is behind, newest first.
     *
     * @return list<LegalObligation>
     */
    public static function raisedBy(LegalEntity $entity, string $table, int $id): array
    {
        $ids = LegalObligationContribution::query()
            ->where('legal_entity_id', $entity->id)
            ->whereRaw("applicability_reason->'records' @> ?::jsonb", [json_encode([['table' => $table, 'id' => $id]], JSON_THROW_ON_ERROR)])
            ->pluck('legal_obligation_id');

        return LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->whereKey($ids)
            ->with(['jurisdiction', 'rule'])
            ->orderByDesc('period_start')->orderBy('id')
            ->get()->all();
    }

    /** @return iterable<array{0: string, 1: int, 2: array<string, mixed>, 3: CarbonImmutable, 4: bool}> */
    private function supplies(LegalEntity $entity, Jurisdiction $jurisdiction, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        foreach ($this->crossings->recordedWithin($entity, $from, $to) as $supply) {
            if (in_array($jurisdiction->country_code, self::countriesOf($supply), true)) {
                yield [
                    $supply->about === CrossBorderVocabulary::ABOUT_AN_INVOICE ? 'invoices' : 'cross_border_facts',
                    $supply->id, $supply->values, $supply->on, true,
                ];
            }
        }
    }

    /** @return iterable<array{0: string, 1: int, 2: array<string, mixed>, 3: CarbonImmutable, 4: bool}> */
    private function presences(LegalEntity $entity, Jurisdiction $jurisdiction, CarbonImmutable $on): iterable
    {
        $here = AskedPlace::of(['where' => EntityAttribute::HERE], $entity, $jurisdiction);

        foreach (OnTheGround::recordedOn($entity, $on) as $row) {
            $isThere = $here->holds($row['jurisdiction']->code, $row['jurisdiction']->country_code);

            if ($isThere !== false) {
                yield [$row['table'], $row['id'], $row['values'], $on, $isThere === true];
            }
        }
    }

    /** @return list<string> */
    private static function countriesOf(Supply $supply): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (string $field): ?string => $supply->values[$field] ?? null,
            [
                RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY, RecordAttribute::STORAGE_COUNTRY,
                RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
            ],
        ))));
    }

    /** A yes decides, a question nobody can answer comes next, and a no only when everything is no. */
    private static function weighs(RuleVerdict $verdict): int
    {
        return match (true) {
            $verdict->isYes() => 2,
            $verdict->isUnknown() => 1,
            default => 0,
        };
    }
}
