<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Legal\Industries\ActivityCoverage;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Status\UncoveredRegister;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * Of the places, kinds of company, activities and subjects in view, how many an approved rule speaks
 * about, and which none does.
 *
 * A place covered on tax may have nothing on employment, and a company whose activity nobody has
 * researched looks as quiet as one with nothing to do. Each of the four is counted by itself. What
 * nobody has recorded is not known, and is counted in neither.
 */
final class CoverageByKind
{
    public const PLACES = 'places';

    public const COMPANY_KINDS = 'company_kinds';

    public const ACTIVITIES = 'activities';

    public const SUBJECTS = 'subjects';

    public const KINDS = [self::PLACES, self::COMPANY_KINDS, self::ACTIVITIES, self::SUBJECTS];

    public const COVERED = 'covered';

    public const UNCOVERED = 'uncovered';

    public const UNKNOWN = 'unknown';

    public function __construct(private readonly UncoveredRegister $register = new UncoveredRegister) {}

    /** @return array<string, array{covered: int, uncovered: int, unknown: int, missing: list<array<string, mixed>>}> */
    public function of(TowerScope $scope): array
    {
        $places = $scope->places();
        $activities = array_map(static fn (LegalEntity $entity): array => BusinessScope::activities($entity, $scope->now), $scope->entities->all());
        $rules = ActivityCoverage::of(
            array_keys($places),
            array_values(array_unique(array_filter(array_merge(...array_map(
                static fn (array $rows): array => array_column($rows, 'code'), array_values($activities),
            ) ?: [[]])))),
            $scope->now->toDateString(),
        );

        return [
            self::PLACES => $this->places($scope, $places),
            self::COMPANY_KINDS => $this->companyKinds($scope, array_keys($places)),
            self::ACTIVITIES => $this->activities($scope, $activities, $rules),
            self::SUBJECTS => $this->subjects($scope),
        ];
    }

    /**
     * @param  array<int, Jurisdiction>  $places
     * @return array{covered: int, uncovered: int, unknown: int, missing: list<array<string, mixed>>}
     */
    private function places(TowerScope $scope, array $places): array
    {
        $switchedOff = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);
        $found = array_map(static fn (Jurisdiction $place): array => [
            'state' => $place->hasCoverage() && ! isset($switchedOff[(int) $place->id]) ? self::COVERED : self::UNCOVERED,
            'place' => TowerScope::placed($place),
        ], array_values($places));

        foreach ($scope->entities as $entity) {
            if ($scope->placesOf($entity) === []) {
                $found[] = ['state' => self::UNKNOWN, 'company' => TowerScope::named($entity)];
            }
        }

        return self::counted($found);
    }

    /**
     * A kind of company is covered where a rule in force names it, as an activity is. A rule that
     * asks every company something says nothing of its kind.
     *
     * @param  list<int>  $placeIds
     * @return array{covered: int, uncovered: int, unknown: int, missing: list<array<string, mixed>>}
     */
    private function companyKinds(TowerScope $scope, array $placeIds): array
    {
        ['named' => $named, 'settled' => $settled] = FormsOfCompany::namedIn($placeIds, $scope->now->toDateString());
        $found = [];

        foreach ($scope->entities as $entity) {
            $form = trim((string) $entity->entity_form);
            $here = $scope->placesOf($entity);

            if ($form === '' || $here === []) {
                $found['none:'.$entity->id] = ['state' => self::UNKNOWN, 'company' => TowerScope::named($entity)];

                continue;
            }

            $there = array_merge(...array_map(static fn (Jurisdiction $place): array => $named[(int) $place->id] ?? [], $here));
            $found[mb_strtolower($form).'@'.$here[0]->id] ??= [
                'state' => match (true) {
                    FormsOfCompany::meantBy($form, $there) !== [] => self::COVERED,
                    $settled => self::UNCOVERED,
                    // Two versions claim the day, and it may be the one they speak of.
                    default => self::UNKNOWN,
                },
                'form' => $form,
                'place' => TowerScope::placed($here[0]),
            ];
        }

        return self::counted(array_values($found));
    }

    /**
     * @param  array<int, list<array{code: ?string, label: string, standing: string}>>  $activities  by legal entity
     * @param  array<int, array{activities: array<string, array{coverage: string, reason: string}>}>  $rules
     * @return array{covered: int, uncovered: int, unknown: int, missing: list<array<string, mixed>>}
     */
    private function activities(TowerScope $scope, array $activities, array $rules): array
    {
        $found = [];

        foreach ($scope->entities as $id => $entity) {
            $rows = $activities[$id] ?? [];

            if ($rows === []) {
                $found['none:'.$id] = ['state' => self::UNKNOWN, 'company' => TowerScope::named($entity)];
            }

            foreach ($rows as $row) {
                // Named in words of its own, or checked by nobody: no rule can be put to it.
                $readable = $row['code'] !== null && $row['standing'] !== BusinessScope::NOT_CONFIRMED;

                foreach ($scope->placesOf($entity) as $place) {
                    $answer = $row['code'] === null ? null : ($rules[(int) $place->id]['activities'][$row['code']] ?? null);

                    $found[($row['code'] ?? 'words:'.mb_strtolower($row['label'])).'@'.$place->id] ??= [
                        'state' => match (true) {
                            ! $readable => self::UNKNOWN,
                            ($answer['coverage'] ?? ActivityCoverage::NONE) === ActivityCoverage::RULES_APPROVED => self::COVERED,
                            default => self::UNCOVERED,
                        },
                        'activity' => $row['code'],
                        'label' => $row['label'],
                        'reason' => $answer['reason'] ?? null,
                        'place' => TowerScope::placed($place),
                    ];
                }
            }
        }

        return self::counted(array_values($found));
    }

    /**
     * Every subject this platform keeps rules under, in every place in view, for the whole year.
     *
     * @return array{covered: int, uncovered: int, unknown: int, missing: list<array<string, mixed>>}
     */
    private function subjects(TowerScope $scope): array
    {
        $found = [];

        foreach ($scope->entities as $entity) {
            foreach ($this->register->of($entity, $scope->dayOf($entity), $scope->within)['jurisdictions'] as $place) {
                $without = array_column($place['topics'], 'why', 'topic');

                foreach (CountryPack::TOPICS as $topic) {
                    $found[$topic.'@'.$place['id']] ??= [
                        'state' => isset($without[$topic]) ? self::UNCOVERED : self::COVERED,
                        'subject' => $topic,
                        'why' => $without[$topic] ?? null,
                        'place' => ['id' => $place['id'], 'code' => $place['code'], 'name' => $place['name'], 'name_ar' => $place['name_ar']],
                    ];
                }
            }
        }

        return self::counted(array_values($found));
    }

    /**
     * @param  list<array<string, mixed>>  $found
     * @return array{covered: int, uncovered: int, unknown: int, missing: list<array<string, mixed>>}
     */
    private static function counted(array $found): array
    {
        $states = array_count_values(array_column($found, 'state'));
        $missing = array_values(array_filter($found, static fn (array $one): bool => $one['state'] !== self::COVERED));

        return [
            self::COVERED => $states[self::COVERED] ?? 0,
            self::UNCOVERED => $states[self::UNCOVERED] ?? 0,
            self::UNKNOWN => $states[self::UNKNOWN] ?? 0,
            'missing' => array_slice($missing, 0, References::CAP),
        ];
    }
}
