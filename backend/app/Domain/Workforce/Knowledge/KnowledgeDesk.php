<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Quoted;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Support\Redactor;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Governance\Policies;
use App\Domain\Workforce\Governance\WhatItCarries;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\LegalDocument;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeTerm;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePolicy;
use App\Models\WorkforcePreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of what an office keeps. The words of an item are never changed: a correction is an item of its own
 * that takes the place of the former one, and forgetting takes the words away and leaves that something was here.
 *
 * What an employee says is a proposal and no fact. A person who manages what is remembered agrees to it or not; a rule
 * of the office may agree to an observation or a draft that stays with the employee, and to nothing else.
 */
final readonly class KnowledgeDesk implements Keeper
{
    public const HANDOVER = 'handover';

    public const PREFERENCE = 'preference';

    public const LONGEST_ABOUT = 300;

    public const LONGEST = 4000;

    /** Why something is forgotten. A sentence could repeat what is to be gone. */
    public const WHY_FORGOTTEN = ['private', 'wrong', 'not_needed', 'asked_for'];

    /** The time the office agreed on is over. */
    public const BY_TERM = 'by_term';

    /** What it was made from was forgotten. */
    public const ITS_SOURCE = 'its_source';

    public function __construct(
        private OfficeContext $offices,
        private WorkforceSwitch $switch,
        private AuthorityCeiling $ceiling,
        private Holds $holds,
        private Sources $sources,
        private WhatItRestsOn $restsOn,
        private OfficeDay $day,
        private Preferences $preferences,
        private AuditLogger $audit,
        private Policies $policies,
        private WhatItCarries $carried,
    ) {}

    public function propose(ActingFor $by, ToKeep $what): array
    {
        return $this->keep($by, $what, false);
    }

    /** Said by a person who manages what is remembered it holds at once; from anybody else it is a proposal. */
    public function remember(ActingFor $by, ToKeep $what): array
    {
        return $this->keep($by, $what, true);
    }

    /**
     * Agree to a proposal or refuse it. Whoever proposed something takes it back by refusing it.
     *
     * @param  bool  $hasReadIt  that words which look like an order were read by whoever agrees
     * @return list<string> what stands in the way
     */
    public function decide(WorkforceKnowledge $item, bool $agrees, User $by, ?string $note = null, ?string $kind = null, ?string $until = null, bool $hasReadIt = false): array
    {
        return $this->change($item, $by, function (WorkforceKnowledge $held, Sight $sight, string $today) use ($agrees, $by, $note, $kind, $until, $hasReadIt): array {
            $isOwn = $held->said_by_user_id === (int) $by->id;

            if (! $sight->keeps && ($agrees || ! $isOwn)) {
                return ['not_permitted'];
            }

            if ($held->state !== WorkforceKnowledge::PROPOSED) {
                return ['decided_already'];
            }

            $decided = ['decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => self::orNull($note)];

            if (! $agrees) {
                $held->forceFill($decided + ['state' => WorkforceKnowledge::REFUSED])->save();
                $this->onTheTrail('workforce.knowledge.refused', $held, $by, ['state' => ['from' => WorkforceKnowledge::PROPOSED, 'to' => WorkforceKnowledge::REFUSED]]);

                return [];
            }

            $until ??= $held->valid_until?->toDateString();
            $stands = $this->restsOn->of([$held], $this->sources->ask(ActingFor::person($by, $this->offices->office() ?? $held->office()->firstOrFail()), [], $today), $sight)[(int) $held->id];
            $problems = array_keys(array_filter([
                'not_ones_own' => $isOwn && ! $by->actsAsOwner(),
                'is_over' => $until !== null && $until < $today,
                'days_not_in_order' => $until !== null && $held->valid_from !== null && $until < $held->valid_from->toDateString(),
                'begins_later' => $held->replaces_id !== null && self::leavesAGap($held->valid_from?->toDateString(), WorkforceKnowledge::query()->whateverItNeeds()->find($held->replaces_id), $today),
                'a_figure_is_read' => ($kind ?? $held->kind) === WorkforceKnowledge::FACT && $stands->tellsAFigure,
                'reads_like_an_order' => $held->flags !== [] && ! $hasReadIt,
                'source_is_gone' => $stands->isGone,
                'source_moved_on' => $stands->outOfDate === Known::MOVED_ON,
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $held->forceFill($decided + ['state' => WorkforceKnowledge::APPROVED, 'authority' => WorkforceKnowledge::REVIEWED, 'kind' => $kind ?? $held->kind, 'valid_until' => $until]);

            return $this->takeEffect($held, $by, 'workforce.knowledge.approved');
        });
    }

    /** It holds no longer, from now on. What was said and that it held stays to be read. @return list<string> */
    public function end(WorkforceKnowledge $item, string $why, User $by): array
    {
        return $this->change($item, $by, function (WorkforceKnowledge $held, Sight $sight) use ($why, $by): array {
            if (! $sight->keeps) {
                return ['not_permitted'];
            }

            if ($held->state !== WorkforceKnowledge::APPROVED) {
                return ['does_not_hold'];
            }

            $held->forceFill(['state' => WorkforceKnowledge::EXPIRED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => $why])->save();
            $this->onTheTrail('workforce.knowledge.ended', $held, $by, ['state' => ['from' => WorkforceKnowledge::APPROVED, 'to' => WorkforceKnowledge::EXPIRED]]);

            return [];
        });
    }

    /**
     * Its words are taken away, with those of its former versions and of what was made from it. A legal hold on any of
     * them stops all of it.
     *
     * @return list<string>
     */
    public function forget(WorkforceKnowledge $item, string $why, User $by): array
    {
        return $this->change($item, $by, function (WorkforceKnowledge $held, Sight $sight) use ($why, $by): array {
            if (! $sight->keeps) {
                return ['not_permitted'];
            }

            if ($held->forgotten_at !== null) {
                return ['forgotten_already'];
            }

            $all = $this->whatGoesWith($held);

            if (array_any($all, self::isHeld(...))) {
                return ['legal_hold'];
            }

            foreach ($all as $one) {
                self::erase($one, $one->id === $held->id ? $why : self::ITS_SOURCE, $by);
            }

            $this->onTheTrail('workforce.knowledge.forgotten', $held, $by, more: ['why' => $why, 'items' => count($all)]);

            return [];
        });
    }

    /** Keep it whatever anybody asks, or let it go again. It costs what a hold on a document costs. @return list<string> */
    public function hold(WorkforceKnowledge $item, bool $on, ?string $why, User $by): array
    {
        return $this->change($item, $by, function (WorkforceKnowledge $held) use ($on, $why, $by): array {
            if (! OfficesInReach::holdsFor($by, Permissions::LEGAL_MANAGE_SETTINGS, $this->offices->office() ?? $held->office()->firstOrFail())) {
                return ['not_permitted'];
            }

            if ($held->forgotten_at !== null) {
                return ['forgotten_already'];
            }

            if ($on && self::orNull($why) === null) {
                return ['say_why'];
            }

            $held->forceFill($on ? ['held_by' => $by->id, 'held_at' => now(), 'held_why' => $why] : ['held_by' => null, 'held_at' => null, 'held_why' => null])->save();
            $this->onTheTrail($on ? 'workforce.knowledge.held' : 'workforce.knowledge.released', $held, $by);

            return [];
        });
    }

    /**
     * What the office agrees for one kind: whether a rule takes it, how long it holds, and when its words go.
     *
     * @return list<string>
     */
    public function agree(WorkforceOffice $office, string $kind, bool $byRule, ?int $stays, ?int $forgetAfter, User $by): array
    {
        if (! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office)) {
            return ['not_permitted'];
        }

        if ($byRule && ! in_array($kind, WorkforceKnowledge::BY_RULE, true)) {
            return ['a_person_agrees_to_these'];
        }

        DB::transaction(function () use ($office, $kind, $byRule, $stays, $forgetAfter, $by): void {
            $its = WorkforceKnowledgeTerm::query()->lockForUpdate()->firstOrNew(['office_id' => $office->id, 'kind' => $kind]);
            $new = ['by_rule' => $byRule, 'stays_days' => $stays, 'forget_after_days' => $forgetAfter];
            $changes = array_filter(array_map(static fn (string $key): array => ['from' => $its->{$key}, 'to' => $new[$key]], array_combine(array_keys($new), array_keys($new))), static fn (array $one): bool => $one['from'] !== $one['to']);
            $its->forceFill($new + ['set_by' => $by->id])->save();
            $changes === [] || $this->audit->log('workforce.knowledge.terms_set', $office, $changes, ['kind' => $kind] + self::companies($office), $by);
        });

        return [];
    }

    /** The words of one item are gone. What it was, whose it was and who took it away stays. */
    public static function erase(WorkforceKnowledge $one, string $why, ?User $by): void
    {
        $one->forceFill([
            'about' => null, 'text' => null, 'source_title' => null, 'applies_to' => null, 'folded' => null, 'digest' => null, 'decision_note' => null, 'ended_why' => null, 'known_as' => [],
            'state' => match ($one->state) {
                WorkforceKnowledge::APPROVED => WorkforceKnowledge::EXPIRED, WorkforceKnowledge::PROPOSED => WorkforceKnowledge::REFUSED, default => $one->state
            },
            'ended_at' => $one->ended_at ?? ($one->state === WorkforceKnowledge::APPROVED ? now() : null), 'forgotten_at' => now(), 'forgotten_by' => $by?->id, 'forgotten_why' => $why,
        ])->save();
    }

    /** A hold of its own, or one on the document it was read from. */
    public static function isHeld(WorkforceKnowledge $one): bool
    {
        return $one->held_at !== null
            || ($one->source_kind === 'document' && ctype_digit((string) $one->source_id) && LegalDocument::query()->withoutGlobalScopes()->whereKey((int) $one->source_id)->where('legal_hold', true)->exists());
    }

    /** @return array{0: int|null, 1: list<string>} */
    private function keep(ActingFor $by, ToKeep $what, bool $atOnce): array
    {
        try {
            return $this->offices->as($by, function (WorkforceOffice $office, User $reader) use ($by, $what, $atOnce): array {
                if ($what->kind === self::PREFERENCE) {
                    return $by->isAnEmployee() ? [null, ['its_person_says_it']] : $this->preferences->say($reader, WorkforcePreference::WORKING_RULE, $what->text, (int) $office->id);
                }

                if ($by->isAnEmployee() && ! $this->switch->worksFor($office)) {
                    return [null, ['office_does_not_work']];
                }

                // Everybody as they stand now, and not as whoever called had them.
                $order = $by->order === null ? null : WorkforceOrder::query()->find($by->order->id);

                if ($by->order !== null && $order === null) {
                    return [null, ['source_is_gone']];
                }

                if ($by->deployment === null) {
                    $by = ActingFor::person($reader, $office, $order);
                } else {
                    $deployment = WorkforceDeployment::query()->find($by->deployment->id);
                    $by = $deployment?->isAtWork() ? ActingFor::employee($deployment, $reader, $office, $by->ceiling ?? [], $order) : null;

                    if ($by === null || $this->holds->on($by) !== null) {
                        return [null, ['held_up']];
                    }

                    // To keep is no act of its own, so the rules that are about every act count for it.
                    $carries = $this->carried->of($by);
                    $rule = $this->policies->over($office, $deployment, 'keep', $carries === null || $what->restsOn === [] ? $carries : Classification::highest([$carries, Classification::CONFIDENTIAL]), $order)?->rule;

                    if ($rule === WorkforcePolicy::FORBID) {
                        return [null, ['policy_forbids']];
                    }

                    // Where a yes is wanted it waits for a person, as a proposal does.
                    $atOnce = $atOnce && $rule === null;
                }

                $today = $this->day->of($office);
                $sight = Sight::of($by, $today);
                $write = fn (): array => $this->written($by, $reader, $office, $sight, $what, $today, $atOnce);

                return $by->ceiling === null ? $write() : $this->ceiling->within($by->ceiling, $write);
            });
        } catch (OfficeIsClosed $closed) {
            return [null, [$closed->why === OfficesInReach::NOT_THERE ? 'not_found' : $closed->why]];
        }
    }

    /** @return array{0: int|null, 1: list<string>} */
    private function written(ActingFor $by, User $reader, WorkforceOffice $office, Sight $sight, ToKeep $what, string $today, bool $atOnce): array
    {
        [$about, $text] = [trim($what->about), trim($what->text)];
        $problems = self::badWords($about, $text, [...$what->knownAs, (string) $what->appliesTo, (string) ($what->source['title'] ?? '')]);

        if ($problems !== []) {
            return [null, $problems];
        }

        $isEmployee = $by->isAnEmployee();
        $kind = $what->kind === self::HANDOVER ? WorkforceKnowledge::OBSERVATION : $what->kind;
        // What an employee concluded is a conclusion, whatever it calls it.
        $kind = $isEmployee && in_array($kind, [WorkforceKnowledge::FACT, WorkforceKnowledge::INSTRUCTION], true) ? WorkforceKnowledge::INFERENCE : $kind;
        $replaces = $what->replaces === null ? null : $sight->narrow(WorkforceKnowledge::query())->where('state', WorkforceKnowledge::APPROVED)->find($what->replaces);
        [$place, $problems] = $replaces === null ? self::place($by, $what, $sight) : [$replaces->only(['layer', 'department_id', 'deployment_id', 'visibility']), []];

        if (! in_array($kind, WorkforceKnowledge::KINDS, true)) {
            $problems[] = 'kind_not_known';
        }

        if ($what->replaces !== null && $replaces === null) {
            return [null, ['not_found']];
        }

        [$source, $sourceNeeds, $wrong] = $this->source($by, $reader, $office, $sight, $what, $kind, $text, $today);
        $order = $by->order;
        $terms = WorkforceKnowledgeTerm::query()->where('kind', $kind)->first();
        // A correction that names no first day begins with what it corrects.
        $from = $what->from ?? $replaces?->valid_from?->toDateString();
        $until = $what->until ?? ($terms?->stays_days === null ? null : CarbonImmutable::parse($today)->addDays($terms->stays_days)->toDateString());
        $observed = $what->observedOn ?? $source['source_on'] ?? $today;
        $needs = array_values(array_unique([...$what->restsOn, ...$sourceNeeds, ...($order?->needs ?? []), ...($replaces?->needs ?? [])]));
        $problems = [...$problems, ...$wrong, ...array_keys(array_filter([
            'is_over' => $until !== null && $until < $today,
            'days_not_in_order' => $from !== null && $until !== null && $until < $from,
            'begins_later' => $replaces !== null && self::leavesAGap($from, $replaces, $today),
            'not_seen_yet' => $observed > $today,
            'source_is_gone' => $what->decisionId !== null && ! StrategyDecision::query()->whereIn('legal_entity_id', $office->companyIds())->whereKey($what->decisionId)->exists(),
            // Nobody keeps what they could not read themselves.
            'not_permitted' => array_any($needs, static fn (string $one): bool => ! OfficesInReach::holdsFor($reader, $one, $office)),
        ]))];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $flags = Quoted::scan($about."\n".$text);
        $byRule = $isEmployee && $flags === [] && $replaces === null && ($terms?->by_rule ?? false) && $place['layer'] === WorkforceKnowledge::OF_AN_EMPLOYEE && in_array($kind, WorkforceKnowledge::BY_RULE, true);
        $holds = $byRule || ($atOnce && ! $isEmployee && $sight->keeps);
        $item = new WorkforceKnowledge($place + $source + [
            'office_id' => $office->id, 'kind' => $kind, 'about' => $about, 'text' => $text, 'language' => $what->language ?? Words::language($text), 'known_as' => array_values(array_unique(array_filter(array_map(trim(...), $what->knownAs)))),
            'authority' => $isEmployee ? WorkforceKnowledge::BY_AN_EMPLOYEE : WorkforceKnowledge::BY_A_PERSON, 'confidence' => $what->confidence, 'applies_to' => self::orNull($what->appliesTo),
            'observed_on' => $observed, 'valid_from' => $from, 'valid_until' => $until, 'needs' => $needs, 'flags' => $flags, 'order_id' => $order?->id, 'decision_id' => $what->decisionId, 'replaces_id' => $replaces?->id,
            'said_by_user_id' => $isEmployee ? null : $reader->id, 'said_by_deployment_id' => $by->deployment?->id, 'on_behalf_of' => $isEmployee ? $reader->id : null,
            'folded' => Words::line($about, $text, $what->appliesTo, ...$what->knownAs), 'digest' => Words::digest($about, $text),
            'state' => $holds ? WorkforceKnowledge::APPROVED : WorkforceKnowledge::PROPOSED, 'decided_by_rule' => $byRule, 'decided_by' => $holds && ! $byRule ? $reader->id : null, 'decided_at' => $holds ? now() : null,
        ]);

        return $this->once($item, $reader, $sight, $holds, $what->until !== null || $terms?->stays_days === null);
    }

    /**
     * The same words in the same place are kept once, also when two say them at one moment. A correction may keep the
     * words and change for what or until when they hold.
     *
     * @param  bool  $endIsSaid  that its last day was named, and is not only what the office agreed for its kind
     * @return array{0: int|null, 1: list<string>}
     */
    private function once(WorkforceKnowledge $item, User $by, Sight $sight, bool $holds, bool $endIsSaid): array
    {
        $same = static fn (): ?WorkforceKnowledge => WorkforceKnowledge::query()->whateverItNeeds()->where($item->only(['layer', 'department_id', 'deployment_id', 'digest']))
            ->whereIn('state', [WorkforceKnowledge::PROPOSED, WorkforceKnowledge::APPROVED])
            ->when($item->replaces_id !== null, static fn ($its) => $its->whereKeyNot($item->replaces_id))->orderBy('id')->first();
        $former = $item->replaces_id === null ? null : WorkforceKnowledge::query()->whateverItNeeds()->find($item->replaces_id);

        if ($former !== null && $former->digest === $item->digest && self::saysTheSame($former, $item, $endIsSaid) && $former->source_mark === $item->source_mark && $former->observed_on->equalTo($item->observed_on)) {
            return [null, ['said_already']];
        }

        if (($is = $same()) !== null) {
            return self::thatOne($is, $item, $sight, $holds, $endIsSaid);
        }

        try {
            $problems = DB::transaction(function () use ($item, $by, $holds): array {
                if ($holds) {
                    return $this->takeEffect($item, $by, 'workforce.knowledge.kept');
                }

                $item->save();
                $this->onTheTrail('workforce.knowledge.proposed', $item, $by);

                return [];
            });
        } catch (UniqueConstraintViolationException) {
            return ($is = $same()) === null ? [null, ['said_already']] : self::thatOne($is, $item, $sight, $holds, $endIsSaid);
        }

        return $problems === [] ? [(int) $item->id, []] : [null, $problems];
    }

    /**
     * What is there already is named to whoever may read it, and only where it stands as it was asked for now: another
     * extent, another end or a state that was not reached is no success.
     *
     * @return array{0: int|null, 1: list<string>}
     */
    private static function thatOne(WorkforceKnowledge $is, WorkforceKnowledge $asked, Sight $sight, bool $holds, bool $endIsSaid): array
    {
        $isOwn = $asked->said_by_deployment_id !== null && $is->said_by_deployment_id === $asked->said_by_deployment_id && $is->on_behalf_of === $asked->on_behalf_of;

        return match (true) {
            ! $isOwn && $sight->find((int) $is->id) === null => [null, ['said_already']],
            $holds && $is->state === WorkforceKnowledge::PROPOSED => [null, ['waits_already']],
            $asked->replaces_id !== null || ! self::saysTheSame($is, $asked, $endIsSaid) => [null, ['said_already']],
            default => [(int) $is->id, []],
        };
    }

    /** Whether two with the same words also hold for the same, as long, as surely and from the same source. */
    private static function saysTheSame(WorkforceKnowledge $a, WorkforceKnowledge $b, bool $endIsSaid): bool
    {
        $of = static fn (WorkforceKnowledge $one): array => [
            $one->kind, $one->applies_to, $one->confidence, $one->visibility, $one->valid_from?->toDateString(), $endIsSaid ? $one->valid_until?->toDateString() : null,
            $one->source_kind, $one->source_id, $one->known_as, collect($one->needs)->sort()->values()->all(),
        ];

        return $of($a) === $of($b);
    }

    /** Whether a correction would begin only after what it takes the place of is gone, so that nothing held in between. */
    private static function leavesAGap(?string $from, ?WorkforceKnowledge $former, string $today): bool
    {
        return $from !== null && $from > $today && $from > ($former?->valid_from?->toDateString() ?? '');
    }

    /** It holds from now on, and what it corrects does not. Inside a transaction. @return list<string> */
    private function takeEffect(WorkforceKnowledge $item, User $by, string $action): array
    {
        if ($item->replaces_id !== null) {
            $former = WorkforceKnowledge::query()->whateverItNeeds()->lockForUpdate()->findOrFail($item->replaces_id);

            if ($former->state !== WorkforceKnowledge::APPROVED) {
                return ['replaced_already'];
            }

            // It ends first: both may say the same words, and those hold once.
            $former->forceFill(['state' => WorkforceKnowledge::EXPIRED, 'ended_at' => now(), 'ended_by' => $by->id])->save();
            $item->save();
            $former->forceFill(['state' => WorkforceKnowledge::REPLACED, 'replaced_by_id' => $item->id])->save();
        } else {
            $item->save();
        }

        $this->onTheTrail($action, $item, $by, more: $item->replaces_id === null ? [] : ['replaces' => (int) $item->replaces_id]);

        return [];
    }

    /**
     * Where it is put, or why it cannot be put there.
     *
     * @return array{0: array{layer: string, department_id: int|null, deployment_id: int|null, visibility: string}, 1: list<string>}
     */
    private static function place(ActingFor $by, ToKeep $what, Sight $sight): array
    {
        $layer = $what->layer ?? ($by->isAnEmployee() ? WorkforceKnowledge::OF_AN_EMPLOYEE : WorkforceKnowledge::OF_THE_COMPANY);
        $department = $layer === WorkforceKnowledge::OF_THE_WORK ? ($what->departmentId ?? $by->deployment?->department_id) : null;
        $deployment = $layer === WorkforceKnowledge::OF_AN_EMPLOYEE ? ($what->deploymentId ?? $by->deployment?->id) : null;
        $visibility = $what->visibility ?? ($layer === WorkforceKnowledge::OF_THE_WORK ? WorkforceKnowledge::FOR_THE_DEPARTMENT : WorkforceKnowledge::FOR_THE_OFFICE);
        $isThere = match ($layer) {
            WorkforceKnowledge::OF_THE_WORK => $department !== null && WorkforceDepartment::query()->whereNull('archived_at')->whereKey($department)->exists(),
            WorkforceKnowledge::OF_AN_EMPLOYEE => $deployment !== null && WorkforceDeployment::query()->whereKey($deployment)->exists(),
            default => true,
        };

        return [
            ['layer' => $layer, 'department_id' => $department === null ? null : (int) $department, 'deployment_id' => $deployment === null ? null : (int) $deployment, 'visibility' => $visibility],
            array_keys(array_filter([
                'place_not_known' => ! in_array($layer, WorkforceKnowledge::LAYERS, true) || ! in_array($visibility, WorkforceKnowledge::VISIBILITIES, true) || ($visibility === WorkforceKnowledge::FOR_THE_DEPARTMENT && $layer !== WorkforceKnowledge::OF_THE_WORK),
                'place_not_there' => ! $isThere || ! $sight->mayWriteTo($layer, $department === null ? null : (int) $department, $deployment === null ? null : (int) $deployment),
            ])),
        ];
    }

    /**
     * What it comes from as it stands now, the permissions that costs, and what is wrong with it.
     *
     * @return array{0: array<string, mixed>, 1: list<string>, 2: list<string>}
     */
    private function source(ActingFor $by, User $reader, WorkforceOffice $office, Sight $sight, ToKeep $what, string $kind, string $text, string $today): array
    {
        $ask = $this->sources->ask($by, Words::asked($what->about.' '.$text), $today);

        // Whatever it names as its source: what a record of the platform says is read there.
        if (array_any($this->sources->find($ask), static fn (Known $one): bool => $one->kind !== Known::WORK && in_array(Words::spelled($text), [Words::spelled($one->text), Words::spelled((string) $one->textAr)], true))) {
            return [[], [], ['the_source_says_it']];
        }

        if ($what->source === null) {
            return [[], [], []];
        }

        $its = ['source_kind' => (string) $what->source['kind'], 'source_id' => (string) $what->source['id'], 'source_title' => self::orNull($what->source['title'] ?? null), 'source_version' => $what->source['version'] ?? null, 'source_on' => $what->source['on'] ?? null];

        if ($its['source_kind'] === WhatItRestsOn::FIGURE) {
            return [array_replace($its, ['source_on' => $its['source_on'] ?? $today]), [], $kind === WorkforceKnowledge::FACT ? ['a_figure_is_read'] : []];
        }

        if ($its['source_kind'] === WhatItRestsOn::KNOWLEDGE) {
            $on = ctype_digit($its['source_id']) ? $sight->narrow(WorkforceKnowledge::query())->where('state', WorkforceKnowledge::APPROVED)->find((int) $its['source_id']) : null;

            $stands = $on === null ? null : $this->restsOn->of([$on], $ask, $sight)[(int) $on->id];

            return $on === null || $stands->isGone ? [[], [], ['source_is_gone']] : [array_replace($its, ['source_title' => $on->about, 'source_mark' => $on->digest, 'source_on' => $on->observed_on->toDateString()]), array_values(array_unique([...$on->needs, ...($stands->source->needs ?? [])])), array_keys(array_filter([
                'source_moved_on' => $stands->outOfDate === Known::MOVED_ON, 'a_figure_is_read' => $kind === WorkforceKnowledge::FACT && $stands->tellsAFigure,
            ]))];
        }

        $source = $this->sources->named($its['source_kind']);
        $stands = $source?->stands($ask, [$its['source_id']])[$its['source_id']] ?? null;

        return match (true) {
            $source === null => [$its, [], []],
            $stands === null => [[], [], ['source_is_gone']],
            default => [array_replace($its, ['source_title' => $stands->title === null ? $its['source_title'] : mb_substr($stands->title, 0, 300), 'source_version' => $stands->version, 'source_mark' => $stands->mark, 'source_on' => $stands->on]), $stands->needs, []],
        };
    }

    /**
     * Its former versions, what was meant to correct one of them and never took its place, and what was made from any of it.
     *
     * @return list<WorkforceKnowledge> with the item itself, each held for this transaction
     */
    private function whatGoesWith(WorkforceKnowledge $item): array
    {
        $all = [(int) $item->id => $item];
        $next = [(int) $item->id];

        while ($next !== []) {
            $found = WorkforceKnowledge::query()->whateverItNeeds()->whereNull('forgotten_at')->whereKeyNot(array_keys($all))
                ->where(static fn ($any) => $any->whereIn('replaced_by_id', $next)
                    ->orWhere(static fn ($its) => $its->whereIn('replaces_id', $next)->whereNotExists(static fn ($former) => $former->from('workforce_knowledge as former')->whereColumn('former.replaced_by_id', 'workforce_knowledge.id')))
                    ->orWhere(static fn ($its) => $its->where('source_kind', WhatItRestsOn::KNOWLEDGE)->whereIn('source_id', array_map(strval(...), $next))))
                ->orderBy('id')->lockForUpdate()->get();
            $next = $found->pluck('id')->map(intval(...))->all();

            foreach ($found as $one) {
                $all[(int) $one->id] = $one;
            }
        }

        return array_values($all);
    }

    /**
     * One change of one item, by somebody standing in its office, with the item as it is now.
     *
     * @param  callable(WorkforceKnowledge, Sight, string): list<string>  $what
     * @return list<string>
     */
    private function change(WorkforceKnowledge $item, User $by, callable $what): array
    {
        $office = $this->offices->office() ?? $item->office()->firstOrFail();
        $today = $this->day->of($office);
        $sight = Sight::of(ActingFor::person($by, $office), $today);

        try {
            return DB::transaction(static function () use ($item, $what, $sight, $today): array {
                $held = $sight->narrow(WorkforceKnowledge::query())->lockForUpdate()->find($item->id);

                return $held === null ? ['not_found'] : $what($held, $sight, $today);
            });
        } catch (UniqueConstraintViolationException) {
            // The same words came into use at this moment.
            return ['said_already'];
        }
    }

    /**
     * @param  list<string>  $beside
     * @return list<string>
     */
    private static function badWords(string $about, string $text, array $beside): array
    {
        $all = implode("\n", [$about, $text, ...$beside]);

        return array_keys(array_filter([
            'say_about_what' => $about === '',
            'say_something' => $text === '',
            'too_long' => mb_strlen($about) > self::LONGEST_ABOUT || mb_strlen($text) > self::LONGEST,
            'holds_a_secret' => Redactor::string($all) !== $all,
        ]));
    }

    /** @param  array<string, mixed>  $changes */
    private function onTheTrail(string $action, WorkforceKnowledge $item, ?User $by, array $changes = [], array $more = []): void
    {
        $this->audit->log($action, $item, $changes, ['kind' => $item->kind, 'layer' => $item->layer, 'by_rule' => $item->decided_by_rule] + $more + self::companies($this->offices->office() ?? $item->office()->firstOrFail()), $by);
    }

    /** @return array<string, mixed> whose trail it is on */
    private static function companies(WorkforceOffice $office): array
    {
        $companies = $office->companyIds();

        return ['legal_entity_id' => $companies[0]] + (count($companies) === 1 ? [] : ['legal_entity_ids' => $companies]);
    }

    private static function orNull(?string $said): ?string
    {
        return $said === null || trim($said) === '' ? null : trim($said);
    }
}
