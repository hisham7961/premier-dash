<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;
use Closure;
use LogicException;

/** The skills of a test: what each is, what it does when it is used, and who used which with what. */
final class InventedSkills implements SkillCatalogue, SkillDesk
{
    /** @var list<array{skill: string, input: array<string, mixed>, for: int, by: int|null}> */
    public array $asked = [];

    /**
     * @param  array<string, array<string, mixed>>  $are  by key: named arguments of the definition that differ
     * @param  array<string, Closure(ActingFor, array<string, mixed>, Pulse): SkillResult>  $do
     */
    public function __construct(public array $are, public array $do) {}

    public function all(): array
    {
        return array_combine(array_keys($this->are), array_map($this->get(...), array_keys($this->are)));
    }

    public function get(string $key): ?Skill
    {
        return ! isset($this->are[$key]) ? null : new class($key, $this->are[$key]) implements Skill
        {
            /** @param  array<string, mixed>  $is */
            public function __construct(private readonly string $key, private readonly array $is) {}

            public function definition(): SkillDefinition
            {
                return new SkillDefinition(...$this->is + [
                    'key' => $this->key, 'version' => 1, 'names' => ['en' => 'Skill '.$this->key, 'ar' => 'مهارة '.$this->key], 'purpose' => ['en' => 'Invented', 'ar' => 'مبتكرة'], 'domains' => [], 'input' => ['type' => 'object', 'properties' => []],
                    'output' => [], 'permissions' => [Permissions::DASHBOARD_VIEW], 'data' => 'internal', 'review' => 'none',
                ]);
            }

            public function standing(WorkforceOffice $office): Standing
            {
                return Standing::ready();
            }

            public function run(SkillCall $call): SkillResult
            {
                throw new LogicException('Skills are used at the desk.');
            }
        };
    }

    public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult
    {
        if (! isset($this->do[$skill])) {
            return SkillResult::without(SkillResult::REFUSED, 'skill_not_known');
        }

        $this->asked[] = ['skill' => $skill, 'input' => $input, 'for' => (int) $acting->user->id, 'by' => $acting->deployment === null ? null : (int) $acting->deployment->id];

        return ($this->do[$skill])($acting, $input, $pulse);
    }

    public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): ?string
    {
        return array_all($restsOn, static fn (string $right): bool => OfficesInReach::holdsFor($acting->user, $right, $acting->office)) ? null : 'not_permitted';
    }

    public function times(string $skill): int
    {
        return count(array_filter($this->asked, static fn (array $one): bool => $one['skill'] === $skill));
    }
}
