<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\WorkforceKeptResult;
use Carbon\CarbonImmutable;

/**
 * Stands before the desk of skills. It puts what a skill costs to the skill, and gives a result that was paid for
 * again where the same question is asked in the same office, with the same rights, over books that have not moved. An
 * act is never repeated from here, and what costs nothing is worked out anew.
 */
final readonly class KeptResults implements SkillDesk
{
    /** Raised when a kept row can no longer be read as it was written. */
    private const SHAPE = 1;

    public function __construct(private SkillDesk $desk, private SkillCatalogue $catalogue, private AccountInView $accounts, private Capabilities $capabilities, private StateOfTheBooks $books, private OfficeDay $days) {}

    public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult
    {
        $work = fn (): SkillResult => $this->accounts->during($skill, fn (): SkillResult => $this->desk->use($acting, $skill, $input, $pulse));
        $definition = $this->catalogue->get($skill)?->definition();

        if ($definition === null || $definition->cost === 'none' || $definition->effect !== 'none') {
            return $work();
        }

        $digest = $this->digest($acting, $definition, $input);
        $kept = WorkforceKeptResult::query()->where('office_id', $acting->office->id)->where('skill_key', $skill)->where('skill_version', $definition->version)->where('digest', $digest)
            ->where('good_until', '>', now())->first();

        if ($kept !== null && $this->mayHave($acting, $definition, $kept)) {
            $kept->increment('used_again');

            return self::read($kept->result);
        }

        $result = $work();

        if ($result->state === SkillResult::DONE && $result->made === []) {
            $now = CarbonImmutable::now();
            WorkforceKeptResult::query()->updateOrCreate(
                ['office_id' => $acting->office->id, 'skill_key' => $skill, 'skill_version' => $definition->version, 'digest' => $digest],
                ['result' => self::written($result), 'rests_on' => $result->restsOn, 'made_at' => $now, 'good_until' => $now->addHours((int) config('premier.workforce.kept_result_hours'))],
            );
        }

        return $result;
    }

    public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): ?string
    {
        return $this->desk->whyNot($acting, $skill, $input, $restsOn);
    }

    /** What would make it another question: the day, the books, whose rights it is seen with, and what was asked. */
    private function digest(ActingFor $acting, SkillDefinition $skill, array $input): string
    {
        $rights = $acting->user->authorityOnRecord();
        sort($rights);
        $ceiling = $acting->ceiling;
        $ceiling === null || sort($ceiling);
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $acting->office->companyIds()))));
        sort($books);

        return hash('sha256', json_encode([self::SHAPE, $skill->key, $skill->version, self::ordered($input), (int) $acting->user->id, $rights, $ceiling, $books, $this->books->stateOf($books), $this->days->now($acting->office)->toDateString(), $acting->office->state], JSON_THROW_ON_ERROR));
    }

    /** Asked again at each use, because a right may have gone since it was made. */
    private function mayHave(ActingFor $acting, SkillDefinition $skill, WorkforceKeptResult $kept): bool
    {
        return array_all([...$skill->permissions, ...$kept->rests_on], static fn (string $permission): bool => ($acting->ceiling === null || in_array($permission, $acting->ceiling, true))
                && array_all($acting->office->companyIds(), static fn (int $company): bool => CompanyAuthority::holdsForEntity($acting->user, $permission, $company)))
            && $this->capabilities->of($acting, 'read_records', $skill)->allowed;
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
