<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The places a year of figures puts things in, for the companies in view, the days, the currency and the
 * rights of one reader, until a record of their account, a rate or a setting changes.
 *
 * To put products in their order, every line of a year is added up, and the order does not change with the
 * page of the list that is looked at.
 */
final class KeptRanking
{
    /** Upper bound only: what it was read from moves the key at once. */
    private const SECONDS = 900;

    /**
     * @param  string  $what  the question
     * @param  Closure(): array{array<string, mixed>, bool}  $read  the answer in plain values, and whether it is one to keep
     * @return array<string, mixed>
     */
    public function remember(string $what, MetricContext $context, ?User $reader, Closure $read): array
    {
        $permissions = $reader?->authorityOnRecord() ?? [];
        sort($permissions);

        $key = 'ranking:'.$what.':v'.KpiCacheVersion::ofCompanies($context->companyIds).':m'.MetricRegistry::version()
            .':'.$context->fingerprint(substr(hash('sha256', implode(',', $permissions)), 0, 12));
        $kept = Cache::get($key);

        if (is_array($kept)) {
            return $kept;
        }

        [$answer, $keep] = $read();

        if ($keep) {
            Cache::put($key, $answer, self::SECONDS);
        }

        return $answer;
    }
}
