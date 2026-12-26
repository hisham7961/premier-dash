<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LastOnTheTrail;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Books\Completeness;
use App\Domain\Legal\Books\MonthStanding;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tower\DutiesInScope;
use App\Domain\Legal\Tower\StandingOfEach;
use App\Domain\Legal\Tower\TowerScope;
use App\Domain\Quality\LegalReadiness;
use App\Http\Support\OwnBooksDoor;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalExchangeRateList;
use App\Models\LegalModuleSwitch;
use App\Models\LegalRuleVersion;
use App\Models\User;

/** The gaps of the legal records for the data quality page, as the control tower reads them. */
final class WhatRecordsLack implements LegalReadiness
{
    /** @var array<string, array<string, mixed>> read once for each reader and what they have in view */
    private array $read = [];

    public function __construct(private readonly ControlTower $tower, private readonly LegalEntityContext $entities) {}

    public function lacking(User $reader, array $companyIds): array
    {
        $lacking = $this->read[$this->entities->cacheFingerprint().'/'.$reader->id] ??= $this->tower->lacking($reader);
        $changes = $lacking['changes'];

        return [
            'companies' => array_values(array_map(static fn (array $one): array => [...self::told($one), 'books' => self::books($reader, $one['id'])], array_filter(
                $lacking['companies'],
                // Books in other accounts are another page's. A company without any is on every page.
                static fn (array $one): bool => $one['books'] === [] || array_intersect($one['books'], $companyIds) !== [],
            ))),
            'changes' => [
                'waiting' => $changes->isAvailable() ? (int) $changes->meta['waiting'] : null,
                'because' => $changes->isAvailable() ? null : ['en' => (string) $changes->detail, 'ar' => (string) $changes->detailAr],
                'link' => '/legal/sources',
            ],
        ];
    }

    public function fingerprint(): string
    {
        $ids = $this->entities->ids();

        // Every request that changes a legal record leaves one entry naming the company. One that decides on a
        // rule, on rates an authority published or on a part of the centre for everybody names none. What a job
        // finds out by itself waits for the answer to grow old, as everything on that page does.
        return substr(hash('sha256', implode('/', [
            implode(',', $ids), now()->toDateString(), json_encode(LastOnTheTrail::of($ids), JSON_THROW_ON_ERROR),
            (string) CountryPack::query()->max('updated_at'), (string) LegalRuleVersion::query()->max('updated_at'), (string) LegalExchangeRateList::query()->max('updated_at'),
            LegalModuleSwitch::query()->orderBy('id')->pluck('is_on', 'id')->toJson(),
        ])), 0, 16);
    }

    /**
     * How the months of this year and the last stand that are over, in the books a company keeps here.
     *
     * @return array{is_closed: bool, months: int, short: int, unverified: int, link: string}|null
     */
    private static function books(User $reader, int $id): ?array
    {
        $entity = LegalEntity::query()->find($id);

        if ($entity === null || ! OwnBooks::areRead($entity)) {
            return null;
        }

        $link = RecordPage::of(RecordPage::PAGES[LegalEntity::class].$id.'/money', $id);
        $last = (new EntityClock)->date($entity)->startOfMonth()->subDay();

        if (OwnBooksDoor::whyNotTheIncome($reader, $entity, $last->toDateString(), $last->startOfMonth()->toDateString()) !== null) {
            return ['is_closed' => true, 'months' => 0, 'short' => 0, 'unverified' => 0, 'link' => $link];
        }

        $states = array_column(Completeness::of($entity, $last->subYear()->startOfYear()->toDateString(), $last->toDateString()), 'state');
        $of = static fn (string ...$these): int => count(array_filter($states, static fn (string $one): bool => in_array($one, $these, true)));

        return ['is_closed' => false, 'months' => count($states), 'short' => $of(MonthStanding::NO_DATA, MonthStanding::PARTIAL), 'unverified' => $of(MonthStanding::UNVERIFIED), 'link' => $link];
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function told(array $one): array
    {
        $id = $one['id'];
        $page = RecordPage::of(RecordPage::PAGES[LegalEntity::class].$id, $id);
        $bare = array_filter($one['places'], static fn (Jurisdiction $place): bool => ! $place->hasCoverage());

        return [
            'id' => $id, 'name' => $one['name'], 'name_ar' => $one['name_ar'],
            'duties' => [
                'on_record' => $one['duties']['on_record'],
                'unproved' => $one['duties']['overdue'],
                'undecided' => $one['duties']['unknown'],
                'link' => DutiesInScope::page($id),
                'unproved_link' => DutiesInScope::page($id, StandingOfEach::ASKS['overdue']),
                'undecided_link' => DutiesInScope::page($id, StandingOfEach::ASKS['unknown']),
            ],
            'places' => [
                'all' => count($one['places']),
                'without_rules' => array_values(array_map(static fn (Jurisdiction $place): array => TowerScope::placed($place), $bare)),
                'link' => $page,
            ],
            'record' => ['asked' => $one['asked'], 'missing' => $one['missing'], 'link' => $page],
            'closing' => $one['closing'] === null ? null : [...$one['closing'], 'link' => '/legal/closing?entity='.$id],
        ];
    }
}
