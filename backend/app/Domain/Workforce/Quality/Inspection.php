<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\InDollars;
use App\Domain\Workforce\Costs\WhyNot;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\SyncCheckpoint;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRunStep;
use Carbon\CarbonImmutable;
use Throwable;

/** Gathers what the checks read, so that each of them is a plain question to typed data. Everything is asked as of now. */
final readonly class Inspection
{
    public function __construct(
        private SkillCatalogue $skills,
        private SkillDesk $desk,
        private Methods $methods,
        private Purses $purses,
        private Holds $holds,
        private OrderStanding $standing,
        private OfficeContext $offices,
        private OfficeClock $clock,
        private QualityRules $rules,
        private WhoMayReview $reviewers,
    ) {}

    public function ofWork(ActingFor $acting, WorkforceOrder $order): Beforehand
    {
        $office = $acting->office;
        $used = $this->skillsOf($order);
        $terms = $order->version->terms ?? $acting->deployment?->version->terms ?? [];
        $held = array_column($terms['skills'] ?? [], 'key');
        $definitions = array_map(fn (string $key): ?SkillDefinition => $this->skills->get($key)?->definition(), array_keys($used));
        $kind = KindOfWork::of($definitions, $acting->deployment?->department?->key);
        $rule = $this->rules->for($office, $kind, $acting->deployment?->department?->key);
        $look = $this->levelOf($order, $rule, $definitions);
        [$wereRead, $age] = $this->booksOf($office);

        return new Beforehand(
            rule: $rule,
            whyNot: $this->standing->whyNot($order, $office),
            hold: $this->holds->on($acting)?->scope,
            lacks: $acting->user->actsAsOwner() ? [] : array_values(array_diff($order->needs, OfficesInReach::heldAt($acting->user, (int) $office->id))),
            aimIsSaid: trim($order->purpose) !== '' && trim((string) ($order->expects['result'] ?? '')) !== '',
            aimIsTheSame: $order->input_digest === null || $order->input_digest === OrderDraft::digest($order->purpose, $order->input, $order->expects, $order->sources),
            skills: array_map(fn (string $key): array => $this->standingOf($key, $used[$key], in_array($key, $held, true) || ! $acting->isAnEmployee(), $acting, count($used) === 1), array_keys($used)),
            booksWereRead: $wereRead,
            booksAge: $age,
            strangeCompanies: count(array_diff(array_map(intval(...), $order->input['companies'] ?? []), $office->companyIds())),
            look: $look,
            whoCouldLook: $look === 'checks' ? 0 : $this->reviewers->howMany(new WorkforceDeliverable(['needs' => $order->needs, 'deployment_id' => $order->deployment_id, 'office_id' => $office->id]), $order, $office, $look, $kind),
        );
    }

    /**
     * @param  bool  $askAgain  whether the engines behind it are asked anew
     *
     * @throws HeldMeanwhile where they are, and somebody stopped the work in between
     */
    public function ofResult(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, bool $askAgain = true): Inspected
    {
        $result = $made->result();
        $pieces = $this->pieces($made, $order, $office, $result, $askAgain);
        $kind = $this->kindOf($made, $pieces);
        $behind = $this->books($office);

        return new Inspected(
            pieces: $pieces,
            expects: ['form' => $made->form, 'result' => $result->asked['result'] ?? null, 'until' => $result->asked['period']['to'] ?? null] + $order->expects,
            today: $this->clock->today($office),
            rule: $this->rules->for($office, $kind, $made->deployment?->department?->key),
            about: $kind,
            companies: $behind,
            entities: $office->companyIds(),
            currencies: Company::query()->whereKey($behind)->pluck('currency_code')->merge(LegalEntity::query()->whereKey($office->companyIds())->pluck('functional_currency'))->filter()->unique()->values()->all(),
            readersLack: $this->readersLack($made, $order, $office),
            strangers: $this->strangers($office),
            words: $result->words === null ? null : ['text' => (string) $result->words['text'], 'language' => (string) $result->words['language']],
            answer: $result->answer,
            contradictedBy: count(Contradictions::of($made, $office)),
            isIntact: $result->digest() === $made->digest,
        );
    }

    /** Who has to look at a result: the strictest word of the office, its risk, the version, its skills and who was named. */
    public function level(WorkforceDeliverable $made, WorkforceOrder $order, Inspected $result): string
    {
        return $this->levelOf($order, $result->rule, array_map(static fn (Piece $one): ?SkillDefinition => $one->definition, $result->pieces));
    }

    /** @param  list<SkillDefinition|null>  $definitions */
    private function levelOf(WorkforceOrder $order, Rule $rule, array $definitions): string
    {
        return $rule->lookAt($order->risk, [
            $order->version?->terms['review'][$order->risk] ?? null,
            $order->reviewer_user_id !== null ? 'person' : ($order->reviewer_deployment_id !== null ? 'reviewer' : null),
            ...array_map(static fn (?SkillDefinition $one): ?string => $one?->review, $definitions),
        ]);
    }

    /** @param  list<Piece>  $pieces */
    private function kindOf(WorkforceDeliverable $made, array $pieces): string
    {
        return KindOfWork::of(array_map(static fn (Piece $one): ?SkillDefinition => $one->definition, $pieces), $made->deployment?->department?->key);
    }

    /** @return list<Piece> */
    private function pieces(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, WorkResult $result, bool $askAgain): array
    {
        $steps = $made->run_id === null ? collect() : WorkforceRunStep::query()->where('run_id', $made->run_id)->where('kind', 'skill')->get()->keyBy('key');
        $of = static fn (array $all, string $part): array => array_values(array_filter($all, static fn (array $one): bool => ($one['part'] ?? null) === $part));
        $pieces = [];

        foreach ($result->parts as $part) {
            $key = (string) $part['key'];
            $state = in_array($part['state'], SkillResult::STATES, true) ? $part['state'] : SkillResult::FAILED;
            $coverage = $of($result->coverage, $key)[0] ?? null;
            $said = new SkillResult(
                $state, $state === SkillResult::DONE ? $part['why'] : ($part['why'] ?? 'no_reason_was_kept'),
                array_map(static fn (array $one): Figure => $one['figure'], $of($result->figures, $key)), $of($result->tables, $key), $of($result->findings, $key), $of($result->sources, $key),
                $coverage, array_column($of($result->unknown, $key), 'key'), $result->restsOn, $of($result->made, $key),
            );
            $piece = new Piece((string) $part['skill'], $said, $part['skill'] === null ? null : $this->skills->get($part['skill'])?->definition());
            $again = match (true) {
                $said->figures === [] || ! $said->isDone() => null,
                $part['skill'] === null => $this->fromOtherWork($key, $made, $order),
                $askAgain && $piece->canBeAskedAgain() && $steps->has($key) => $this->askAgain($order, $office, (string) $part['skill'], $steps[$key]->input ?? []),
                // What costs something or leaves something behind is not done twice: it is held to what its step gave.
                default => $steps->get($key)?->given(),
            };
            $pieces[] = new Piece($piece->skill, $said, $piece->definition, $again);
        }

        return $pieces;
    }

    /**
     * What the engine says to the same question now, asked in the name of the same people as the first time. Whoever
     * did the work may have left since, or be held after it was finished: then it is asked for the person alone it was
     * done for. To be refused is no answer of an engine, and is never read as one: null.
     *
     * @throws HeldMeanwhile
     */
    private function askAgain(WorkforceOrder $order, WorkforceOffice $office, string $skill, array $input): ?SkillResult
    {
        $person = $order->behalf;

        if (! $person instanceof User) {
            return null;
        }

        $why = null;

        if ($order->deployment !== null) {
            $said = $this->saidTo(ActingFor::employee($order->deployment, $person, $office, $order->version->terms['permissions'] ?? $order->deployment->version->terms['permissions'] ?? [], $order), $skill, $input);

            if ($said === null || self::isAnAnswer($said)) {
                return $said;
            }

            $why = $said->why;
        }

        // Open work goes no further while whoever does it is held.
        if ($why === 'held' && ! $order->stage->isSettled()) {
            throw new HeldMeanwhile;
        }

        $said = $this->saidTo(ActingFor::person($person, $office, $order), $skill, $input);

        if ($said !== null && in_array($said->why, ['held', 'stopped', 'office_does_not_work'], true)) {
            throw new HeldMeanwhile;
        }

        return $said !== null && self::isAnAnswer($said) ? $said : null;
    }

    private function saidTo(ActingFor $acting, string $skill, array $input): ?SkillResult
    {
        try {
            return $this->offices->as($acting, fn (): SkillResult => $this->desk->use($acting, $skill, $input));
        } catch (Throwable $broken) {
            report($broken);

            return null;
        }
    }

    private static function isAnAnswer(SkillResult $said): bool
    {
        return in_array($said->state, [SkillResult::DONE, SkillResult::NOTHING_FOUND], true);
    }

    /** A part that is the result of other work is held to that result, as it counts. */
    private function fromOtherWork(string $key, WorkforceDeliverable $made, WorkforceOrder $order): ?SkillResult
    {
        $other = preg_match('/^work_(\d+)$/D', $key, $of) !== 1 ? null : WorkforceDeliverable::query()->whateverItNeeds()->where('office_id', $made->office_id)->where('order_id', (int) $of[1])
            ->where('state', WorkforceDeliverable::PASSED)->orderByDesc('number')->first();

        return $other === null ? null : new SkillResult(SkillResult::DONE, figures: array_map(static fn (array $one): Figure => $one['figure'], $other->result()->figures));
    }

    /** @return list<string> */
    private function readersLack(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office): array
    {
        $lacks = [];

        foreach (array_unique(array_filter([$order->on_behalf_of, $order->asked_by_user_id])) as $id) {
            $reader = OfficesInReach::person((int) $id, (int) $office->id);

            // Whoever does not reach the office any more is not handed anything: the door keeps them out.
            if ($reader !== null && ! $reader->actsAsOwner()) {
                $lacks = [...$lacks, ...array_diff($made->needs, OfficesInReach::heldAt($reader, (int) $office->id))];
            }
        }

        return array_values(array_unique($lacks));
    }

    /** @return list<string> names of companies the office is not of. They are compared here and never told. */
    private function strangers(WorkforceOffice $office): array
    {
        $names = static fn (LegalEntity $one): array => array_filter([$one->name, $one->name_ar, $one->short_name]);
        $all = LegalEntity::query()->get(['id', 'name', 'name_ar', 'short_name']);
        [$ours, $theirs] = $all->partition(static fn (LegalEntity $one): bool => in_array((int) $one->id, $office->companyIds(), true));
        $own = $ours->flatMap($names)->map(static fn (string $name): string => mb_strtolower($name))->all();

        // Two companies may share a name, and then it names nobody else.
        return $theirs->flatMap($names)->reject(static fn (string $name): bool => array_any($own, static fn (string $ours): bool => str_contains($ours, mb_strtolower($name))))->unique()->values()->all();
    }

    /** @return array<string, bool> the skills it is done with, and whether it can do without each */
    private function skillsOf(WorkforceOrder $order): array
    {
        if ($order->skill_key !== null) {
            return [$order->skill_key => false];
        }

        $method = isset($order->input['method']) ? $this->methods->get((string) $order->input['method']) : null;
        $used = [];

        foreach ($method->steps ?? [] as $step) {
            $used[$step->skill] = ($used[$step->skill] ?? true) && $step->mayBeMissing;
        }

        return $used;
    }

    /** @return array{key: string, known: bool, held: bool, ready: bool, why: string|null, cost: string, paid_for: bool|null, required: bool, books: bool} */
    private function standingOf(string $key, bool $mayBeMissing, bool $held, ActingFor $acting, bool $isTheOnlyOne): array
    {
        $skill = $this->skills->get($key);
        $is = $skill?->definition();
        $standing = $skill?->standing($acting->office);

        return [
            'key' => $key, 'known' => $skill !== null, 'held' => $held, 'ready' => $standing->ready ?? false, 'why' => $standing?->why, 'cost' => $is->cost ?? 'none',
            'paid_for' => $is === null || $is->cost === 'none' ? null : $this->isPaidFor($acting), 'required' => $isTheOnlyOne || ! $mayBeMissing, 'books' => array_intersect(['books', 'books_in_odoo'], $is->needs ?? []) !== [],
        ];
    }

    /**
     * Whether any budget pays for it at all. A budget that is used up for now is another matter: the run waits for it by
     * itself and says so. What it asks for has an amount, since a cost that is not known is never allowed.
     */
    private function isPaidFor(ActingFor $acting): bool
    {
        $least = new Amounts(money: '0.000001', currency: InDollars::CURRENCY, tokens: 0, pages: 0, calls: 1, seconds: 0);
        $purse = $this->purses->open($acting, $least);

        try {
            return $purse->allows($least) || ($purse instanceof PurseOfARun && $purse->why() !== WhyNot::NO_BUDGET);
        } finally {
            $purse->close();
        }
    }

    /** @return list<int> the sets of books of the office */
    private function books(WorkforceOffice $office): array
    {
        return array_values(array_unique(array_merge([], ...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));
    }

    /** @return array{0: bool, 1: int|null} whether every account behind it was read, and how many days ago the oldest */
    private function booksOf(WorkforceOffice $office): array
    {
        $accounts = Company::query()->whereKey($this->books($office))->whereNotNull('odoo_connection_id')->distinct()->pluck('odoo_connection_id');

        // Books that are kept here are never behind.
        if ($accounts->isEmpty()) {
            return [true, null];
        }

        $read = SyncCheckpoint::query()->whereIn('odoo_connection_id', $accounts)->whereNotNull('last_success_at')->toBase()->selectRaw('odoo_connection_id, max(last_success_at) as at')->groupBy('odoo_connection_id')->pluck('at', 'odoo_connection_id');

        return $read->count() < $accounts->count() ? [false, null] : [true, (int) floor(CarbonImmutable::parse($read->min(), 'UTC')->diffInDays(now()))];
    }
}
