<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\CalculationArtifact;
use App\Models\User;
use DateTimeInterface;
use LogicException;

/**
 * Where a calculation is kept once somebody has relied on it.
 *
 * An approval says who agreed to a set of figures. This is the set of figures. It is stored under
 * the question it answers: asking again finds the same bytes, and anything that changes the
 * question (another rule version, a later reading of the books, new metric definitions) or the
 * answer stores another row beside it. Nothing is ever overwritten.
 *
 * Shared on purpose. A close uses it today; any report that has to be reproduced later can.
 */
final class CalculationArtifacts
{
    /**
     * Store an answer, or hand back the one already stored for the same question.
     *
     * @param  list<string>  $metricIds  every declared metric the answer reads
     * @param  array{company_id: ?int, legal_entity_id: ?int}|int  $book  a company's number, or the two columns that say whose books these are
     * @param  string  $scope  digest of the scope it was computed over
     * @param  string  $engineVersion  version of the metric definitions
     * @param  array<string, mixed>  $rulePackVersions
     * @param  array<string, mixed>  $payload  no floats and no objects
     * @param  array<string, mixed>  $inputs
     * @param  array<string, list<int|string>>  $recordReferences  source model to the ids relied on
     */
    public function keep(
        string $kind,
        array|int $book,
        string $subject,
        array $metricIds,
        string $scope,
        string $engineVersion,
        array $rulePackVersions,
        ?DateTimeInterface $asOf,
        array $payload,
        array $inputs = [],
        array $recordReferences = [],
        ?User $by = null,
    ): CalculationArtifact {
        $whose = self::whose($book);
        $key = self::key($kind, $book, $subject, $metricIds, $scope, $engineVersion, $rulePackVersions, $asOf);
        $bytes = CanonicalJson::encode($payload);
        $digest = hash('sha256', $bytes);

        // Insert first and read second, so two people asking at once end with one row.
        CalculationArtifact::query()->insertOrIgnore([
            ...$whose,
            'kind' => $kind,
            'subject' => $subject,
            'artifact_key' => $key,
            'metric_ids' => json_encode($metricIds, JSON_THROW_ON_ERROR),
            'scope_fingerprint' => $scope,
            'engine_version' => $engineVersion,
            'rule_pack_versions' => CanonicalJson::encode($rulePackVersions),
            'as_of' => $asOf?->format(DateTimeInterface::ATOM),
            'payload' => $bytes,
            'payload_digest' => $digest,
            'inputs' => CanonicalJson::encode($inputs),
            'record_references' => CanonicalJson::encode($recordReferences),
            'created_by' => $by?->id,
            'created_at' => now()->toIso8601String(),
        ]);

        $stored = CalculationArtifact::query()
            ->where($whose)
            ->where('artifact_key', '=', $key)
            ->where('payload_digest', '=', $digest)
            ->first();

        if (! $stored instanceof CalculationArtifact) {
            throw new LogicException('A calculation was stored outside the companies this request may reach.');
        }

        return $stored;
    }

    /**
     * The artifact holding exactly these bytes, for a subject, or nothing.
     *
     * @param  array{company_id: ?int, legal_entity_id: ?int}|int  $book
     */
    public function holding(array|int $book, string $subject, string $payloadDigest): ?CalculationArtifact
    {
        return CalculationArtifact::query()
            ->where(self::whose($book))
            ->where('subject', '=', $subject)
            ->where('payload_digest', '=', $payloadDigest)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array{company_id: ?int, legal_entity_id: ?int}|int  $book
     * @param  list<string>  $metricIds
     * @param  array<string, mixed>  $rulePackVersions
     */
    public static function key(
        string $kind,
        array|int $book,
        string $subject,
        array $metricIds,
        string $scope,
        string $engineVersion,
        array $rulePackVersions,
        ?DateTimeInterface $asOf,
    ): string {
        sort($metricIds);

        return CanonicalJson::digest([
            'kind' => $kind,
            // Of a company what it always said, so that nothing already stored has another key.
            ...array_filter(self::whose($book), static fn (?int $id): bool => $id !== null),
            'subject' => $subject,
            'metric_ids' => $metricIds,
            'scope' => $scope,
            'engine_version' => $engineVersion,
            'rule_pack_versions' => $rulePackVersions,
            'as_of' => $asOf?->getTimestamp(),
        ]);
    }

    /**
     * What a row says of whose books they are. One of the two is always empty, and is asked for as empty.
     *
     * @param  array{company_id: ?int, legal_entity_id: ?int}|int  $book
     * @return array{company_id: ?int, legal_entity_id: ?int}
     */
    private static function whose(array|int $book): array
    {
        return is_int($book) ? ['company_id' => $book, 'legal_entity_id' => null] : $book;
    }
}
