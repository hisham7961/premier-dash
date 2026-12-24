<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use JsonSerializable;

/**
 * One thing a quality check found, carrying every field V3 §30 asks a finding to carry.
 *
 * > *"For each finding show: connection; company; affected dataset; severity; evidence; affected
 * > metrics; suggested remediation; whether retry is available; last verification date."*
 *
 * Nine fields, all nine required, which is why they are constructor arguments rather than a
 * free-form array: a finding that reached a screen without its evidence or without the metrics it
 * affects is a finding a reader cannot act on, and the type system is a cheaper place to discover
 * that than the screen.
 *
 * ## The four states, and why a failed check is never one of the other three
 *
 * §30: *"Separate warnings, unknowns, confirmed discrepancies, and healthy checks. Do not convert a
 * failed check into a healthy result."* The distinction this draws is the whole point of the module:
 *
 * - {@see self::CONFIRMED} — the discrepancy was measured. Two numbers that should agree do not, or
 *   a required record is demonstrably absent.
 * - {@see self::WARNING} — something worth a look that is not proven wrong. An optional field Odoo
 *   does not expose is a warning: the figures that need it are unavailable, which is correct
 *   behaviour, not a defect.
 * - {@see self::UNKNOWN} — the check could not run. Odoo refused the integration user, the model is
 *   not installed, the verification has never been attempted. This is the state that makes the
 *   others trustworthy, because without it every unanswerable question would land in `healthy`.
 * - {@see self::HEALTHY} — looked at, and clean. Published explicitly so that an empty screen can
 *   be told apart from a screen nothing ran on.
 *
 * ## Severity is about the figures, not about the row count
 *
 * A thousand products with no cost is `HIGH` because gross profit is wrong for all of them; one
 * invoice with no lines is `MEDIUM` because one invoice's total is unexplained. Severity is set by
 * the check from what the condition does to the figures, never scaled by how many rows tripped it —
 * a hundred harmless findings must not outrank one that makes a margin wrong.
 */
final class Finding implements JsonSerializable
{
    /** Measured: two figures that should agree do not, or a required record is absent. */
    public const CONFIRMED = 'confirmed';

    /** Worth a look, not proven wrong. */
    public const WARNING = 'warning';

    /** The check could not run. Never folded into any other state. */
    public const UNKNOWN = 'unknown';

    /** Looked at, and clean. */
    public const HEALTHY = 'healthy';

    /** @var list<string> */
    public const STATES = [self::CONFIRMED, self::WARNING, self::UNKNOWN, self::HEALTHY];

    public const CRITICAL = 'critical';

    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    /** For a healthy check and for an unknown one: neither is a problem of a size. */
    public const NONE = 'none';

    /** @var list<string> */
    public const SEVERITIES = [self::CRITICAL, self::HIGH, self::MEDIUM, self::LOW, self::NONE];

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $detail
     * @param  array<string, mixed>  $evidence  the measurements the finding rests on
     * @param  list<string>  $affectedMetrics  registry metric ids this condition makes wrong or unavailable
     * @param  array{en: string, ar: string}  $remediation
     * @param  string|null  $link  the page of this platform the finding is put right on
     */
    public function __construct(
        public readonly string $check,
        public readonly string $state,
        public readonly string $severity,
        public readonly array $title,
        public readonly array $detail,
        public readonly string $dataset,
        public readonly array $evidence = [],
        public readonly array $affectedMetrics = [],
        public readonly array $remediation = ['en' => '', 'ar' => ''],
        public readonly bool $retryAvailable = false,
        public readonly ?string $retryAction = null,
        public readonly ?int $connectionId = null,
        public readonly ?string $connection = null,
        public readonly ?int $companyId = null,
        public readonly ?string $company = null,
        public readonly ?string $lastVerifiedAt = null,
        public readonly ?string $link = null,
        /**
         * Everybody the sentences or the evidence call by name, as `Insight::$named` says it. For what
         * is handed to a model, which gets a reference in place of each; no page needs it.
         *
         * @var list<array{kind: string, id: int|string, name: string}>
         */
        public readonly array $named = [],
    ) {}

    /**
     * The whole finding as plain data, for the cache.
     *
     * Every constructor argument, because a cache has to give every one of them back. Plain
     * arrays rather than the object: `config('cache.serializable_classes')` is `false`, so the
     * framework will not unserialize a class out of the cache — deliberately, so that a leaked
     * `APP_KEY` cannot be turned into a gadget chain. See `Insight::toCacheArray()`, which exists
     * for the same reason.
     *
     * `Tests\Feature\Quality\QualityCacheTest::every_field_of_a_finding_survives_the_cache()`
     * reflects over this constructor and fails if a parameter is missing from either direction.
     *
     * @return array<string, mixed>
     */
    public function toCacheArray(): array
    {
        return [
            'check' => $this->check,
            'state' => $this->state,
            'severity' => $this->severity,
            'title' => $this->title,
            'detail' => $this->detail,
            'dataset' => $this->dataset,
            'evidence' => $this->evidence,
            'affectedMetrics' => $this->affectedMetrics,
            'remediation' => $this->remediation,
            'retryAvailable' => $this->retryAvailable,
            'retryAction' => $this->retryAction,
            'connectionId' => $this->connectionId,
            'connection' => $this->connection,
            'companyId' => $this->companyId,
            'company' => $this->company,
            'lastVerifiedAt' => $this->lastVerifiedAt,
            'link' => $this->link,
            'named' => $this->named,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function fromCacheArray(array $row): self
    {
        return new self(
            check: (string) $row['check'],
            state: (string) $row['state'],
            severity: (string) $row['severity'],
            title: (array) $row['title'],
            detail: (array) $row['detail'],
            dataset: (string) $row['dataset'],
            evidence: (array) ($row['evidence'] ?? []),
            affectedMetrics: (array) ($row['affectedMetrics'] ?? []),
            remediation: (array) ($row['remediation'] ?? ['en' => '', 'ar' => '']),
            retryAvailable: (bool) ($row['retryAvailable'] ?? false),
            retryAction: $row['retryAction'] ?? null,
            connectionId: isset($row['connectionId']) ? (int) $row['connectionId'] : null,
            connection: $row['connection'] ?? null,
            companyId: isset($row['companyId']) ? (int) $row['companyId'] : null,
            company: $row['company'] ?? null,
            lastVerifiedAt: $row['lastVerifiedAt'] ?? null,
            link: $row['link'] ?? null,
            named: array_values((array) ($row['named'] ?? [])),
        );
    }

    /**
     * The same finding with a different list of affected metrics.
     *
     * For the checks whose cost depends on *which* record tripped them: a missing model takes
     * different figures with it depending on the model, so {@see QualityCheck::affectedMetrics()}
     * returns nothing for those and each finding names its own.
     *
     * @param  list<string>  $metrics
     */
    public function withMetrics(array $metrics): self
    {
        return new self(
            check: $this->check,
            state: $this->state,
            severity: $this->severity,
            title: $this->title,
            detail: $this->detail,
            dataset: $this->dataset,
            evidence: $this->evidence,
            affectedMetrics: $metrics,
            remediation: $this->remediation,
            retryAvailable: $this->retryAvailable,
            retryAction: $this->retryAction,
            connectionId: $this->connectionId,
            connection: $this->connection,
            companyId: $this->companyId,
            company: $this->company,
            lastVerifiedAt: $this->lastVerifiedAt,
            link: $this->link,
            named: $this->named,
        );
    }

    /** The same finding, opening the page of this platform it is put right on. */
    public function opens(string $link): self
    {
        return self::fromCacheArray([...$this->toCacheArray(), 'link' => $link]);
    }

    /**
     * The same finding, saying whom it calls by name.
     *
     * @param  list<array{kind: string, id: int|string, name: string}>  $named
     */
    public function naming(array $named): self
    {
        return self::fromCacheArray([...$this->toCacheArray(), 'named' => $named]);
    }

    /** Sorts worst first inside a state. */
    public function rank(): int
    {
        return match ($this->severity) {
            self::CRITICAL => 0,
            self::HIGH => 1,
            self::MEDIUM => 2,
            self::LOW => 3,
            default => 4,
        };
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'check' => $this->check,
            'state' => $this->state,
            'severity' => $this->severity,
            'title' => $this->title,
            'detail' => $this->detail,
            'connection_id' => $this->connectionId,
            'connection' => $this->connection,
            'company_id' => $this->companyId,
            'company' => $this->company,
            'dataset' => $this->dataset,
            'evidence' => $this->evidence,
            'affected_metrics' => $this->affectedMetrics,
            'remediation' => $this->remediation,
            'retry_available' => $this->retryAvailable,
            'retry_action' => $this->retryAction,
            'last_verified_at' => $this->lastVerifiedAt,
            'link' => $this->link,
        ];
    }
}
