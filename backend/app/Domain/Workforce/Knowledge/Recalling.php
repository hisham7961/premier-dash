<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Strategy\Standing;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePreference;
use App\Models\WorkforcePublicKnowledge;

/**
 * What is known about something, brought together for one reader in one office and asked for anew each time: the door,
 * the place, what each item rests on and whether its source still says so.
 *
 * What a source says comes first, then what somebody reviewed, what is common, what a person said and what an employee
 * concluded; what is known to be out of date comes last and says so. The wishes of the person stand behind all of it,
 * because they are no knowledge about the matter.
 */
final readonly class Recalling implements Recall
{
    public const LAYERS = ['company', 'work', 'employee', 'person', 'public'];

    private const LOOKED_AT = 200;

    /** What a source is called where the terms of an employee say what it may draw on. Any other is a record. */
    private const DRAWN_ON = ['profile' => 'profile', 'order' => 'knowledge'];

    private const WISHES = 4;

    /** Fewer letters than this say nothing, so nothing is cut shorter. */
    private const LEAST = 120;

    /** Two statements of these kinds about the same thing cannot both hold. */
    private const STATES_SOMETHING = [WorkforceKnowledge::FACT, WorkforceKnowledge::INSTRUCTION, WorkforceKnowledge::CORRECTION];

    private const MAY_DISAGREE = [...self::STATES_SOMETHING, WorkforceKnowledge::OBSERVATION, WorkforceKnowledge::INFERENCE];

    public function __construct(
        private OfficeContext $offices,
        private WorkforceSwitch $switch,
        private AuthorityCeiling $ceiling,
        private Capabilities $capabilities,
        private Holds $holds,
        private Grants $grants,
        private Sources $sources,
        private WhatItRestsOn $restsOn,
        private OfficeDay $day,
        private ReadsLog $log,
    ) {}

    public function for(ActingFor $acting, string $about, RecallLimits $limits = new RecallLimits): array
    {
        return $this->told($acting, $about, $limits, WorkforceKnowledgeRead::RECALL);
    }

    /** @return list<Known> */
    public function told(ActingFor $acting, string $about, RecallLimits $limits, string $purpose): array
    {
        try {
            return $this->offices->as($acting, function (WorkforceOffice $office, User $reader) use ($acting, $about, $limits, $purpose): array {
                $now = ReadOnce::during(fn (): ?ActingFor => $this->asOfNow($acting, $office, $reader));

                if ($now === null) {
                    return [];
                }

                $today = $this->day->of($office);
                $sight = Sight::of($now, $today);
                $work = fn (): array => $this->gathered($now, $sight, $about, $limits, $today);
                $known = $now->ceiling === null ? $work() : $this->ceiling->within([...$now->ceiling, ...$this->grants->besideTheCeiling($now, 'find_knowledge')], $work);
                $this->log->leave($now, $purpose, $about, array_column($known, 'key'));

                return $known;
            });
        } catch (OfficeIsClosed) {
            return [];
        }
    }

    /** The same people and work as they stand at this moment, or null where the employee may not look now. */
    private function asOfNow(ActingFor $acting, WorkforceOffice $office, User $reader): ?ActingFor
    {
        $order = $acting->order === null ? null : WorkforceOrder::query()->find($acting->order->id);

        if ($acting->order !== null && $order === null) {
            return null;
        }

        if ($acting->deployment === null) {
            return ActingFor::person($reader, $office, $order);
        }

        $deployment = WorkforceDeployment::query()->find($acting->deployment->id);

        if ($deployment === null || ! $this->switch->worksFor($office)) {
            return null;
        }

        $now = ActingFor::employee($deployment, $reader, $office, $acting->ceiling ?? [], $order);

        return $this->holds->on($now) === null && $this->capabilities->of($now, 'find_knowledge')->allowed ? $now : null;
    }

    /** @return list<Known> */
    private function gathered(ActingFor $acting, Sight $sight, string $about, RecallLimits $limits, string $today): array
    {
        $layers = $limits->layers ?? self::LAYERS;
        $words = Words::asked($about);
        $ask = $this->sources->ask($acting, $words, $today);
        $draws = self::drawsOn($acting);
        /** @var list<array{0: int, 1: int, 2: Known}> $found with its rank and how well it meets */
        $found = [];

        if ($words !== []) {
            foreach (array_intersect(['company', 'work', 'employee'], $layers) === [] ? [] : $this->sources->find($ask, static fn (string $key): bool => in_array(self::DRAWN_ON[$key] ?? 'records', $draws, true)) as $one) {
                // What was asked of somebody is no statement of the company, so it stands behind whatever is one.
                $found[] = [$one->kind === Known::WORK ? 4 : 0, $this->meets($ask, $one), $one];
            }

            $found = [...$found, ...(in_array('knowledge', $draws, true) ? ReadOnce::during(fn (): array => $this->kept($ask, $sight, $layers)) : []), ...(in_array('public', $layers, true) && in_array('public', $draws, true) ? $this->common($ask) : [])];
        }

        $found = array_values(array_filter($found, static fn (array $its): bool => in_array($its[2]->layer, $layers, true) && ($limits->notBefore === null || $its[2]->asOf === null || $its[2]->asOf >= $limits->notBefore)));
        usort($found, static fn (array $a, array $b): int => [$a[0], -$a[1], $b[2]->asOf ?? '', $b[2]->id ?? 0] <=> [$b[0], -$b[1], $a[2]->asOf ?? '', $a[2]->id ?? 0]);
        $wishes = in_array('person', $layers, true) ? $this->wishes((int) $acting->office->id) : [];

        return self::fitted(array_column($found, 2), array_slice($wishes, 0, self::WISHES), $limits);
    }

    /** @return list<string> what the terms it works by let it draw on; a person draws on all they may read */
    private static function drawsOn(ActingFor $acting): array
    {
        $all = ['profile', 'records', 'knowledge', 'public'];
        $terms = $acting->deployment === null ? null : ($acting->order->version ?? $acting->deployment->version)?->terms;

        return array_values(array_intersect($all, $terms['sources'] ?? $all));
    }

    private function meets(SourceAsk $ask, Known $one): int
    {
        return $ask->meets($one->about, $one->aboutAr, $one->text, $one->textAr);
    }

    /**
     * @param  list<string>  $layers
     * @return list<array{0: int, 1: int, 2: Known}>
     */
    private function kept(SourceAsk $ask, Sight $sight, array $layers): array
    {
        $query = $sight->narrow(WorkforceKnowledge::query())->where('state', WorkforceKnowledge::APPROVED)->whereIn('layer', $layers)
            ->where(static fn ($its) => $its->whereNull('valid_from')->orWhere('valid_from', '<=', $ask->today))->where(static fn ($its) => $its->whereNull('valid_until')->orWhere('valid_until', '>=', $ask->today));
        Words::narrow($query, $ask->words);
        $items = $query->orderByDesc('observed_on')->orderByDesc('id')->limit(self::LOOKED_AT)->get()
            ->filter(static fn (WorkforceKnowledge $one): bool => Words::met($ask->words, (string) $one->folded) >= Words::enough(count($ask->words)))->values()->all();
        $stand = $this->restsOn->of($items, $ask, $sight);
        $items = array_values(array_filter($items, static fn (WorkforceKnowledge $one): bool => ! $stand[(int) $one->id]->isGone));

        // Only what is said about the same thing can disagree, and how a thing is spelled is worked out once.
        $about = [];

        foreach ($items as $one) {
            $about[Words::spelled((string) $one->about)][] = $one;
        }

        return array_map(static function (WorkforceKnowledge $one) use ($about, $stand, $ask): array {
            $late = $stand[(int) $one->id]->outOfDate;
            $other = array_map(static fn (WorkforceKnowledge $its): string => self::key($its), array_values(array_filter($about[Words::spelled((string) $one->about)], static fn (WorkforceKnowledge $its): bool => self::disagree($one, $its))));

            return [
                $late !== null ? 5 : match ($one->authority) {
                    WorkforceKnowledge::REVIEWED => 1, WorkforceKnowledge::BY_A_PERSON => 3, default => 4
                },
                Words::met($ask->words, (string) $one->folded),
                self::asKnown($one, $stand[(int) $one->id])->besides($late === Known::MOVED_ON ? [$one->source_kind.':'.$one->source_id, ...$other] : $other),
            ];
        }, $items);
    }

    public static function key(WorkforceKnowledge $one): string
    {
        return WhatItRestsOn::KNOWLEDGE.':'.$one->id;
    }

    /** @return list<array{0: int, 1: int, 2: Known}> */
    private function common(SourceAsk $ask): array
    {
        $query = WorkforcePublicKnowledge::query()->where('state', WorkforcePublicKnowledge::APPROVED)->where(static fn ($its) => $its->whereNull('valid_until')->orWhere('valid_until', '>=', $ask->today));
        Words::narrow($query, $ask->words);

        return $query->orderByDesc('as_of')->orderByDesc('id')->limit(self::LOOKED_AT)->get()->map(static fn (WorkforcePublicKnowledge $one): array => [2, Words::met($ask->words, $one->folded), new Known(
            'public', $one->text_en, ['kind' => 'public', 'id' => (int) $one->id, 'title' => $one->source_name], Standing::OBSERVED_PUBLIC, $one->as_of->toDateString(), key: 'public:'.$one->id, about: $one->title_en, aboutAr: $one->title_ar,
            textAr: $one->text_ar, kind: $one->kind, authority: WorkforceKnowledge::REVIEWED, until: $one->valid_until?->toDateString(), link: $one->source_url,
        )])->filter(static fn (array $its): bool => $its[1] >= Words::enough(count($ask->words)))->values()->all();
    }

    /** @return list<Known> what this person wishes here; where one is said for this office, it stands before the general one */
    private function wishes(int $office): array
    {
        return array_map(static fn (WorkforcePreference $one): Known => new Known('person', $one->text, ['kind' => 'person', 'id' => $one->user_id, 'title' => null], Standing::OWNER_STATED, $one->updated_at?->toDateString(),
            key: 'preference:'.$one->id, about: $one->kind, kind: 'preference', authority: WorkforceKnowledge::BY_A_PERSON), Preferences::inForce($office));
    }

    private static function asKnown(WorkforceKnowledge $one, Bearings $stands): Known
    {
        $source = $one->source_kind !== null ? ['kind' => $one->source_kind, 'id' => $one->source_id, 'title' => $one->source_title]
            : ($one->said_by_deployment_id !== null ? ['kind' => 'employee', 'id' => $one->said_by_deployment_id, 'title' => null] : ['kind' => 'person', 'id' => $one->said_by_user_id, 'title' => null]);

        return new Known($one->layer, (string) $one->text, $source, self::standing($one), $one->observed_on->toDateString(), $one->needs, (int) $one->id, self::key($one), (string) $one->about,
            kind: $one->kind, authority: $one->authority, confidence: $one->confidence, appliesTo: $one->applies_to, until: $one->valid_until?->toDateString(), outOfDate: $stands->outOfDate, link: $stands->source?->link);
    }

    /** How sure it is, in the words of evidence. What an employee concluded stays inferred until a person agreed. */
    public static function standing(WorkforceKnowledge $one): string
    {
        return match (true) {
            $one->authority === WorkforceKnowledge::BY_AN_EMPLOYEE, in_array($one->kind, [WorkforceKnowledge::INFERENCE, WorkforceKnowledge::DRAFT], true) => Standing::INFERRED,
            $one->kind === WorkforceKnowledge::OBSERVATION && $one->source_kind === 'page' => Standing::OBSERVED_PUBLIC,
            default => Standing::OWNER_STATED,
        };
    }

    /** Of two that are said about the same thing. */
    private static function disagree(WorkforceKnowledge $a, WorkforceKnowledge $b): bool
    {
        return $a->id !== $b->id && $a->digest !== $b->digest
            && in_array($a->kind, self::MAY_DISAGREE, true) && in_array($b->kind, self::MAY_DISAGREE, true)
            && (in_array($a->kind, self::STATES_SOMETHING, true) || in_array($b->kind, self::STATES_SOMETHING, true))
            && ($a->applies_to === null || $b->applies_to === null || Words::spelled($a->applies_to) === Words::spelled($b->applies_to));
    }

    /**
     * As much as was asked for, in this order. The sources do not take all the room, and of two that contradict each
     * other none is told alone. What is too long for the room that is left is told with its beginning and says so.
     *
     * @param  list<Known>  $found
     * @param  list<Known>  $wishes
     * @return list<Known>
     */
    private static function fitted(array $found, array $wishes, RecallLimits $limits): array
    {
        $wishes = array_slice($wishes, 0, max(0, min($limits->atMost, $found === [] ? $limits->atMost : intdiv($limits->atMost, 3))));
        $room = $limits->atMost - count($wishes);
        $letters = $limits->characters - array_sum(array_map(static fn (Known $one): int => $one->length(), $wishes));
        $sources = array_keys(array_filter($found, static fn (Known $one): bool => $one->authority === Known::SOURCE));
        $later = array_slice($sources, intdiv($room * 2 + 2, 3));
        $byKey = array_flip(array_map(static fn (Known $one): string => $one->key, $found));
        $taken = [];

        foreach ([...array_diff(array_keys($found), $later), ...$later] as $place) {
            $unit = array_values(array_unique([$place, ...array_filter(array_map(static fn (string $key): ?int => $byKey[$key] ?? null, $found[$place]->saysOtherwise), static fn (?int $its): bool => $its !== null)]));
            $new = array_values(array_diff($unit, array_keys($taken)));
            $shares = isset($taken[$place]) || count($taken) + count($new) > $room ? null : self::shared(array_intersect_key($found, array_flip($new)), $letters);

            foreach ($shares ?? [] as $its => $share) {
                $letters -= $share;
                $taken[$its] = $found[$its]->cutTo($share);
            }
        }

        ksort($taken);

        return [...array_values($taken), ...$wishes];
    }

    /**
     * How many letters each may have: the short ones all of theirs, the long ones an equal part of the rest.
     *
     * @param  array<int, Known>  $these  by place
     * @return array<int, int>|null null where one of them would be left with too few
     */
    private static function shared(array $these, int $letters): ?array
    {
        $long = array_map(static fn (Known $one): int => $one->length(), $these);
        asort($long);
        $left = count($long);

        foreach ($long as $place => $its) {
            $long[$place] = min($its, intdiv($letters, $left--));
            $letters -= $long[$place];

            if ($long[$place] < min($its, $these[$place]->besideItsText() + self::LEAST)) {
                return null;
            }
        }

        return $long;
    }
}
