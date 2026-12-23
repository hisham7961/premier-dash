<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Documents\Reading\ProposedValue;
use App\Domain\Legal\Documents\Reading\ValueReader;
use App\Domain\Legal\LegalFactKey;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the paper an authority sent says, put forward for the letter's own record.
 *
 * What it asks for is quoted and never summarised. The day to answer by is the one the letter
 * gives, or is counted from the period it gives. Each comes with its page and line, and each waits
 * for a person, unless a person already confirmed the same thing on the document itself.
 *
 * Two different days in one letter are a question for whoever reads it, so neither is put forward.
 *
 * An amount is not put into the letter's record from a reading at all, because the grade of a letter
 * counts one that is there. It is shown beside the letter with its passage, and only one a person
 * confirmed on the document comes across.
 */
final class NoticeReading
{
    /** A letter can ask for several things. This many are taken into its record; the rest are on the document. */
    private const MOST_DEMANDS = 5;

    /** A demand is found by the wording such requests use, which is a likelihood and not a label. */
    private const DEMAND_CONFIDENCE = ProposedValue::LIKELY;

    /**
     * The columns the document can fill, of those nobody has filled.
     *
     * @param  array<string, mixed>  $known  what is recorded about the letter already
     * @return array<string, mixed>
     */
    public function proposals(LegalDocument $paper, array $known): array
    {
        $reading = LegalDocumentExtraction::query()
            ->where('legal_document_id', $paper->id)
            ->orderByDesc('version')
            ->first();

        if ($reading === null || $reading->text === null) {
            // Not read, or read and found to be a picture. The letter stays "not read", which is true.
            return [];
        }

        $facts = $this->facts($paper);
        $blank = static fn (string $column): bool => ($known[$column] ?? null) === null || $known[$column] === '';

        $out = [];

        if ($blank('authority_reference')) {
            $out['authority_reference'] = $this->theOnly($facts, LegalFactKey::DOCUMENT_IDENTIFIER, ['letter'], 'number')?->value['number'] ?? null;
        }

        if ($blank('issued_on')) {
            $out['issued_on'] = $this->theOnly($facts, LegalFactKey::DOCUMENT_DATE, ['issued', 'dated'], 'date')?->value['date'] ?? null;
        }

        // The letter is read by people who are not told that a privileged paper exists. The day to answer
        // by goes on it all the same, and the words stay on the paper for those who may read it there.
        if ($blank('requested_action') && $paper->privileged_at === null) {
            $out += $this->demand($reading);
        }

        if ($blank('stated_amount')) {
            $out += $this->amount($facts);
        }

        $undecided = in_array($known['response_due_state'] ?? null, [null, CorrespondenceVocabulary::DEADLINE_NOT_READ], true);

        if ($undecided && in_array((string) $paper->classification, [DocumentCategory::GOVERNMENT_CORRESPONDENCE, DocumentCategory::UNCLASSIFIED], true)) {
            $out += $this->deadline(
                $facts,
                self::day($known['received_on'] ?? null),
                self::day($out['issued_on'] ?? $known['issued_on'] ?? null),
                $known['jurisdiction_id'] ?? $paper->jurisdiction_id,
            );
        }

        return array_filter($out, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * What a citation written by this class says, as places a page can put in either language.
     *
     * Null for one a person typed, which is shown as they typed it.
     *
     * @return list<array{page: ?int, line: int}>|null
     */
    public static function places(?string $citation): ?array
    {
        if ($citation === null || preg_match('/^(?:(?:page \d+, )?line \d+)(?:; (?:page \d+, )?line \d+)*$/', $citation) !== 1) {
            return null;
        }

        return array_map(static function (string $place): array {
            preg_match('/^(?:page (\d+), )?line (\d+)$/', $place, $m);

            return ['page' => $m[1] === '' ? null : (int) $m[1], 'line' => (int) $m[2]];
        }, explode('; ', $citation));
    }

    /** The place's own clock, or the business's where the letter names no place. */
    public static function zoneOf(?int $jurisdictionId): string
    {
        foreach (Jurisdiction::query()->find($jurisdictionId)?->lineage() ?? [] as $place) {
            if (trim((string) $place->timezone) !== '') {
                return (string) $place->timezone;
            }
        }

        return BusinessTime::zone();
    }

    /**
     * What the letter wants to be paid, where a person has confirmed exactly one such amount on it.
     *
     * @param  Collection<int, LegalEntityFact>  $facts
     * @return array<string, string>
     */
    private function amount(Collection $facts): array
    {
        $confirmed = $this->ofKind($facts, LegalFactKey::DOCUMENT_AMOUNT, ValueReader::OWED)
            ->filter(static fn (LegalEntityFact $fact): bool => $fact->provenance === LegalFactKey::VERIFIED)
            ->unique(static fn (LegalEntityFact $fact): string => $fact->value['amount'].' '.$fact->value['currency']);

        return $confirmed->count() === 1 ? [
            'stated_amount' => (string) $confirmed->first()->value['amount'],
            'stated_currency' => (string) $confirmed->first()->value['currency'],
        ] : [];
    }

    /** @return array<string, mixed> */
    private function demand(LegalDocumentExtraction $reading): array
    {
        $asked = LegalDocumentFinding::query()
            ->where('legal_document_extraction_id', $reading->id)
            ->where('clause', Clause::DEMAND)
            ->where('found', true)
            ->where('review_state', '<>', LegalDocumentFinding::REJECTED)
            ->orderBy('cited_page')
            ->orderBy('cited_line')
            ->limit(self::MOST_DEMANDS)
            ->get();

        if ($asked->isEmpty()) {
            return [];
        }

        $confirmed = $asked->every(static fn (LegalDocumentFinding $finding): bool => $finding->review_state === LegalDocumentFinding::CONFIRMED);
        $last = $asked->sortByDesc('reviewed_at')->first();

        return [
            'requested_action' => $asked->map(static fn (LegalDocumentFinding $finding): string => (string) $finding->quote)->implode("\n"),
            'requested_action_citation' => $asked
                ->map(static fn (LegalDocumentFinding $finding): string => self::place($finding->cited_page, $finding->cited_line))
                ->implode('; '),
            'requested_action_confidence' => self::DEMAND_CONFIDENCE,
        ] + ($confirmed ? [
            'requested_action_reviewed_by' => $last?->reviewed_by,
            'requested_action_reviewed_at' => $last?->reviewed_at,
        ] : []);
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $facts
     * @return array<string, mixed>
     */
    private function deadline(Collection $facts, ?string $receivedOn, ?string $issuedOn, ?int $jurisdictionId): array
    {
        $zone = self::zoneOf($jurisdictionId);
        $days = $this->ofKind($facts, LegalFactKey::DOCUMENT_DATE, ['response_due'])->unique(static fn (LegalEntityFact $fact): string => (string) $fact->value['date']);
        $periods = $this->ofKind($facts, LegalFactKey::DOCUMENT_PERIOD, ['response'])->unique(static fn (LegalEntityFact $fact): string => json_encode($fact->value, JSON_THROW_ON_ERROR));

        if ($days->count() > 1 || ($days->isEmpty() && $periods->count() > 1)) {
            return [];
        }

        /** @var LegalEntityFact|null $said */
        $said = $days->first() ?? $periods->first();

        if ($said === null) {
            return ['response_due_state' => CorrespondenceVocabulary::DEADLINE_UNKNOWN];
        }

        $columns = $days->isNotEmpty()
            ? [
                'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED,
                'response_due_at' => CarbonImmutable::parse((string) $said->value['date'], $zone)->startOfDay(),
                'response_due_zone' => $zone,
            ]
            : ResponseDeadline::fromPeriod(
                (int) $said->value['days'],
                (string) $said->value['day_type'],
                (string) $said->value['runs_from'],
                $receivedOn,
                $issuedOn,
                $zone,
                $jurisdictionId,
            );

        $counted = $columns['response_due_state'] === CorrespondenceVocabulary::DEADLINE_COMPUTED;

        // A person who confirmed the day has settled it. One who confirmed the period has not said
        // which day it ends on.
        $settled = $said->provenance === LegalFactKey::VERIFIED && $days->isNotEmpty();

        return $columns + [
            'response_due_citation' => self::place($said->cited_page, $said->cited_line),
            'response_due_confidence' => $counted && ($said->value['day_type'] ?? '') === 'unstated'
                ? ProposedValue::UNSURE
                : ($said->confidence === null ? null : (string) $said->confidence),
        ] + ($settled ? [
            'response_due_reviewed_by' => $said->verified_by,
            'response_due_reviewed_at' => $said->verified_at,
        ] : []);
    }

    /** @return Collection<int, LegalEntityFact> what was read off this paper and nobody has refused */
    private function facts(LegalDocument $paper): Collection
    {
        return LegalEntityFact::query()
            ->where('legal_document_id', $paper->id)
            ->whereNull('superseded_by_id')
            ->whereNull('rejected_at')
            ->orderBy('cited_page')
            ->orderBy('cited_line')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $facts
     * @param  list<string>  $kinds
     * @return Collection<int, LegalEntityFact>
     */
    private function ofKind(Collection $facts, string $key, array $kinds): Collection
    {
        return $facts
            ->filter(static fn (LegalEntityFact $fact): bool => $fact->fact_key === $key && in_array($fact->value['kind'] ?? '', $kinds, true))
            ->values();
    }

    /**
     * The one value of its kind, where the paper gives one.
     *
     * @param  Collection<int, LegalEntityFact>  $facts
     * @param  list<string>  $kinds
     */
    private function theOnly(Collection $facts, string $key, array $kinds, string $part): ?LegalEntityFact
    {
        $values = $this->ofKind($facts, $key, $kinds)->unique(static fn (LegalEntityFact $fact): string => (string) ($fact->value[$part] ?? ''));

        return $values->count() === 1 ? $values->first() : null;
    }

    private static function place(?int $page, ?int $line): string
    {
        return ($page === null ? '' : 'page '.$page.', ').'line '.(int) $line;
    }

    private static function day(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : CarbonImmutable::parse($value)->toDateString();
    }
}
