<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Operations\PaidWithoutUse;
use App\Domain\Enterprise\Operations\Standing;
use App\Domain\Enterprise\Operations\WhatStandsOut;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What the center sees at a company that could be better and nobody follows yet, for this reader. It is a question: a person
 * begins the improvement, or leaves it. What was tried and dropped before is asked again, for it may be another time now.
 */
final readonly class Ideas
{
    /** What of the work itself is told as something to improve. A target that is missed is work for whoever answers for it. */
    private const array OF_WORK = [Standing::LATE, Standing::WAITING, Standing::DONE_AGAIN];

    public function __construct(private WhatStandsOut $work) {}

    /** @return list<array{cause: string, about: string, area: string, title: Said, begins: string}> */
    public function of(LegalEntity $company, DateRange $days, User $reader): array
    {
        $found = [];

        foreach (PaidWithoutUse::of([(int) $company->id], $reader) as $one) {
            $found[] = [Causes::PAID_WITHOUT_USE, $one['key'], 'technology', Said::of('enterprise_assure.as_told', ['what' => $one['what']])];
        }

        foreach ($this->work->in($company, $days, $reader) as $one) {
            in_array($one->kind, self::OF_WORK, true) && $found[] = [Causes::SLOW, $one->key, 'excellence', $one->said];
        }

        $followed = array_flip(EnterpriseImprovement::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereNull('ended_at')->pluck('cause_key')->all());

        return array_values(array_map(static fn (array $one): array => [
            'cause' => $one[0], 'about' => $one[1], 'area' => $one[2], 'title' => $one[3],
            'begins' => '/enterprise/excellence/improvements/new?'.http_build_query(['entity' => (int) $company->id, 'cause' => $one[0], 'about' => $one[1], 'area' => $one[2], 'title' => mb_substr($one[3]->in(app()->getLocale() === 'ar' ? 'ar' : 'en'), 0, 200)], '', '&', PHP_QUERY_RFC3986),
        ], array_filter($found, static fn (array $one): bool => ! isset($followed[$one[0].'|'.Causes::about($one[1])]))));
    }
}
