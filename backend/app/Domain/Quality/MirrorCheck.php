<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use Illuminate\Support\Facades\DB;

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
    public function permission(): ?string
    {
        return null;
    }

    /** @return array{en: string, ar: string} */
    abstract protected function remediation(): array;

    /** Whether re-running something fixes this, and which route does it. */
    protected function retryAction(): ?string
    {
        return null;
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
            lastVerifiedAt: $lastVerifiedAt,
        );
    }

    /**
     * The most recent moment the mirror was written for these connections, as a verification date.
     *
     * A check over the mirror verifies the mirror as it stood when it was last written, so this is
     * the honest answer to §30's *"last verification date"* for every condition that reads it. A
     * condition with a verification of its own — completeness, reconciliation — overrides this with
     * the date of that run instead.
     *
     * @param  list<int>  $connectionIds
     */
    protected function mirrorWrittenAt(array $connectionIds): ?string
    {
        if ($connectionIds === []) {
            return null;
        }

        $at = DB::table('sync_checkpoints')
            ->whereIn('odoo_connection_id', $connectionIds)
            ->max('last_success_at');

        return $at === null ? null : (string) $at;
    }
}
