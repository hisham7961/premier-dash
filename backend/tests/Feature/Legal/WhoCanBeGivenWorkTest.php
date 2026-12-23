<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Support\Refusal as Sentences;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * One list of who can be given a piece of work, for every form that names somebody: whoever is on
 * it would be accepted, and nobody learns from it that a company or a colleague exists.
 */
final class WhoCanBeGivenWorkTest extends TestCase
{
    use EngagesAnAdviser;
    use LinksALegalEntity;
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    private LegalEntity $entity;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->first);
        $this->linkCompany($this->entity, $this->second);
        $this->manager = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->first->id, $this->second->id]);
    }

    #[Test]
    public function whoever_is_offered_is_accepted_and_nobody_else_is(): void
    {
        $colleague = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);
        $named = $this->userWith([Permissions::LEGAL_VIEW]);
        UserLegalEntityAccess::query()->create(['user_id' => $named->id, 'legal_entity_id' => $this->entity->id]);
        $this->userWith([Permissions::FINANCE_VIEW], [$this->first->id]);
        $this->userWith([Permissions::LEGAL_VIEW]);
        $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id])->forceFill(['is_active' => false])->save();
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $this->entity, ['opens_accounting' => true]);

        $everybody = [$this->manager->id, $colleague->id, $named->id];
        $this->assertOffered($everybody, ['kind' => Task::GENERAL, 'entity' => $this->entity->id]);

        // Work about one company's books is not for somebody who holds the other one.
        $this->assertOffered([$this->manager->id, $colleague->id], ['kind' => Task::RECALL_ACTION, 'entity' => $this->entity->id, 'company' => $this->first->id]);
        $this->assertOffered([$this->manager->id], ['kind' => Task::RECALL_ACTION, 'entity' => $this->entity->id, 'company' => $this->second->id]);

        // What a form sends back is asked of the same definition, account by account.
        foreach (User::query()->pluck('id') as $id) {
            self::assertSame(in_array($id, $everybody, true), WorkHolder::mayBe((int) $id, (int) $this->entity->id), "account {$id}");
        }

        self::assertSame([WorkHolder::FROM_OUTSIDE], WorkHolder::problems($adviser, (int) $this->entity->id));
        self::assertFalse(WorkHolder::mayBe(987654321, (int) $this->entity->id));
    }

    #[Test]
    public function the_list_costs_what_giving_that_work_out_costs(): void
    {
        $formation = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], [$this->first->id]);
        $sources = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], [$this->first->id]);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);

        foreach (array_diff(Task::KINDS, [Task::ADVISER_REVIEW]) as $kind) {
            $may = match ($kind) {
                Task::LIFECYCLE_STAGE => $formation,
                Task::SOURCE_REVIEW => $sources,
                default => $this->manager,
            };

            foreach ([$this->manager, $formation, $sources, $reader] as $asker) {
                $this->actingAs($asker)->getJson(self::at(['kind' => $kind, 'entity' => $this->entity->id]))
                    ->assertStatus($asker->is($may) ? 200 : 403);
            }
        }

        // A verdict stays with the adviser who was asked for it.
        $this->actingAs($this->manager)->getJson(self::at(['kind' => Task::ADVISER_REVIEW, 'entity' => $this->entity->id]))->assertUnprocessable();
    }

    #[Test]
    public function a_company_out_of_reach_answers_like_one_that_never_was(): void
    {
        // A company keeps the books of one entity, so somebody else's entity has a company of its own.
        $third = $this->second->replicate()->fill(['odoo_id' => 3, 'name' => 'Third Company', 'sequence' => 3]);
        $third->save();
        $theirs = $this->legalEntity($third, ['name' => 'Zumurrud Holding']);
        $mine = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->first->id]);
        $neighbour = $this->userWith([Permissions::LEGAL_VIEW], [$this->second->id, $third->id]);
        $this->actingAs($mine);

        // Asked rightly or wrongly, the answer about somebody else's number is the one about no number.
        foreach ([['kind' => Task::GENERAL], ['kind' => 'no_such_work'], []] as $asked) {
            // The second company belongs to an entity they reach, and they were not given it.
            foreach ([['entity', $theirs->id], ['company', $third->id], ['company', $this->second->id]] as [$name, $number]) {
                $stranger = $this->getJson(self::at([...$asked, $name => $number]))->assertNotFound();
                $nobody = $this->getJson(self::at([...$asked, $name => 987654321]))->assertNotFound();
                self::assertSame($nobody->getContent(), $stranger->getContent());
                self::assertStringNotContainsString((string) $neighbour->name, (string) $stranger->getContent());
            }
        }

        $this->getJson(self::at(['kind' => Task::GENERAL]))->assertUnprocessable();
    }

    #[Test]
    public function a_changed_official_text_goes_to_whoever_may_decide_it(): void
    {
        $asker = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $decider = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);

        $offered = $this->actingAs($asker)->getJson(self::at(['kind' => Task::SOURCE_REVIEW]))->assertOk()->json('data.*.id');

        self::assertContains((int) $decider->id, $offered);
        self::assertNotContains((int) $asker->id, $offered);
        self::assertSame([WorkHolder::MAY_NOT_DECIDE], WorkHolder::problems($asker, null, kind: Task::SOURCE_REVIEW));

        // Comparing a kept text with its original is the other work that takes more of its holder.
        self::assertSame([WorkHolder::MAY_NOT_COMPARE], WorkHolder::problems($decider, null, kind: Task::RULE_REVIEW));
        self::assertSame([], WorkHolder::problems($asker, null, kind: Task::RULE_REVIEW));
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);

        foreach (array_diff(Task::KINDS, [Task::SOURCE_REVIEW, Task::RULE_REVIEW]) as $kind) {
            self::assertSame([], WorkHolder::problems($reader, null, kind: $kind), $kind);
        }
    }

    #[Test]
    public function whoever_names_the_wrong_person_is_told_why_wherever_work_is_given_out(): void
    {
        $codes = array_values(array_filter(
            (new \ReflectionClass(WorkHolder::class))->getConstants(),
            static fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'the_person_'),
        ));
        self::assertGreaterThan(5, count($codes));

        // Only work on an official text asks more of its reader. The steps of a company's life and what an
        // adviser is asked belong to the entity and to none of its companies in the ERP.
        $usual = array_values(array_diff($codes, [WorkHolder::MAY_NOT_DECIDE, WorkHolder::MAY_NOT_COMPARE]));
        $ofTheEntity = array_values(array_diff($usual, [WorkHolder::NOT_THIS_COMPANY]));

        foreach ([
            'a duty, or work on an official text' => [$codes, Refusal::explain(...)],
            'a risk' => [$usual, RiskProblems::explain(...)],
            'what the officer suggests' => [$usual, static fn (array $problems): array => Sentences::sentences($problems, 'officer')],
            'a step of a company\'s life' => [$ofTheEntity, static fn (array $problems): array => Sentences::sentences($problems, 'legal_lifecycle')],
            'what an adviser is asked' => [$ofTheEntity, static fn (array $problems): array => Sentences::sentences($problems, 'legal_advisers')],
        ] as $where => [$asked, $say]) {
            $said = $say($asked);
            $general = array_column($say(['nobody_has_written_a_sentence_for_this']), 'en');

            self::assertSame($asked, array_column($said, 'code'), $where);

            foreach ($said as $one) {
                self::assertNotContains($one['en'], $general, $where.': '.$one['code']);
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $one['ar'], $where.': '.$one['code']);
            }
        }
    }

    /**
     * @param  list<int>  $people
     * @param  array<string, int|string>  $asked
     */
    private function assertOffered(array $people, array $asked): void
    {
        // Both clients say which company is being looked at, and one that is not is not found.
        $looking = isset($asked['company']) ? ['companies' => $asked['company']] : [];
        $answer = $this->actingAs($this->manager)->getJson(self::at([...$asked, ...$looking]))->assertOk();

        self::assertEqualsCanonicalizing(array_map(intval(...), $people), $answer->json('data.*.id'));
        self::assertSame(['id', 'name', 'sign_in'], array_keys($answer->json('data.0')));
    }

    /** @param  array<string, int|string>  $asked */
    private static function at(array $asked): string
    {
        return '/api/v1/legal/tasks/people?'.http_build_query($asked);
    }
}
