<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillDesk as Skills;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\AiSpend;
use App\Models\WorkforceKeptResult;
use App\Models\WorkforceResultUse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stands before the desk of skills. It puts what a skill costs to the skill, and gives a result that was paid for
 * again where the same question is asked in the same office, with the same rights, over books that have not moved. An
 * act is never repeated from here, and what costs nothing is worked out anew.
 */
final readonly class KeptResults implements SkillDesk
{
    /** Raised when a kept row can no longer be read as it was written. */
    private const SHAPE = 2;

    public function __construct(private SkillDesk $desk, private SkillCatalogue $catalogue, private AccountInView $accounts, private StateOfTheBooks $books, private OfficeDay $days, private Grants $grants) {}

    public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult
    {
        $work = fn (): SkillResult => $this->accounts->during($skill, fn (): SkillResult => $this->desk->use($acting, $skill, $input, $pulse));
        $known = $this->catalogue->get($skill);
        $definition = $known?->definition();

        if ($definition === null || $definition->cost === 'none' || $definition->effect !== 'none') {
            return $work();
        }

        $digest = $this->digest($acting, $definition, $input, Skills::actOf($known));
        $kept = WorkforceKeptResult::query()->where('office_id', $acting->office->id)->where('skill_key', $skill)->where('skill_version', $definition->version)->where('digest', $digest)
            ->where('good_until', '>', now())->first();

        // Asked again at each use of the desk itself, with what it rests on: a right may have gone, a rule may have come.
        if ($kept !== null && $this->desk->whyNot($acting, $skill, $input, $kept->rests_on) === null) {
            $this->usedAgain($kept, $acting);

            return self::read($kept->result);
        }

        $last = (int) AiSpend::query()->max('id');
        $result = $work();

        if ($result->state === SkillResult::DONE && $result->made === []) {
            $now = CarbonImmutable::now();
            $cost = $this->costOf($acting, $skill, $last);
            WorkforceKeptResult::query()->updateOrCreate(
                ['office_id' => $acting->office->id, 'skill_key' => $skill, 'skill_version' => $definition->version, 'digest' => $digest],
                ['result' => self::written($result), 'rests_on' => $result->restsOn, 'made_at' => $now, ...$cost, 'good_until' => $now->addHours((int) config('premier.workforce.kept_result_hours'))],
            );
        }

        return $result;
    }

    public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): ?string
    {
        return $this->desk->whyNot($acting, $skill, $input, $restsOn);
    }

    /** With its day, and with what it had cost when it was worked out: that is what is not paid again. */
    private function usedAgain(WorkforceKeptResult $kept, ActingFor $acting): void
    {
        DB::transaction(function () use ($kept, $acting): void {
            $kept->increment('used_again');
            WorkforceResultUse::query()->create([
                'office_id' => (int) $acting->office->id, 'kept_result_id' => (int) $kept->id, 'deployment_id' => $acting->deployment?->id, 'order_id' => $acting->order?->id, 'skill_key' => $kept->skill_key,
                'on_day' => $this->days->now($acting->office)->toDateString(), 'used_at' => now(), 'charged_usd' => $kept->charged_usd, 'estimated_usd' => $kept->estimated_usd,
            ]);
        });
    }

    /**
     * What the ledger holds for it: the calls of this skill in this run since its last result, for what a skill has a
     * job do is paid before the result is there. Outside a run, the calls made just now. Nothing on the ledger, or a
     * call still under way or without a known price, and it is not known.
     *
     * @return array{charged_usd: string|null, estimated_usd: string|null, run_id: int|null, up_to_entry: int|null}
     */
    private function costOf(ActingFor $acting, string $skill, int $last): array
    {
        $run = $this->accounts->ofWork($acting)->run;
        $since = $run === null ? $last : (int) WorkforceKeptResult::query()->where('office_id', $acting->office->id)->where('run_id', $run)->where('skill_key', $skill)->max('up_to_entry');
        $its = AiSpend::query()->counted()->where('workforce_office_id', $acting->office->id)->where('workforce_deployment_id', $acting->deployment?->id)->where('workforce_order_id', $acting->order?->id)
            ->where('workforce_run_id', $run)->where('workforce_skill', $skill)->where('user_id', $acting->user->id)->where('id', '>', $since)
            ->toBase()->selectRaw("max(id) as last, count(*) as calls, count(*) filter (where state = 'reserved' or (not cost_known and estimated_cost = 0)) as unknown,
                coalesce(sum(actual_cost) filter (where state = 'settled' and cost_known), 0) as charged, coalesce(sum(estimated_cost) filter (where state = 'settled' and not cost_known), 0) as estimated")->first();
        $isKnown = (int) $its->calls > 0 && (int) $its->unknown === 0;

        return ['charged_usd' => $isKnown ? (string) $its->charged : null, 'estimated_usd' => $isKnown ? (string) $its->estimated : null, 'run_id' => $run, 'up_to_entry' => $its->last === null ? null : (int) $its->last];
    }

    /** What would make it another question: the day, the books, whose rights it is seen with and what was lent beside them, and what was asked. */
    private function digest(ActingFor $acting, SkillDefinition $skill, array $input, string $act): string
    {
        $rights = $acting->user->authorityOnRecord();
        sort($rights);
        $ceiling = $acting->ceiling;
        $ceiling === null || sort($ceiling);
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $acting->office->companyIds()))));
        sort($books);

        return hash('sha256', json_encode([self::SHAPE, $skill->key, $skill->version, self::ordered($input), (int) $acting->user->id, $rights, $ceiling, $this->grants->fields($acting, $act), $books, $this->books->stateOf($books), $this->days->now($acting->office)->toDateString(), $acting->office->state], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function written(SkillResult $result): array
    {
        return [...get_object_vars($result), 'figures' => array_map(static fn (Figure $one): array => get_object_vars($one), $result->figures)];
    }

    /** @param  array<string, mixed>  $kept */
    private static function read(array $kept): SkillResult
    {
        return new SkillResult(...[...$kept, 'figures' => array_map(static fn (array $one): Figure => new Figure(...$one), $kept['figures'])]);
    }

    /** The same input in another order is the same question. */
    private static function ordered(mixed $value): mixed
    {
        if (is_array($value) && ! array_is_list($value)) {
            ksort($value);
        }

        return is_array($value) ? array_map(self::ordered(...), $value) : $value;
    }
}
