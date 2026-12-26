<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Support\WorkTurns;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The employees of the workforce work with what the platform had before them: one board of tasks, one gate for
 * approvals, one ledger of what models cost, one trail, one way to a model, one clock of turns, one place for talks,
 * one sender of notices.
 *
 * Each is written by one class of the whole platform, and the workforce goes through it like everybody else.
 */
final class TheWorkforceRestsOnWhatStoodTest extends TestCase
{
    /** @return array<string, array{0: class-string, 1: string, 2: string}> the one that does it, what doing it elsewhere would look like, and an example of that */
    public static function doneOnce(): array
    {
        return [
            'puts work on the board' => [TaskBoard::class, self::writes('Task', 'tasks'), 'Task::query()->create(["title" => $title]);'],
            'records an approval' => [ApprovalGate::class, self::writes('Approval', 'approvals'), 'DB::table(\'approvals\')->insert($row);'],
            'writes what something cost' => [BudgetKeeper::class, self::writes('AiSpend', 'ai_spend'), '$row = new AiSpend;'],
            'writes on the trail' => [AuditLogger::class, self::writes('AuditLog', 'audit_logs'), 'AuditLog::query()->forceCreate($line);'],
            'takes a turn by the clock' => [WorkTurns::class, self::writes('WorkTurn', 'work_turns'), 'WorkTurn::query()->insertOrIgnore($turn);'],
            'keeps a talk with the assistant' => [Conversations::class, self::writes('AiConversation', 'ai_conversations'), 'AiConversation::create($talk);'],
            'tells somebody something' => [NotificationDispatcher::class, self::writes('Notification', 'notifications'), 'Notification::query()->firstOrCreate($key, $told);'],
            'asks a language model' => [AiChat::class, '#chat/completions|\bapi\.(?:openai|anthropic)\b#', '$http->post($at."/chat/completions", $asked);'],
        ];
    }

    #[Test]
    #[DataProvider('doneOnce')]
    public function what_the_platform_does_in_one_place_the_workforce_has_done_there(string $by, string $pattern, string $example): void
    {
        // A pattern that could not find its own example would find nothing anywhere.
        self::assertMatchesRegularExpression($pattern, $example);

        $does = [];
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            if (preg_match($pattern, $file->getContents()) === 1) {
                $does[] = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            }
        }

        self::assertSame([$by], $does);
    }

    private static function writes(string $model, string $table): string
    {
        return "/\\b{$model}::(?:query\\(\\)[^;]*->)?(?:create|forceCreate|firstOrCreate|updateOrCreate|insert\\w*|upsert)\\(|\\bnew {$model}\\b(?!\\w)|table\\('{$table}'\\)->(?:insert|upsert|update)/";
    }
}
