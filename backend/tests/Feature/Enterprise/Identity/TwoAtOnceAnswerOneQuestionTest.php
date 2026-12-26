<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\FabricEntityLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** Two people answer one question at the same moment: one of them did, and the other is told so. */
final class TwoAtOnceAnswerOneQuestionTest extends TestCase
{
    use EnterpriseWorld;
    use ThingsOfTheWorld;
    use WorkersOfTheirOwn;

    #[Test]
    public function of_two_people_with_opposite_answers_one_is_heard_and_the_other_told(): void
    {
        $this->openTheEnterprise();
        $of = $this->sources($this->ours);
        $this->offers($of['store'], 'p1', ['name' => 'Rose night cream']);
        $this->offers($of['storeTwo'], 'q1', ['name' => 'Rose night creme']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $with = [(string) $this->ours->id, (string) $question->id, (string) $this->thing($question->fabric_entity_id)->lock_version];
        $came = $this->atOnce(self::class, [[...$with, (string) $this->owner->id, 'yes'], [...$with, (string) $this->insider->id, 'no'], [...$with, (string) $this->owner->id, 'yes']]);

        $this->assertCount(1, array_filter($came, static fn (array $one): bool => $one['said'] === 'done'), json_encode($came));
        $this->assertSame([], array_diff(array_column($came, 'said'), ['done', 'answered_already', 'changed_meanwhile']));
        $this->assertSame(1, DB::table('fabric_entity_changes')->count());
        $this->assertCount(0, $this->questions($this->ours));
    }

    /** @return array{said: string} */
    public static function work(string $company, string $question, string $lock, string $who, string $answer): array
    {
        return app(InsideOneCompany::class)->run((int) $company, static function () use ($question, $lock, $who, $answer): array {
            $asked = FabricEntityLink::query()->findOrFail((int) $question);
            $decision = new Decision(User::query()->findOrFail((int) $who), 'Seen beside each other', (int) $lock);

            try {
                $answer === 'yes' ? app(Things::class)->link($asked, $decision) : app(Things::class)->reject($asked, $decision);
            } catch (DecisionRefused $no) {
                return ['said' => $no->why];
            }

            return ['said' => 'done'];
        });
    }
}
