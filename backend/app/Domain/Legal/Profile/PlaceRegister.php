<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The places a company operates from, and the one writer of them.
 *
 * A branch is part of the company it belongs to and is never another taxpayer. What it can do is put
 * the company in a second jurisdiction, so opening and closing one asks for the company's duties to
 * be worked out again.
 *
 * A warehouse in the ERP may be named as the place it stands for. It is evidence that something is
 * there and not a statement that the company is established there, so nothing is recorded because a
 * warehouse exists.
 */
final class PlaceRegister
{
    use WritesKeptRows;

    private const FIELDS = [
        'kind', 'name', 'name_ar', 'jurisdiction_id', 'country_code', 'licence_number', 'address',
        'warehouse_id', 'opened_on', 'closed_on',
    ];

    /** What a place is called changes nothing it has to do. */
    private const BEARS_ON_NO_DUTY = ['name', 'name_ar', 'address', 'warehouse_id'];

    /** The decisions a change of place can come of. */
    public const DECISIONS = [GovernanceActKind::ESTABLISHMENT_CHANGE, GovernanceActKind::EXPANSION_DECISION, GovernanceActKind::REORGANISATION];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalEntityEstablishment, 1: list<string>}
     */
    public function record(int $entityId, array $input, Statement $said, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($input, $said, $by): array {
            $given = $this->tidy($input);
            $problems = [
                ...$this->problemsWith($entity, $given, null),
                ...self::sayingProblems($said),
                ...$said->problemsFor((int) $entity->id, self::DECISIONS),
            ];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            /** @var LegalEntityEstablishment $place */
            $place = LegalEntityEstablishment::query()->create([
                ...$given, ...self::saidBy($said, $by), 'legal_entity_id' => $entity->id, 'created_by' => $by->id,
            ]);

            $this->changes->write(
                $entity, LegalEntityChange::ESTABLISHMENT, (int) $place->id, (string) $place->kind,
                LegalEntityChange::RECORDED, $said, $by, material: true, after: $given,
            );

            return [$place->refresh(), []];
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalEntityEstablishment, 1: list<string>}
     */
    public function change(int $entityId, int $placeId, array $input, Statement $said, User $by): array
    {
        return $this->onRow($entityId, $placeId, function (LegalEntity $entity, LegalEntityEstablishment $place) use ($input, $said, $by): array {
            $moved = self::differences($place, $this->tidy($input));

            if (isset($moved['closed_on'])) {
                // Closing is its own step, with the decision behind it. A form that also edits the
                // address must not shut a branch by leaving a date in a box.
                return [null, ['close_it_instead:closed_on']];
            }

            return $this->write($entity, $place, $moved, $said, $by);
        });
    }

    /**
     * Where the ERP counts stock for the companies this entity is, as far as whoever asks may see.
     *
     * @return Collection<int, Warehouse>
     */
    public static function warehousesOf(LegalEntity $entity): Collection
    {
        $books = app(ReadableBooks::class);

        return $books->opened($books->of($entity), static fn (): Collection => Warehouse::query()
            ->whereIn('company_id', EntityBooks::verifiedCompanies($entity))->orderBy('name')->get());
    }

    /**
     * The place closed. It stays on record, and a past day still finds it open.
     *
     * @return array{0: ?LegalEntityEstablishment, 1: list<string>}
     */
    public function close(int $entityId, int $placeId, Statement $said, User $by): array
    {
        return $this->onRow($entityId, $placeId, function (LegalEntity $entity, LegalEntityEstablishment $place) use ($said, $by): array {
            if ($place->closed_on !== null) {
                return [null, ['already_closed:closed_on']];
            }

            if (Statement::isDate($said->effectiveOn) && $said->effectiveOn > BusinessTime::today()->toDateString()) {
                return [null, ['not_yet:closed_on']];
            }

            return $this->write(
                $entity, $place, ['closed_on' => ['from' => null, 'to' => $said->effectiveOn]], $said, $by, LegalEntityChange::ENDED,
            );
        });
    }

    /**
     * @return array{0: ?LegalEntityEstablishment, 1: list<string>}
     */
    public function verify(int $entityId, int $placeId, Statement $said, User $by): array
    {
        return $this->onRow($entityId, $placeId, fn (LegalEntity $entity, LegalEntityEstablishment $place): array => $this->confirm(
            $entity, $place, LegalEntityChange::ESTABLISHMENT, (string) $place->kind, $said, $by,
        ));
    }

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function problemsWith(LegalEntity $entity, array $given, ?LegalEntityEstablishment $existing): array
    {
        $value = static fn (string $field): mixed => array_key_exists($field, $given) ? $given[$field] : $existing?->getAttribute($field);
        $problems = [];

        if ($value('kind') === null) {
            $problems[] = 'missing:kind';
        } elseif (! in_array($value('kind'), LegalEntityEstablishment::KINDS, true)) {
            $problems[] = 'unknown:kind';
        }

        if ($value('name') === null) {
            $problems[] = 'missing:name';
        }

        $country = $value('country_code');

        if ($country !== null && preg_match('/^[A-Z]{2}$/D', (string) $country) !== 1) {
            $problems[] = 'not_a_country_code:country_code';
        }

        if ($country === null && $value('jurisdiction_id') === null) {
            // A place nobody can put on a map creates no exposure anybody can look up.
            $problems[] = 'missing:country_code';
        }

        return [
            ...$problems,
            ...self::placeProblems($given, is_string($country) ? $country : null),
            ...self::dateProblems($given, ['opened_on', 'closed_on'], $existing),
            ...$this->warehouseProblems($entity, $given),
        ];
    }

    /**
     * Whether the warehouse named belongs to a company that is this entity.
     *
     * One the writer may not open and one that does not exist read alike. One they may open, of a
     * company that is somebody else, says so, because naming it would put that company's stock behind
     * this one's presence.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function warehouseProblems(LegalEntity $entity, array $given): array
    {
        if (($given['warehouse_id'] ?? null) === null) {
            return [];
        }

        $warehouse = app(ReadableBooks::class)->opened(null, static fn (): ?Warehouse => Warehouse::query()->whereKey($given['warehouse_id'])->first());

        if (! $warehouse instanceof Warehouse) {
            return ['unknown:warehouse_id'];
        }

        return in_array((int) $warehouse->company_id, EntityBooks::verifiedCompanies($entity), true)
            ? []
            : ['belongs_to_another_company:warehouse_id'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function tidy(array $input): array
    {
        $given = self::onlyThese($input, self::FIELDS, codes: ['country_code'], ids: ['jurisdiction_id', 'warehouse_id']);

        // The country follows from the emirate, and is filled in where it was left out.
        if (($given['jurisdiction_id'] ?? null) !== null && ($given['country_code'] ?? null) === null) {
            $given['country_code'] = Jurisdiction::query()->whereKey($given['jurisdiction_id'])->value('country_code');
        }

        return $given;
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $moved
     * @return array{0: ?LegalEntityEstablishment, 1: list<string>}
     */
    private function write(LegalEntity $entity, LegalEntityEstablishment $place, array $moved, Statement $said, User $by, ?string $action = null): array
    {
        $given = array_map(static fn (array $move): mixed => $move['to'], $moved);
        $problems = [
            ...$this->problemsWith($entity, $given, $place),
            ...self::sayingProblems($said),
            ...$said->problemsFor((int) $entity->id, self::DECISIONS),
            ...RecordHistory::orderProblems($place, LegalEntityChange::ESTABLISHMENT, $moved, $said),
        ];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $this->move(
            $entity, $place, LegalEntityChange::ESTABLISHMENT, (string) $place->kind, $moved, $said, $by,
            material: array_diff(array_keys($moved), self::BEARS_ON_NO_DUTY) !== [], action: $action,
        );

        return [$place->refresh(), []];
    }

    protected function rowOf(int $entityId, int $rowId): ?LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->where('legal_entity_id', $entityId)->whereKey($rowId)->first();
    }

    /**
     * The places open on a day, each as it was described that day.
     *
     * @return list<LegalEntityEstablishment>
     */
    public static function openOn(int $entityId, CarbonImmutable|string $date): array
    {
        $on = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return self::asTheyStood(
            LegalEntityEstablishment::query()->where('legal_entity_id', $entityId)->orderBy('id')->get(),
            $entityId, LegalEntityChange::ESTABLISHMENT, $on,
            static fn (LegalEntityEstablishment $place): bool => ($place->opened_on === null || $place->opened_on->toDateString() <= $on)
                && ($place->closed_on === null || $place->closed_on->toDateString() >= $on),
        );
    }
}
