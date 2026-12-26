<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Redactor;
use App\Models\Task;
use App\Models\WorkforceOrder;

/**
 * Work as somebody asks for it. The office, who asks and on whose behalf come from whoever acts, never from here.
 *
 * Checked by {@see DraftRules}, carried out by {@see OrderBoard}.
 */
final readonly class OrderDraft
{
    /** What the input of a piece of work may hold, and nothing else. `method` names a kind of work, `skill` holds its fields; a skill checks its own part. */
    public const INPUT = ['question', 'instructions', 'period', 'companies', 'activity', 'records', 'choices', 'method', 'skill'];

    /** What is said of the result that is asked for. */
    public const EXPECTS = ['result', 'form', 'parts', 'evidence', 'language', 'words'];

    public const FORMS = ['answer', 'report', 'table', 'draft', 'list', 'decision_paper'];

    /**
     * @param  Task|null  $task  work that stands on the board already, a duty, an action, a plan: it stays that one
     * @param  array<string, mixed>  $input  keys of {@see INPUT}
     * @param  array<string, mixed>  $expects  keys of {@see EXPECTS}; `result` says what is to come out
     * @param  list<array{type: string, id: int|string, version?: int|string|null}>  $sources
     * @param  array<string, mixed>  $limits  less than the employee may, and never more: {@see OrderLimits}
     * @param  list<int>  $after  what has to be finished before it, by number
     * @param  list<int>  $resultsOf  the same, and it is given what came out of them
     * @param  string|null  $dueOn  a day, on the calendar of the company
     * @param  list<string>  $needs  permissions its reader has to hold beside the door
     * @param  string|null  $key  of the click, the turn or the event it came with: the same one twice is one order
     * @param  string|null  $about  the matter it is about, where a rule or an alert gives it
     * @param  string|null  $evidence  a digest of what speaks for it. The same matter is taken up again on another one only
     * @param  int|null  $meeting  the meeting it is a part of, or came out of
     * @param  bool  $begins  whether it goes to work at once, or stands as planned until somebody says so
     */
    public function __construct(
        public string $title,
        public string $purpose,
        public ?Assignee $to = null,
        public string $kind = 'direct',
        public ?string $detail = null,
        public ?Task $task = null,
        public ?WorkforceOrder $parent = null,
        public ?int $project = null,
        public ?int $department = null,
        public ?int $responsible = null,
        public ?Assignee $reviewer = null,
        public ?string $skill = null,
        public ?string $playbook = null,
        public array $input = [],
        public array $expects = [],
        public array $sources = [],
        public array $limits = [],
        public array $after = [],
        public array $resultsOf = [],
        public string $priority = 'normal',
        public ?string $dueOn = null,
        public string $risk = 'routine',
        public ?string $expectedOutcome = null,
        public ?string $lookOn = null,
        public array $needs = [],
        public ?string $cameFrom = null,
        public ?int $cameFromId = null,
        public ?string $key = null,
        public ?string $about = null,
        public ?string $evidence = null,
        public bool $begins = true,
        public ?int $meeting = null,
    ) {}

    /** The same without a password or a key somebody typed into it: it would stand in every copy, paper and run of the work. */
    public function withoutSecrets(): self
    {
        $words = static fn (?string $one): ?string => $one === null ? null : Redactor::string($one);

        return new self(...[...get_object_vars($this),
            'title' => (string) $words($this->title), 'purpose' => (string) $words($this->purpose), 'detail' => $words($this->detail), 'expectedOutcome' => $words($this->expectedOutcome),
            'input' => Redactor::array($this->input), 'expects' => Redactor::array($this->expects),
        ]);
    }

    /** What the work rests on, so that a change of it is seen. */
    public static function digest(string $purpose, array $input, array $expects, array $sources): string
    {
        return hash('sha256', (string) json_encode(self::inOrder(['purpose' => trim($purpose), 'input' => $input, 'expects' => $expects, 'sources' => $sources]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** The key under which it is taken up once, or null where nothing says that it could come twice. */
    public function onceAs(): ?string
    {
        return match (true) {
            $this->key !== null => 'k:'.hash('sha256', $this->key),
            $this->about !== null => 'a:'.hash('sha256', $this->about.'|'.($this->evidence ?? '')),
            default => null,
        };
    }

    private static function inOrder(array $of): array
    {
        if (! array_is_list($of)) {
            ksort($of);
        }

        return array_map(static fn (mixed $one): mixed => is_array($one) ? self::inOrder($one) : $one, $of);
    }
}
