<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalEntityDirectory;
use App\Models\LegalEntity;
use App\Models\LegalOnboarding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Entering a company, a part at a time, over as many sittings as it takes.
 *
 * Every part saves to the company's own record as it is filled in, through the same doors any later
 * change goes through. This remembers only which parts somebody went through and called finished and
 * which they put off, so that whoever opens it next starts where the last one stopped.
 *
 * Calling a part finished proves nothing about it. What it still lacks is said beside it, from the
 * record, however many times somebody has called it finished.
 */
final class Onboarding
{
    public const DONE = 'done';

    public const LATER = 'later';

    /** Nobody has said anything about it. */
    public const OPEN = 'open';

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly LegalEntityDirectory $directory,
        private readonly IdentityRegister $identity,
    ) {}

    /**
     * Start entering a company, by one of three ways in.
     *
     * A company on Odoo here is claimed and not yet confirmed: somebody else confirms it. One that
     * is not on Odoo gets no Odoo company, and is asked instead where its books are kept.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalOnboarding, 1: list<string>}
     */
    public function start(string $wayIn, array $attributes, ?int $companyId, User $by): array
    {
        if (! in_array($wayIn, LegalOnboarding::WAYS, true)) {
            return [null, ['unknown:way_in']];
        }

        $planned = $wayIn === LegalOnboarding::PLANNED;
        $attributes = ['kind' => $planned ? LegalEntity::KIND_PLANNED : LegalEntity::KIND_REGISTERED, 'status' => $planned ? 'draft' : 'active'] + $attributes;
        $problems = [
            ...$this->directory->problemsWith($attributes),
            ...$this->identity->placeProblems(null, $attributes),
            ...match (true) {
                $wayIn === LegalOnboarding::IN_ODOO && $companyId === null => ['missing:company_id'],
                $wayIn !== LegalOnboarding::IN_ODOO && $companyId !== null => ['not_on_odoo:company_id'],
                default => [],
            },
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::beginTransaction();

        try {
            $entity = $this->directory->create($attributes, $by);
            // The scope was resolved before this company was there, and the rest of this is about it.
            $this->entities->resolve($by);
            [, $problems] = $companyId === null ? [null, []] : $this->directory->propose((int) $entity->id, $companyId, $by);

            if ($problems !== []) {
                // Nothing of it is kept: half of what somebody meant is not a company.
                DB::rollBack();
                $this->entities->resolve($by);

                return [null, array_map(static fn (string $why): string => str_starts_with($why, 'unknown') ? 'unknown:company_id' : $why.':company_id', $problems)];
            }

            /** @var LegalOnboarding $onboarding */
            $onboarding = LegalOnboarding::query()->create([
                'legal_entity_id' => $entity->id, 'way_in' => $wayIn, 'steps' => (object) [], 'started_by' => $by->id,
            ]);
            DB::commit();

            return [$onboarding->refresh(), []];
        } catch (Throwable $broken) {
            DB::rollBack();

            throw $broken;
        }
    }

    /**
     * Say how one part went. Saying it again replaces what was said, and `open` takes it back.
     *
     * @return array{0: ?LegalOnboarding, 1: list<string>}
     */
    public function say(int $entityId, string $step, string $state, ?string $note, User $by): array
    {
        $onboarding = $this->of($entityId);
        $note = $note === null || trim($note) === '' ? null : trim($note);
        $problems = match (true) {
            $onboarding === null => ['unknown:record'],
            ! in_array($step, MinimumEvidence::SECTIONS, true) => ['unknown:step'],
            ! in_array($state, [self::DONE, self::LATER, self::OPEN], true) => ['unknown:state'],
            $state === self::LATER && $note === null => ['say_why:note'],
            default => [],
        };

        if ($problems !== [] || $onboarding === null) {
            return [null, $problems];
        }

        $steps = $onboarding->steps ?? [];
        unset($steps[$step]);

        if ($state !== self::OPEN) {
            $steps[$step] = ['state' => $state, 'note' => $note, 'by' => (int) $by->id, 'at' => now()->toIso8601String()];
        }

        $onboarding->forceFill(['steps' => (object) $steps, 'finished_at' => null, 'finished_by' => null])->save();

        return [$onboarding->refresh(), []];
    }

    /**
     * Every part has been gone through. It says nobody is entering it any more, and nothing about
     * whether the record is whole.
     *
     * @return array{0: ?LegalOnboarding, 1: list<string>}
     */
    public function finish(int $entityId, User $by): array
    {
        $onboarding = $this->of($entityId);

        if ($onboarding === null) {
            return [null, ['unknown:record']];
        }

        if (array_diff(MinimumEvidence::SECTIONS, array_keys($onboarding->steps ?? [])) !== []) {
            return [null, ['a_part_was_not_gone_through:step']];
        }

        $onboarding->forceFill(['finished_at' => now(), 'finished_by' => $by->id])->save();

        return [$onboarding->refresh(), []];
    }

    public function of(int $entityId): ?LegalOnboarding
    {
        return $this->entities->allows($entityId)
            ? LegalOnboarding::query()->where('legal_entity_id', $entityId)->first()
            : null;
    }

    /** The part to open next: the first nobody has said anything about, then the first put off. */
    public static function next(LegalOnboarding $onboarding): ?string
    {
        $said = $onboarding->steps ?? [];
        $open = array_values(array_filter(MinimumEvidence::SECTIONS, static fn (string $step): bool => ! isset($said[$step])));
        $later = array_values(array_filter(MinimumEvidence::SECTIONS, static fn (string $step): bool => ($said[$step]['state'] ?? null) === self::LATER));

        return $open[0] ?? $later[0] ?? null;
    }
}
