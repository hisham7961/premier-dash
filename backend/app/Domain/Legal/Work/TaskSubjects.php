<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Legal\Worded;
use App\Models\Concerns\ReadWithItsNeeds;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * What work may be about besides the records of the legal centre, and which kinds of work there are for it.
 *
 * Filled by the application's providers, as `DecisionRules` is for approvals: this module names no other.
 * There is one board, one list and one trail for all of it. What the legal centre itself gives out is not
 * here, and nothing that holds for it is changed by what is registered.
 */
final class TaskSubjects
{
    /** @var array<string, class-string<TaskSubject>> by the name the record has on a piece of work */
    private array $rules = [];

    /** @var array<string, class-string<Model>> the records that say themselves what their reader has to hold */
    private array $withNeeds = [];

    /** @var array<string, class-string<Model>> the same of an office of the workforce */
    private array $withNeedsInAnOffice = [];

    /** @var array<string, TaskKind> */
    private array $kinds = [];

    /** @var array<string, string> the record each kind is about */
    private array $about = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<Model>  $record
     * @param  class-string<TaskSubject>  $rule
     */
    public function register(string $record, string $rule, TaskKind $kind, TaskKind ...$more): void
    {
        $name = (new $record)->getMorphClass();
        $this->rules[$name] = $rule;

        if (in_array(ReadWithItsNeeds::class, class_uses_recursive($record), true)) {
            $this->withNeeds[$name] = $record;
        }

        if (in_array(ReadWithItsNeedsInAnOffice::class, class_uses_recursive($record), true)) {
            $this->withNeedsInAnOffice[$name] = $record;
        }

        foreach ([$kind, ...$more] as $one) {
            if (($this->about[$one->key] ?? $name) !== $name) {
                throw new InvalidArgumentException("The work called '{$one->key}' is about something else already.");
            }

            $this->kinds[$one->key] = $one;
            $this->about[$one->key] = $name;
        }
    }

    /** @return array<string, class-string<Model>> by the name the record has on a piece of work */
    public function withNeeds(): array
    {
        return $this->withNeeds;
    }

    /** @return array<string, class-string<Model>> */
    public function withNeedsInAnOffice(): array
    {
        return $this->withNeedsInAnOffice;
    }

    /** @return list<string> the kinds of work of an office, which nobody has to whom that office is closed */
    public function ofAnOffice(): array
    {
        return array_keys(array_filter($this->kinds, static fn (TaskKind $kind): bool => str_starts_with($kind->permission, 'workforce.')));
    }

    public function kind(?string $key): ?TaskKind
    {
        return $key === null ? null : ($this->kinds[$key] ?? null);
    }

    public function ruleFor(?Model $record): ?TaskSubject
    {
        $rule = $record === null ? null : ($this->rules[$record->getMorphClass()] ?? null);

        return $rule === null ? null : $this->container->make($rule);
    }

    /** Whether work of this kind can be about this record: a record of the legal centre has the legal kinds, and any other its own. */
    public function goTogether(string $kind, Model $record): bool
    {
        return isset($this->rules[$record->getMorphClass()])
            ? ($this->about[$kind] ?? null) === $record->getMorphClass()
            : ! isset($this->kinds[$kind]);
    }

    /** @return list<string> the kinds whose words this reader is not told */
    public function closedTo(?User $reader): array
    {
        return array_keys(array_filter($this->kinds, static fn (TaskKind $kind): bool => $reader?->hasPermission($kind->permission) !== true));
    }

    /** @return list<string> the kinds about a company as one, which nobody has who holds a part of its books */
    public function aboutTheWhole(): array
    {
        return array_keys(array_filter($this->kinds, static fn (TaskKind $kind): bool => CompanyAuthority::isAboutTheWhole($kind->permission)));
    }

    /**
     * What a kind of work is called, whoever gives it out.
     *
     * @return array{code: string, en: string, ar: string}
     */
    public static function called(string $kind): array
    {
        $registered = app(self::class)->kind($kind);

        return $registered === null ? Worded::of('task_kind', $kind) : ['code' => $kind, 'en' => $registered->en, 'ar' => $registered->ar];
    }

    /**
     * What a piece of work is called, where its record names it and nobody typed another name.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function titleOf(Task $task): ?array
    {
        $subjects = app(self::class);
        $title = $subjects->kind((string) $task->kind) === null ? null : $subjects->ruleFor($task->subject)?->title($task->subject);

        return $title !== null && $title['en'] === (string) $task->title ? $title : null;
    }
}
