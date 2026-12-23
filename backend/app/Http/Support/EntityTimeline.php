<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\LegalBankOpening;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalEntitySuccession;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGovernanceOutcome;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use App\Models\User;

/**
 * What happened to a company, in the order it happened, read from the records that say so.
 *
 * Nothing is kept for it. Each entry points at the record it came from, and one that never said
 * when it happened is listed apart and not given a day.
 *
 * A decision and an authority registering it are two entries. Between them the company had decided
 * something and nothing had changed in law, and a line that ran them together would hide that.
 */
final readonly class EntityTimeline
{
    private function __construct(
        private bool $mayReadParties,
        private EntityActs $acts,
        private RegistrationDisclosure $taxes,
        private EntityRecords $records,
    ) {}

    public static function for(?User $reader): self
    {
        return new self(
            $reader?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true,
            EntityActs::for($reader),
            RegistrationDisclosure::visibleTo($reader),
            EntityRecords::for($reader),
        );
    }

    /**
     * @return array{events: list<array<string, mixed>>, undated: list<array<string, mixed>>, taxes_withheld_because: array{en: string, ar: string}|null}
     */
    public function of(LegalEntity $entity): array
    {
        $events = [
            ...$this->life($entity),
            ...$this->decisions($entity),
            ...$this->places($entity),
            ...$this->registrations($entity),
            ...$this->work($entity),
            ...$this->banks($entity),
            ...$this->successions($entity),
        ];

        $dated = array_values(array_filter($events, static fn (array $event): bool => $event['on'] !== null));
        usort($dated, static fn (array $one, array $other): int => [$other['on'], $other['order'], $other['key']] <=> [$one['on'], $one['order'], $one['key']]);
        $drop = static fn (array $event): array => array_diff_key($event, ['order' => 1]);

        return [
            'events' => array_map($drop, $dated),
            'undated' => array_map($drop, array_values(array_filter($events, static fn (array $event): bool => $event['on'] === null))),
            // An entry here is a day and what began on it, and of a tax registration a reader may have neither.
            'taxes_withheld_because' => $this->taxes->why((int) $entity->id),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function life(LegalEntity $entity): array
    {
        $changed = LegalEntityChange::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject', LegalEntityChange::IDENTITY)
            ->where('action', LegalEntityChange::CHANGED)
            ->orderBy('id')->get()
            // Forming and dissolving have entries of their own.
            ->reject(static fn (LegalEntityChange $change): bool => isset($change->after['kind']) || ($change->after['status'] ?? null) === 'dissolved')
            ->values();
        // What each particular said before, who changed it and on what, in the words of the list of changes.
        // One that moved nothing this reader may see is a tax number, and is left out with the other taxes.
        $told = array_filter(array_column($this->records->changes($changed), null, 'id'), static fn (array $change): bool => $change['said'] !== []);

        return [
            ...($entity->formation_date === null ? [] : [$this->event('formed', $entity->formation_date->toDateString(), 'entity', (int) $entity->id, title: $entity->name, titleAr: $entity->name_ar)]),
            ...($entity->dissolution_date === null ? [] : [$this->event('dissolved', $entity->dissolution_date->toDateString(), 'entity', (int) $entity->id, title: $entity->name, titleAr: $entity->name_ar, order: 9)]),
            ...array_map(fn (array $change): array => $this->event(
                'particulars_changed', $change['effective_on'], 'change', $change['id'], order: 6,
                more: [
                    'fields' => array_map(static fn (array $line): array => ['key' => $line['key'], 'name' => $line['label']['en'], 'name_ar' => $line['label']['ar']], $change['said']),
                    'change' => $change,
                ],
            ), array_values($told)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function decisions(LegalEntity $entity): array
    {
        $acts = LegalGovernanceAct::query()
            ->with(['registrations', 'outcome.plannedEntity', 'outcome.establishment', 'outcome.registration'])
            ->where('legal_entity_id', $entity->id)
            ->where('record_state', '!=', LegalGovernanceAct::DRAFTED)
            ->orderBy('id')->get();
        $events = [];

        foreach ($acts as $act) {
            $masked = $this->acts->isMasked($act);
            $said = ['kind' => $act->kind, 'masked' => $masked, 'title' => $masked ? null : $act->title, 'titleAr' => $masked ? null : $act->title_ar];

            $events[] = $this->event('decided', $act->decided_on?->toDateString(), 'act', (int) $act->id, ...$said, order: 2, more: [
                'record_state' => $act->record_state,
                'led_to' => $this->acts->outcome($act->outcome),
            ]);

            foreach ($act->registrations as $proof) {
                $event = match (true) {
                    $proof->withdrawn_at !== null => null,
                    $proof->outcome === LegalGovernanceActRegistration::REGISTERED => 'registered_in_law',
                    $proof->outcome === LegalGovernanceActRegistration::REFUSED => 'refused_in_law',
                    default => null,
                };

                if ($event !== null) {
                    $events[] = $this->event(
                        $event, ($proof->registered_on ?? $proof->filed_on)?->toDateString(), 'proof', (int) $proof->id, ...$said, order: 4,
                        more: ['by' => $proof->external_party, 'act_id' => (int) $act->id],
                    );
                }
            }
        }

        // A company somebody decided to form, where the reader holds the company that decided it.
        foreach (LegalGovernanceOutcome::query()->with('act')->where('planned_entity_id', $entity->id)->get() as $origin) {
            $act = $origin->act;
            $masked = $act === null || $this->acts->isMasked($act);
            $events[] = $this->event(
                'came_of_a_decision', $act?->decided_on?->toDateString(), 'act', (int) $origin->legal_governance_act_id,
                kind: $act?->kind, title: $masked ? null : $act->title, titleAr: $masked ? null : $act->title_ar, masked: $masked, order: 0,
                more: ['entity_id' => (int) $origin->legal_entity_id],
            );
        }

        return $events;
    }

    /** @return list<array<string, mixed>> */
    private function places(LegalEntity $entity): array
    {
        $events = [];

        foreach (LegalEntityEstablishment::query()->where('legal_entity_id', $entity->id)->orderBy('id')->get() as $place) {
            $said = ['kind' => $place->kind, 'title' => $place->name, 'titleAr' => $place->name_ar];
            $events[] = $this->event('place_opened', $place->opened_on?->toDateString(), 'establishment', (int) $place->id, ...$said, order: 5);

            if ($place->closed_on !== null) {
                $events[] = $this->event('place_closed', $place->closed_on->toDateString(), 'establishment', (int) $place->id, ...$said, order: 5);
            }
        }

        return $events;
    }

    /** @return list<array<string, mixed>> */
    private function registrations(LegalEntity $entity): array
    {
        $events = [];

        foreach (LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->where('status', '!=', 'pending')->orderBy('id')->get() as $row) {
            if (! $this->taxes->opens((int) $entity->id, (string) $row->kind)) {
                continue;
            }

            $said = ['kind' => $row->kind, 'title' => $row->number, 'titleAr' => $row->number];
            $events[] = $this->event('registration_began', ($row->effective_from ?? $row->registered_on)?->toDateString(), 'registration', (int) $row->id, ...$said, order: 5);

            if (in_array($row->status, ['deregistered', 'expired'], true)) {
                $events[] = $this->event('registration_ended', $row->effective_to?->toDateString(), 'registration', (int) $row->id, ...$said, order: 5);
            }
        }

        return $events;
    }

    /** @return list<array<string, mixed>> */
    private function work(LegalEntity $entity): array
    {
        $events = [];

        foreach (LegalLifecycleCase::query()->with('stages')->where('legal_entity_id', $entity->id)->orderBy('id')->get() as $case) {
            $said = ['kind' => $case->kind, ...self::named('legal_lifecycle.cases.'.$case->kind)];
            $events[] = $this->event('work_opened', $case->opened_on->toDateString(), 'case', (int) $case->id, ...$said, order: 1);

            if ($case->closed_on !== null) {
                $events[] = $this->event(
                    $case->closed_as === LegalLifecycleCase::GIVEN_UP ? 'work_stopped' : 'work_finished',
                    $case->closed_on->toDateString(), 'case', (int) $case->id, ...$said, order: 8,
                );
            }

            foreach ($case->stages->filter(static fn (LegalLifecycleStage $stage): bool => $stage->outcome !== null) as $stage) {
                $step = ['kind' => $stage->stage, ...self::named('legal_lifecycle.steps.'.$stage->stage)];
                $events[] = $this->event('step_'.$stage->outcome, $stage->settled_on?->toDateString(), 'stage', (int) $stage->id, ...$step, order: 3);
            }
        }

        return $events;
    }

    /** @return list<array<string, mixed>> */
    private function banks(LegalEntity $entity): array
    {
        $events = [];

        foreach (LegalBankOpening::query()->where('legal_entity_id', $entity->id)->orderBy('id')->get() as $opening) {
            $said = [
                'masked' => ! $this->mayReadParties,
                'title' => $this->mayReadParties ? $opening->bank_name : null,
                'titleAr' => $this->mayReadParties ? $opening->bank_name : null,
            ];
            $events[] = $this->event('bank_asked', $opening->requested_on->toDateString(), 'bank_opening', (int) $opening->id, ...$said, order: 3);

            if ($opening->isAnswered()) {
                $events[] = $this->event('bank_'.$opening->status, $opening->decided_on?->toDateString(), 'bank_opening', (int) $opening->id, ...$said, order: 4);
            }
        }

        return $events;
    }

    /** @return list<array<string, mixed>> */
    private function successions(LegalEntity $entity): array
    {
        return LegalEntitySuccession::query()->standing()->with(['predecessor', 'successor'])
            ->where(static fn ($mine) => $mine->where('legal_entity_id', $entity->id)->orWhere('successor_id', $entity->id))
            ->orderBy('id')->get()->toBase()
            ->map(function (LegalEntitySuccession $row) use ($entity): array {
                $went = (int) $row->legal_entity_id === (int) $entity->id;
                $other = $went ? $row->successor : $row->predecessor;

                return $this->event(
                    $went ? 'went_to_another' : 'took_over_another', $row->effective_on->toDateString(), 'succession', (int) $row->id,
                    kind: $row->structure, title: $other?->name, titleAr: $other?->name_ar, order: 7,
                    // A company this reader does not hold is not named to them, and they are told.
                    more: ['withheld' => $other === null],
                );
            })->all();
    }

    /** @return array{title: string, titleAr: string} */
    private static function named(string $key): array
    {
        $words = Words::name($key);

        return ['title' => $words['name'], 'titleAr' => $words['name_ar']];
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function event(
        string $what,
        ?string $on,
        string $about,
        int $id,
        ?string $kind = null,
        ?string $title = null,
        ?string $titleAr = null,
        bool $masked = false,
        int $order = 0,
        array $more = [],
    ): array {
        return [
            'key' => $what.'-'.$about.'-'.$id,
            'on' => $on,
            // On one day a decision comes before what it led to.
            'order' => $order,
            'event' => $what,
            ...Words::name('legal_governance.timeline.'.$what),
            'about' => ['type' => $about, 'id' => $id],
            'kind' => $kind,
            'masked' => $masked,
            'title' => $title,
            'title_ar' => $titleAr,
            ...$more,
        ];
    }
}
