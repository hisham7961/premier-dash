<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Domain\Analytics\Support\AccountInWords;
use App\Domain\Analytics\Support\ProvenanceLine;
use Carbon\CarbonImmutable;

/**
 * What every check that reads the mirror shares: how it builds a finding about itself.
 *
 * Not an abstraction over the questions — those are all different — but over the nine fields each
 * answer has to carry. A check calls {@see self::confirmed()}, {@see self::warning()},
 * {@see self::unknown()} or {@see self::clean()} and the dataset, the metrics, the remediation and
 * the retry action come from the check's own declarations rather than being repeated at every call
 * site, where one of them would eventually be forgotten.
 */
abstract class MirrorCheck implements QualityCheck
{
    /** @var array<int, string> when each account asked about was last read */
    private array $readAt = [];

    public function permission(): ?string
    {
        return null;
    }

    /** For a check whose findings are kept ({@see KeptForItsAccount}): most rest on nothing but the records. */
    public function restsOn(): string
    {
        return '';
    }

    /** @return array{en: string, ar: string} */
    abstract protected function remediation(): array;

    /** Whether re-running something fixes this, and which route does it. */
    protected function retryAction(): ?string
    {
        return null;
    }

    /** $finding with the page its account is read again from, where nothing but another reading settles it. */
    protected function settledByReading(Finding $finding): Finding
    {
        return $finding->connectionId === null
            ? $finding
            : $finding->opens('/admin/sync?connection='.$finding->connectionId);
    }

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $detail
     * @param  array<string, mixed>  $evidence
     */
    protected function confirmed(
        string $severity,
        array $title,
        array $detail,
        array $evidence = [],
        ?int $connectionId = null,
        ?string $connection = null,
        ?int $companyId = null,
        ?string $company = null,
        ?string $lastVerifiedAt = null,
    ): Finding {
        return $this->make(Finding::CONFIRMED, $severity, $title, $detail, $evidence,
            $connectionId, $connection, $companyId, $company, $lastVerifiedAt);
    }

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $detail
     * @param  array<string, mixed>  $evidence
     */
    protected function warning(
        string $severity,
        array $title,
        array $detail,
        array $evidence = [],
        ?int $connectionId = null,
        ?string $connection = null,
        ?int $companyId = null,
        ?string $company = null,
        ?string $lastVerifiedAt = null,
    ): Finding {
        return $this->make(Finding::WARNING, $severity, $title, $detail, $evidence,
            $connectionId, $connection, $companyId, $company, $lastVerifiedAt);
    }

    /**
     * @param  array{en: string, ar: string}  $detail  why it could not be checked
     * @param  array<string, mixed>  $evidence
     */
    protected function unknown(
        array $detail,
        array $evidence = [],
        ?int $connectionId = null,
        ?string $connection = null,
        ?int $companyId = null,
        ?string $company = null,
    ): Finding {
        return $this->make(
            Finding::UNKNOWN,
            Finding::NONE,
            [
                'en' => $this->label().' could not be checked',
                'ar' => 'تعذّر فحص '.$this->labelAr(),
            ],
            $detail,
            $evidence,
            $connectionId,
            $connection,
            $companyId,
            $company,
            null,
        );
    }

    /**
     * @param  array{en: string, ar: string}|null  $detail  what was looked at, where saying so helps
     * @param  array<string, mixed>  $evidence
     */
    protected function clean(?array $detail = null, array $evidence = [], ?string $lastVerifiedAt = null): Finding
    {
        return $this->make(
            Finding::HEALTHY,
            Finding::NONE,
            [
                'en' => $this->label().': nothing found',
                'ar' => $this->labelAr().': لم يُعثر على شيء',
            ],
            $detail ?? [
                'en' => 'Checked, and every record in scope passed.',
                'ar' => 'فُحص، واجتاز كل سجل ضمن النطاق.',
            ],
            $evidence,
            null,
            null,
            null,
            null,
            $lastVerifiedAt,
        );
    }

    /**
     * What a step of the synchronisation reads, called what an alert and the page about it call it. The
     * step's own name stands in the evidence, for whoever has to look it up.
     *
     * @return array{en: string, ar: string}
     */
    protected static function called(string $step): array
    {
        return AccountInWords::dataset($step);
    }

    /**
     * A moment out of a table, with its zone. Without one a client takes it for a time of its own, and
     * says of a reading at noon that it was made in the morning.
     */
    protected static function moment(mixed $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse((string) $at)->toIso8601String();
    }

    /** The condition in words, for the titles this class writes. */
    abstract protected function label(): string;

    abstract protected function labelAr(): string;

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $detail
     * @param  array<string, mixed>  $evidence
     */
    private function make(
        string $state,
        string $severity,
        array $title,
        array $detail,
        array $evidence,
        ?int $connectionId,
        ?string $connection,
        ?int $companyId,
        ?string $company,
        ?string $lastVerifiedAt,
    ): Finding {
        $retry = $this->retryAction();
        // A finding about one account carries the date of that account. The oldest of all in scope
        // would call a mirror old that was read this morning.
        $verifiedAt = $connectionId !== null && in_array($lastVerifiedAt, $this->readAt, true)
            ? $this->readAt[$connectionId] ?? null
            : $lastVerifiedAt;

        return new Finding(
            check: $this->key(),
            state: $state,
            severity: $severity,
            title: $title,
            detail: $detail,
            dataset: $this->dataset(),
            evidence: $evidence,
            affectedMetrics: $this->affectedMetrics(),
            remediation: $this->remediation(),
            retryAvailable: $retry !== null,
            retryAction: $retry,
            connectionId: $connectionId,
            connection: $connection,
            companyId: $companyId,
            company: $company,
            // Straight from the table it carries no zone, and a client would take it for its own.
            lastVerifiedAt: in_array($verifiedAt, [null, ''], true) ? null : CarbonImmutable::parse($verifiedAt)->toIso8601String(),
        );
    }

    /**
     * When the mirror of these connections was last read, as a verification date: of the one that is
     * furthest behind.
     *
     * A check over the mirror verifies the mirror as it stood when it was last written, so this is
     * the honest answer to §30's *"last verification date"* for every condition that reads it. The
     * newest of several would say of all of them what is true of one. A condition with a verification
     * of its own — completeness, reconciliation — overrides this with the date of that run instead.
     *
     * @param  list<int>  $connectionIds
     */
    protected function mirrorWrittenAt(array $connectionIds): ?string
    {
        $this->readAt = array_map(
            static fn (CarbonImmutable $at): string => $at->toIso8601String(),
            ProvenanceLine::readAt($connectionIds),
        );

        return $this->readAt === [] ? null : min($this->readAt);
    }
}
