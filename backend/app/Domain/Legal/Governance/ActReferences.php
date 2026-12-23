<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Legal\LegalFactKey;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;

/**
 * Whether what a decision points at is there, and is the same company's.
 *
 * A particular that names a row is only worth its name while the row is what it says: a paper of
 * this company, a holding that was held on the day of the meeting, a mandate that can be ended.
 * Every lookup is by the entity named, so another company's paper reads as no such paper.
 */
final class ActReferences
{
    /** The kinds that let somebody bind the company, which run for a term and can be ended. */
    public const AUTHORITIES = [GovernanceActKind::SIGNATORY_AUTHORITY, GovernanceActKind::DELEGATION_OF_AUTHORITY];

    /**
     * @param  array<string, mixed>  $attributes  the act as submitted, or as stored
     * @param  ?LegalGovernanceAct  $existing  the draft it rewrites or records, whose papers are named already
     * @return list<string>
     */
    public static function problemsWith(int $entityId, array $attributes, ?LegalGovernanceAct $existing = null): array
    {
        $kind = (string) ($attributes['kind'] ?? '');
        $particulars = is_array($attributes['particulars'] ?? null) ? $attributes['particulars'] : [];
        $given = static fn (string $field): bool => ($attributes[$field] ?? null) !== null && $attributes[$field] !== '';
        $decidedOn = self::day($attributes['decided_on'] ?? null);

        return [
            ...self::documentProblems($entityId, $particulars['document_ids'] ?? null, (array) ($existing?->particulars['document_ids'] ?? [])),
            ...self::attendanceProblems($entityId, $particulars['attendance'] ?? null, $decidedOn),
            ...self::noticeProblems($particulars, $decidedOn),
            ...self::studyProblems($entityId, $particulars['study_id'] ?? null),
            ...self::placeProblems($particulars['target_jurisdiction'] ?? null),
            ...self::changeProblems($particulars['changes'] ?? null),
            // Who could sign on a day cannot be answered by a mandate that never says since when.
            ...(in_array($kind, self::AUTHORITIES, true) && ! $given('operative_from') ? ['missing:operative_from'] : []),
            ...($kind === GovernanceActKind::AUTHORITY_REVOCATION ? self::revocationProblems($entityId, $attributes, $given) : []),
            ...($kind === GovernanceActKind::LIFECYCLE_TRANSITION ? self::moveProblems($particulars) : []),
        ];
    }

    /**
     * What a decision says it changes, beside what the record says today.
     *
     * Written by the server when the decision is drafted, so that the before in it is the record's
     * and not somebody's memory of it. It is then signed with the rest.
     *
     * @param  array<string, mixed>  $particulars
     * @return array<string, mixed>
     */
    public static function withWhatItSaysNow(int $entityId, array $particulars): array
    {
        if (! is_array($particulars['changes'] ?? null) || ActField::problemsWith(GovernanceActKind::CONSTITUTIONAL_AMENDMENT, ['changes' => $particulars['changes']]) !== []) {
            return $particulars;
        }

        $entity = LegalEntity::query()->whereKey($entityId)->first();

        $particulars['changes'] = array_map(static fn (array $change): array => [
            'field' => $change['field'],
            'from' => $entity === null ? null : self::nowIn($entity, (string) $change['field']),
            'to' => trim((string) $change['to']),
        ], $particulars['changes']);

        return $particulars;
    }

    private static function nowIn(LegalEntity $entity, string $field): ?string
    {
        if ($field !== LegalFactKey::REGISTERED_ADDRESS) {
            return $entity->getAttribute($field) === null ? null : (string) $entity->getAttribute($field);
        }

        $address = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind(LegalFactKey::REGISTERED_ADDRESS)
            ->authoritative()->current()
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first();

        return $address === null ? null : (string) ($address->value['address'] ?? '');
    }

    /**
     * @param  array<int, mixed>  $before
     * @return list<string>
     */
    private static function documentProblems(int $entityId, mixed $ids, array $before): array
    {
        if (! is_array($ids) || $ids === []) {
            return [];
        }

        $ids = array_values(array_unique(array_filter($ids, is_int(...))));

        return LegalDocument::query()->openToWhoeverAsks(array_filter($before, is_int(...)))
            ->where('legal_entity_id', $entityId)->whereKey($ids)->count() === count($ids)
            ? []
            : ['unknown:document_ids'];
    }

    /** @return list<string> */
    private static function attendanceProblems(int $entityId, mixed $attendance, ?string $on): array
    {
        $ids = is_array($attendance)
            ? array_values(array_filter(array_map(static fn (mixed $row): mixed => is_array($row) ? ($row['holding_id'] ?? null) : null, $attendance), is_int(...)))
            : [];

        if ($ids === []) {
            return [];
        }

        if (count(array_unique($ids)) !== count($ids)) {
            // One holding stands once. Twice would be represented twice.
            return ['twice:attendance'];
        }

        $holdings = static fn () => LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)->ofKind(LegalFactKey::SHAREHOLDER)->authoritative()
            ->whereNull('withdrawn_at')->whereKey($ids);

        return match (true) {
            $holdings()->count() !== count($ids) => ['unknown:attendance'],
            $on !== null && $holdings()->effectiveOn($on)->count() !== count($ids) => ['not_a_holder_that_day:attendance'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $particulars
     * @return list<string>
     */
    private static function noticeProblems(array $particulars, ?string $on): array
    {
        $notice = ActField::dateIn($particulars, 'notice_on');

        return $notice !== null && $on !== null && $notice > $on ? ['out_of_order:notice_on'] : [];
    }

    /** @return list<string> */
    private static function studyProblems(int $entityId, mixed $id): array
    {
        return ! is_int($id) || ExpansionStudy::query()->where('legal_entity_id', $entityId)->whereKey($id)->exists()
            ? []
            : ['unknown:study_id'];
    }

    /** @return list<string> */
    private static function placeProblems(mixed $code): array
    {
        return ! is_string($code) || $code === '' || Jurisdiction::query()->where('code', $code)->exists()
            ? []
            : ['unknown:target_jurisdiction'];
    }

    /** @return list<string> */
    private static function changeProblems(mixed $changes): array
    {
        $fields = is_array($changes) ? array_filter(array_map(static fn (mixed $row): mixed => is_array($row) ? ($row['field'] ?? null) : null, $changes), is_string(...)) : [];

        return count(array_unique($fields)) === count($fields) ? [] : ['twice:changes'];
    }

    /**
     * What ends an authority names the one it ends, and says from when.
     *
     * @param  array<string, mixed>  $attributes
     * @param  \Closure(string): bool  $given
     * @return list<string>
     */
    private static function revocationProblems(int $entityId, array $attributes, \Closure $given): array
    {
        if (! $given('supersedes_act_id')) {
            return ['missing:supersedes_act_id'];
        }

        $ended = LegalGovernanceAct::query()->where('legal_entity_id', $entityId)->whereKey((int) $attributes['supersedes_act_id'])->first();

        return [
            // One that is not here is reported with the act's other relatives.
            ...($ended !== null && ! in_array((string) $ended->kind, self::AUTHORITIES, true) ? ['not_an_authority:supersedes_act_id'] : []),
            ...($given('operative_from') || $given('decided_on') ? [] : ['missing:operative_from']),
        ];
    }

    /**
     * @param  array<string, mixed>  $particulars
     * @return list<string>
     */
    private static function moveProblems(array $particulars): array
    {
        $from = $particulars['from_status'] ?? null;

        return is_string($from) && $from === ($particulars['to_status'] ?? null) ? ['it_already_stands_so:to_status'] : [];
    }

    private static function day(mixed $given): ?string
    {
        return match (true) {
            $given instanceof \DateTimeInterface => $given->format('Y-m-d'),
            is_string($given) && preg_match('/^\d{4}-\d{2}-\d{2}/', $given) === 1 => substr($given, 0, 10),
            default => null,
        };
    }
}
