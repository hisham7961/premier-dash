<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Trust;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Trust\TrustMoved;
use App\Domain\Enterprise\Views\Kept\WhatMoved;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Trust\Trust;
use App\Domain\Fabric\Trust\TrustRead;
use App\Domain\Quality\SourceReadiness;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Answers the quality page out of what the pages of trust say, so that the two never tell a different number. */
final readonly class WhatSourcesLack implements SourceReadiness
{
    private const array BY_LIMITS = ['standing' => ['late', 'halted', 'never_read', 'broke_off'], 'holes' => ['holes', 'short_of_the_agreed'], 'refused' => ['refused_rows'], 'conflicts' => ['conflicts'], 'no_authority' => ['usual_not_approved'], 'shape' => ['field_gone', 'unknown_words', 'unusual_days']];

    public function __construct(private Trust $trust, private SaysWhatAgrees $agrees, private LegalEntityContext $entities, private EnterpriseSwitch $switch) {}

    public function isAsked(): bool
    {
        return $this->switch->isOn() && DB::table('connect_sources')->exists();
    }

    public function lacking(User $reader, array $companyIds): array
    {
        return ReadOnce::of('what sources lack for '.$reader->id.' of '.implode(',', $companyIds), function () use ($reader, $companyIds): array {
            $open = array_values(array_filter(OpenCompanies::of($reader, SourceReadiness::PERMISSION), static fn (int $one): bool => ($books = CompanyAuthority::companiesBehind($one)) === [] || array_intersect($books, $companyIds) !== []));

            return $open === [] ? [] : $this->entities->runOverThese($reader, $open, fn (): array => $this->told($open));
        });
    }

    public function fingerprint(): string
    {
        return md5(WhatMoved::said((new TrustMoved)->mark(DB::table('connect_sources')->whereNotNull('legal_entity_id')->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all(), []))
            .DB::table('connect_sources')->selectRaw("concat(count(*), '/', max(updated_at), '/', (select max(updated_at) from connect_streams), '/', (select concat(count(*), max(updated_at)) from connect_refused where state = 'open')) as mark")->value('mark'));
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array<string, mixed>>
     */
    private function told(array $companies): array
    {
        $read = $this->trust->over($companies);
        $unassigned = DB::table('connect_sources')->whereIn('held_by', $companies)->whereNull('legal_entity_id')->where('state', 'found')->groupBy('held_by')->selectRaw('held_by, count(*) as many')->pluck('many', 'held_by');

        return LegalEntity::query()->whereKey($companies)->orderBy('id')->get()->map(function (LegalEntity $one) use ($read, $unassigned): array {
            $id = (int) $one->id;
            $its = $read[$id] ?? [];
            $many = static fn (array $limits): int => array_sum(array_map(static fn (TrustRead $set): int => array_sum(array_intersect_key($set->limits, array_flip($limits))), $its));

            return [
                'id' => $id, 'name' => $one->displayName('en'), 'name_ar' => $one->displayName('ar'), 'is_read' => $its !== [] || isset($unassigned[$id]),
                'found' => ['no_company' => (int) ($unassigned[$id] ?? 0), ...array_map($many, self::BY_LIMITS), 'no_evidence' => $this->agrees->withoutEvidence($id)],
                'at' => [
                    ...array_fill_keys(['no_company', 'standing', 'holes', 'refused'], '/enterprise/integrations?entity='.$id), ...array_fill_keys(['conflicts', 'shape'], '/enterprise/questions?entity='.$id),
                    'no_authority' => '/enterprise/authority?entity='.$id, 'no_evidence' => '/enterprise/data?view=data.trust&entity='.$id,
                ],
            ];
        })->all();
    }
}
