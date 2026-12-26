<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Academy\Answer;
use App\Domain\Workforce\Academy\Examiner;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\WorkforceDeploymentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/**
 * Whoever takes a role from the catalogue has somebody who can do what it says: with the rights and at the level of its
 * own template it passes what each of its skills is tried on. A skill it could never use there is no part of the role.
 */
final class EveryRoleIsReadyForItsWorkTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** What nobody set up in the invented office: a model, a voice, a second company, the reading of scans. */
    private const WAITS_FOR = ['it_needs_a_model', 'something_is_missing'];

    #[Test]
    #[DataProvider('departments')]
    public function each_role_passes_with_its_own_rights_at_its_own_level(string $department): void
    {
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheOffices([P::WORKFORCE_STAFF]);
        $skills = app(SkillCatalogue::class);
        app(SkillRegister::class)->review(array_map(static fn (Skill $one): int => $one->definition()->version, $skills->all()), 'Invented', $this->owner);
        $this->employ($this->oursOffice);
        $terms = $this->pastTheDoors(static fn (): array => WorkforceDeploymentVersion::query()->latest('id')->firstOrFail()->terms);
        $roles = array_filter(TemplateCatalogue::all(), static fn (Template $one): bool => $one->department === $department);
        $this->assertNotSame([], $roles);

        foreach ($roles as $role) {
            $its = [
                'level' => $role->level, 'permissions' => $role->permissions,
                'skills' => array_map(static fn (string $key): array => ['key' => $key, 'version' => $skills->get($key)?->definition()->version], array_values($role->skills)),
            ] + $terms;
            $these = array_merge(...array_map(Exercises::of(...), array_values($role->skills)));

            $came = app(PlaceOfPractice::class)->with($its, false, static fn (Practice $at, TakenBack $back): array => array_map(
                static fn (Answer $one): array => [$one->exercise->key, $one->state, $one->why], app(Examiner::class)->examine($these, $at, $back),
            ));

            $this->assertSame([], array_values(array_filter($came, static fn (array $one): bool => $one[1] !== Answer::RIGHT && ! ($one[1] === Answer::NOT_RUN && in_array($one[2], self::WAITS_FOR, true)))), $role->key);
            $this->assertNotSame([], array_filter($came, static fn (array $one): bool => $one[1] === Answer::RIGHT), $role->key);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function departments(): iterable
    {
        foreach (['direction', 'finance', 'commerce', 'products', 'operations', 'strategy', 'marketing', 'law', 'data', 'audit'] as $one) {
            yield $one => [$one];
        }
    }

    #[Test]
    public function every_department_with_roles_is_among_them(): void
    {
        $this->assertEqualsCanonicalizing(array_values(array_unique(array_map(static fn (Template $one): string => $one->department, TemplateCatalogue::all()))), array_keys(iterator_to_array(self::departments())));
    }
}
