<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Talk\MessageDraft;
use App\Domain\Workforce\Talk\Messages;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAtAnOffice;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\RemembersInAnOffice;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** One specialist shared by the offices of two owners, at work in both in the same moment. */
final class OneSpecialistInTwoOfficesTest extends TestCase
{
    use LooksAtAnOffice;
    use PaysForTheWorkforce;
    use RemembersInAnOffice;
    use WorkersOfTheirOwn;

    #[Test]
    public function at_work_in_both_at_once_it_shows_each_office_nothing_of_the_other(): void
    {
        $this->openTheMemory([P::WORKFORCE_ASSIGN, P::WORKFORCE_VIEW_COSTS, P::WORKFORCE_VIEW_AUDIT, P::WORKFORCE_USE_AI, P::SALES_VIEW, P::FINANCE_VIEW]);
        $this->priced = $this->pricedModel('invented');
        $shared = $this->pastTheDoors(fn (): WorkforceEmployee => WorkforceEmployee::query()->create(['kind' => WorkforceEmployee::SHARED, 'name_en' => 'Nora', 'name_ar' => 'نورة', 'title_en' => 'Analyst', 'title_ar' => 'محللة', 'look' => [], 'created_by' => $this->owner->id]));
        $sides = [
            $this->side($this->oursOffice, $this->insider, $shared, ['value' => '111.111', 'cost' => '0.1100', 'mark' => 'Alderbrook']),
            $this->side($this->theirsOffice, $this->stranger, $shared, ['value' => '222.222', 'cost' => '0.2200', 'mark' => 'Birchwood']),
        ];

        // Two workers, each at its own, let go together.
        $values = json_encode(array_combine(array_map(static fn (array $side): int => $side['office']->id, $sides), array_column($sides, 'value')), JSON_THROW_ON_ERROR);
        $this->atOnce(self::class, array_map(static fn (array $side): array => [(string) $side['order']->id, $values], $sides));
        $runs = DB::table('workforce_runs')->orderBy('id')->get();
        $this->assertCount(2, $runs);
        $this->assertLessThan($runs->min('ended_at'), $runs->max('began_at'), 'One had ended before the other began, so this shows nothing.');

        foreach ($sides as $at => $side) {
            $this->assertSame(Stage::Completed, $this->stageOf($side['order']), (string) $side['order']->stage_reason);
            $this->looksAround($side, $sides[1 - $at]);
        }
    }

    /** What stands in an office of its own before the work begins: work, something remembered, money spent and a message. */
    private function side(WorkforceOffice $office, User $reader, WorkforceEmployee $shared, array $is): array
    {
        $deployment = $this->employ($office, ['skills' => [['key' => 'sales', 'version' => 1]], 'permissions' => []], employee: $shared);
        $order = $this->order($office, $deployment, ['stage' => 'queued', 'skill_key' => 'sales', 'expects' => ['result' => 'What was earned']], $reader);
        $this->pastTheDoors(static fn () => Task::query()->withoutGlobalScopes()->whereKey($order->task_id)->update(['title' => "The sales of {$is['mark']}"]));
        $this->kept($this->me($reader, $office), new ToKeep('lesson', 'The sales of the season', "{$is['mark']} closes in March", layer: 'employee', deploymentId: (int) $deployment->id));
        $this->budget($office, '50.00');
        $this->paid($this->employeeFor($office, $deployment, $order, $reader), $is['cost']);
        [, $problems] = $this->inOffice($office, $reader, fn (): array => app(Messages::class)->send(new MessageDraft(kind: 'note', words: "{$is['mark']} asks for the figures", about: ['order', (int) $order->id], to: Assignee::employee($deployment)), $this->me($reader, $office)));
        $this->assertSame([], $problems);

        return $is + ['office' => $office, 'reader' => $reader, 'deployment' => $deployment, 'order' => $order];
    }

    /** Everything that office says to its reader. */
    private function looksAround(array $here, array $there): void
    {
        $result = (int) $this->results($here['order'])->sole()->id;
        $its = (int) $this->results($there['order'])->sole()->id;
        [$one, $order] = [$here['deployment']->id, $here['order']->id];
        $pages = [
            'orders' => $here['mark'], "orders/{$order}" => $here['mark'], 'results' => null, "results/{$result}" => $here['value'],
            'knowledge' => $here['mark'], 'messages?box=all' => $here['mark'], 'costs' => null, 'costs/entries' => null, 'costs/load' => null, 'now' => null, 'tower' => null, 'day' => null,
            'employees' => 'Nora', "deployments/{$one}" => 'Nora', "deployments/{$one}/history" => null, "performance/{$one}" => null, "figures/d{$one}" => 'Nora', 'organisation' => 'Nora', 'trail' => null, 'search?q=nora' => 'Nora',
        ];

        foreach ($pages as $page => $says) {
            $told = $this->ask($page, $here)->assertOk()->getContent();
            $says === null || $this->assertStringContainsString($says, $told, $page);

            foreach ([$there['mark'], $there['value'], $there['cost'], "\"d{$there['deployment']->id}\"", "/workforce/work/{$there['order']->id}\"", "/workforce/results/{$its}\""] as $foreign) {
                $this->assertStringNotContainsString($foreign, str_replace('\/', '/', $told), "{$page} of an office tells of the other.");
            }
        }

        foreach (["orders/{$there['order']->id}", "results/{$its}", "deployments/{$there['deployment']->id}", "figures/d{$there['deployment']->id}", "performance/{$there['deployment']->id}"] as $foreign) {
            $this->assertContains($this->ask($foreign, $here)->status(), [403, 404], $foreign);
        }

        // What it spent and what it was asked are its own, to the number.
        $this->assertCount(1, $this->ask('costs/entries', $here)->json('data'));
        $this->assertSame([(int) $order], $this->ask('orders', $here)->json('data.*.id'));
        // What it remembers for one it is not told at work for the other: what it learned there, and the one work it did there.
        $this->assertSame(["{$here['mark']} closes in March", 'To know what is earned'], $this->told($this->through($here['deployment'], $here['reader'], $here['office']), 'The sales of the season'));
        // And in the picture it does here what it does here. That it is at work elsewhere is not said to who may not enter there.
        $figure = $this->figure($here['deployment'], $here['reader'], $here['office']);
        $this->assertNull($figure['elsewhere']);
        $this->assertNotSame('working', $figure['state']);
    }

    private function ask(string $page, array $side): TestResponse
    {
        return $this->actingAs($side['reader'], 'sanctum')->getJson("/api/v1/workforce/offices/{$side['office']->id}/{$page}");
    }

    /** @return array{run: int, did: int} */
    public static function work(string ...$with): array
    {
        // Either may be given the run of the other, and says what is earned where that one works.
        return WorkersAtOnceTest::does((int) $with[0], static fn (ActingFor $acting): SkillResult => self::found(json_decode($with[1], true, 4, JSON_THROW_ON_ERROR)[$acting->office->id]), 1_500_000);
    }
}
