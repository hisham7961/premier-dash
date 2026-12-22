<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `expansion_studies`.
 *
 * A study is replayed, so {@see self::replay()} reads a stored row against the catalogue as it now
 * stands and reports everything that would stop a comparison being worked out from it. A study that
 * cannot be replayed says so with the reason; it is never run with a quiet hole.
 *
 * ## It writes nothing that exists
 *
 * Nothing here writes outside `expansion_studies`. A study is a question about a company that may
 * never be formed, and the moment it could change one that has been, the owner's register of what
 * they own would stop being a record and start being a draft.
 */
final class StudyLibrary
{
    /**
     * Save a study, or a new version of one. It holds the question and no answer.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ExpansionStudy|null, 1: list<string>}
     */
    public function save(array $attributes, User $by): array
    {
        $problems = [];

        foreach (['title', 'title_ar'] as $field) {
            if (! is_string($attributes[$field] ?? null) || trim((string) $attributes[$field]) === '') {
                $problems[] = 'missing:'.$field;
            }
        }

        $currency = mb_strtoupper(trim((string) ($attributes['reporting_currency'] ?? '')));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            /*
             * Three letters, and deliberately NOT checked against what this installation has
             * synchronised. A study may name a currency no company of this business trades in yet,
             * which is rather the point of expanding — and the comparison refuses a cell it cannot
             * convert rather than refusing the question.
             */
            $problems[] = 'malformed:reporting_currency';
        }

        $profile = ExpansionProfile::fromArray(is_array($attributes['profile'] ?? null) ? $attributes['profile'] : []);
        $problems = [...$problems, ...array_map(static fn (string $p): string => 'profile.'.$p, $profile->problems)];

        [$jurisdictions, $jurisdictionProblems] = $this->jurisdictions($attributes['jurisdiction_ids'] ?? []);
        $problems = [...$problems, ...$jurisdictionProblems];

        $entityId = $attributes['legal_entity_id'] ?? null;

        if ($entityId !== null && ! LegalEntity::query()->whereKey((int) $entityId)->exists()) {
            // Out of scope or absent: the same answer either way, because saying which would tell a
            // reader that an entity they may not see exists.
            $problems[] = 'legal_entity_not_found';
        }

        $revises = $attributes['revises_id'] ?? null;

        if ($revises !== null) {
            $problems = [...$problems, ...$this->cannotRevise((int) $revises, $entityId === null ? null : (int) $entityId, $by)];
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $row = [
            'legal_entity_id' => $entityId === null ? null : (int) $entityId,
            'revises_id' => $revises === null ? null : (int) $revises,
            'title' => trim((string) $attributes['title']),
            'title_ar' => trim((string) $attributes['title_ar']),
            'profile' => $profile->toArray(),
            'jurisdiction_ids' => $jurisdictions,

            // The catalogue this question was written against, stamped by the server. Not settable:
            // a study claiming a version it was not written against is a study that will be replayed
            // under rules it never saw.
            'definition_version' => ExpansionStudyVersion::CURRENT,
            'reporting_currency' => $currency,
            'created_by' => $by->id,
            'recorded_at' => CarbonImmutable::now(),
        ];

        try {
            // In its own transaction, so that losing the race leaves the caller's intact.
            return [DB::transaction(static fn (): ExpansionStudy => ExpansionStudy::query()->create($row)), []];
        } catch (UniqueConstraintViolationException) {
            // Somebody else changed the same study between the check above and here.
            return [null, ['a_later_version_exists']];
        }
    }

    /**
     * Every version of a study this reader may open, oldest first, with what each one changed.
     *
     * @return list<array{study: ExpansionStudy, version: int, changed: list<string>}>
     */
    public function versionsOf(ExpansionStudy $study): array
    {
        $chain = [$study->id => $study];

        // Read link by link: a study is changed a handful of times. Each step goes through the
        // model's scope, so a version this reader may not open ends the walk.
        for ($at = $study; $at->revises_id !== null && ! isset($chain[$at->revises_id]);) {
            $at = ExpansionStudy::query()->with('author:id,name')->find($at->revises_id);

            if (! $at instanceof ExpansionStudy) {
                break;
            }

            $chain = [$at->id => $at] + $chain;
        }

        for ($at = $study; ($next = ExpansionStudy::query()->with('author:id,name')->where('revises_id', $at->id)->first()) !== null;) {
            if (isset($chain[$next->id])) {
                break;
            }

            $chain[$next->id] = $at = $next;
        }

        $versions = [];
        $before = null;

        foreach (array_values($chain) as $position => $row) {
            $versions[] = [
                'study' => $row,
                'version' => $position + 1,
                'changed' => $before === null ? [] : self::changedBetween($before, $row),
            ];
            $before = $row;
        }

        return $versions;
    }

    /**
     * Which version each study is, for every study this reader may open.
     *
     * @return array<int, int>
     */
    public function versionNumbers(): array
    {
        $before = ExpansionStudy::query()->pluck('revises_id', 'id')->all();
        $numbers = [];

        foreach (array_keys($before) as $id) {
            $seen = [];

            for ($at = $id; $at !== null && array_key_exists($at, $before) && ! isset($seen[$at]); $at = $before[$at]) {
                $seen[$at] = true;
            }

            $numbers[$id] = count($seen);
        }

        return $numbers;
    }

    /** @return list<string> */
    private static function changedBetween(ExpansionStudy $before, ExpansionStudy $after): array
    {
        $asked = static fn (ExpansionStudy $study): array => [
            'title' => [$study->title, $study->title_ar],
            'jurisdiction_ids' => $study->jurisdictionIds(),
            'reporting_currency' => (string) $study->reporting_currency,
            ...ExpansionProfile::fromArray(is_array($study->profile) ? $study->profile : [])->toArray(),
        ];

        [$old, $new] = [$asked($before), $asked($after)];

        return array_values(array_filter(
            array_unique([...array_keys($old), ...array_keys($new)]),
            static fn (string $field): bool => ($old[$field] ?? null) !== ($new[$field] ?? null),
        ));
    }

    /**
     * Why this person may not replace that study with this one, or nothing.
     *
     * @return list<string>
     */
    private function cannotRevise(int $id, ?int $entityId, User $by): array
    {
        $original = ExpansionStudy::query()->find($id);

        if (! $original instanceof ExpansionStudy) {
            return ['study_to_revise_not_found'];
        }

        $originalEntity = $original->legal_entity_id === null ? null : (int) $original->legal_entity_id;

        if ($originalEntity !== $entityId) {
            // Another subject has other readers. Moving a study between companies would show one
            // company's question to people who only reach the other.
            return ['a_revision_keeps_its_subject'];
        }

        if ($originalEntity === null && (int) $original->created_by !== (int) $by->id) {
            // It is readable by its author alone, and a version written by somebody else would be
            // one its author could not open.
            return ['only_its_author_may_revise_it'];
        }

        return $original->revisedBy()->exists() ? ['a_later_version_exists'] : [];
    }

    /**
     * Read a stored study back, reporting everything that would stop it being computed.
     *
     * @return array{study: ExpansionStudy, profile: ExpansionProfile, jurisdictions: list<int>, problems: list<string>, runnable: bool}
     */
    public function replay(ExpansionStudy $study): array
    {
        $problems = [];

        if (! $study->isReplayable()) {
            /*
             * Written against a catalogue this platform no longer replays. Not a broken row: the
             * question is still readable and is still what the owner typed, and that is exactly why
             * no comparison may be published from it until somebody looks.
             */
            $problems[] = 'definition_version_no_longer_replayable:'.$study->definition_version;
        }

        $profile = ExpansionProfile::fromArray(is_array($study->profile) ? $study->profile : []);
        $problems = [...$problems, ...array_map(static fn (string $p): string => 'profile.'.$p, $profile->problems)];

        $stored = $study->jurisdictionIds();
        $present = Jurisdiction::query()->whereIn('id', $stored)->pluck('id')->map(intval(...))->all();

        foreach ($stored as $id) {
            if (! in_array($id, $present, true)) {
                /*
                 * A jurisdiction the study named and the platform no longer holds. Named rather
                 * than dropped: a comparison quietly missing a column is a comparison that answers
                 * a different question from the one asked, and the column that went is the one the
                 * owner may have been most interested in.
                 */
                $problems[] = 'jurisdiction_is_gone:'.$id;
            }
        }

        if (count($present) < 2) {
            $problems[] = 'fewer_than_two_jurisdictions_remain';
        }

        return [
            'study' => $study,
            'profile' => $profile,
            'jurisdictions' => array_values(array_filter($stored, static fn (int $id): bool => in_array($id, $present, true))),
            'problems' => array_values(array_unique($problems)),
            'runnable' => $problems === [],
        ];
    }

    /**
     * The jurisdictions a study may compare.
     *
     * Read through the model rather than trusted from the request, and de-duplicated in the order
     * they were written: the order is part of the question — an owner comparing three places has
     * put the one they are minded towards first — and a sort would lose it.
     *
     * @return array{0: list<int>, 1: list<string>}
     */
    private function jurisdictions(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [[], ['malformed:jurisdiction_ids']];
        }

        $ids = array_values(array_unique(array_map(intval(...), array_filter($raw, 'is_numeric'))));

        if (count($ids) < 2) {
            // R19.3 asks for a matrix over two or more. One jurisdiction is a profile, not a study.
            return [$ids, ['fewer_than_two_jurisdictions']];
        }

        $known = Jurisdiction::query()->whereIn('id', $ids)->pluck('id')->map(intval(...))->all();
        $problems = [];

        foreach ($ids as $id) {
            if (! in_array($id, $known, true)) {
                $problems[] = 'jurisdiction_not_found:'.$id;
            }
        }

        return [$ids, $problems];
    }
}
