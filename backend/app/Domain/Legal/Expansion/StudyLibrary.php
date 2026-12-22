<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The only writer of `expansion_studies` — V4 §19 R19.1, R19.20.
 *
 * Every method answers `[$thing, $problems]`, like the rest of this module. What this adds to the
 * pattern is a second reading: a study is replayed, so {@see self::replay()} re-reads a stored row
 * against the catalogue AS IT NOW STANDS and reports everything that would stop a comparison being
 * computed from it — a withdrawn dimension, a jurisdiction whose pack has gone, a profile field that
 * no longer parses. A study that cannot be replayed is reported unrunnable WITH the reason, never
 * run with a quiet hole.
 *
 * ## It writes nothing that exists
 *
 * R19.20: *"creating or running a study writes nothing to a registered legal entity, to `companies`,
 * or to any Odoo-mirrored table."* Nothing here writes outside `expansion_studies`, and nothing it
 * reads is writable from here: a jurisdiction is read to check it is coverable, a legal entity is
 * read to check the author may use it, and both are read through their own scoped models.
 *
 * That is the whole of what a study may do to the rest of the platform, and it is worth stating as a
 * rule rather than as an observation about the current code: an expansion study is a question about
 * a company that may never be formed, and the moment it can change a company that HAS been formed,
 * the owner's register of what they actually own stops being a record and starts being a draft.
 */
final class StudyLibrary
{
    /**
     * Save a study. It holds the question and no answer.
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

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        /** @var ExpansionStudy $study */
        $study = ExpansionStudy::query()->create([
            'legal_entity_id' => $entityId === null ? null : (int) $entityId,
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
        ]);

        return [$study, []];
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

        if (count($ids) !== count(array_filter($raw, 'is_numeric'))) {
            // Duplicates are not an error: a reader pasting a list twice means one comparison, and
            // the de-duplication above has already said so.
        }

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
