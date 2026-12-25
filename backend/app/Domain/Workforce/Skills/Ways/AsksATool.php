<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Workforce\Skills\Answers;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\LegalEntity;

/**
 * Asks one tool of the registry, of each set of books or of each company by itself. The registry asks for the right
 * again and holds every guardrail; which tool it is stands in the definition and never in an answer or a text.
 */
final readonly class AsksATool implements Way
{
    /** One set of books in Odoo after the other. */
    public const BOOKS = 'books';

    /** One company after the other, with or without books. */
    public const COMPANY = 'company';

    /** The companies of the office together, for what compares them side by side by itself. */
    public const OFFICE = 'office';

    /**
     * @param  array<string, mixed>  $always  arguments that belong to the skill
     * @param  array<string, array<string, mixed>>  $takes  fields it takes in besides, handed on under their name
     * @param  list<string>  $requires
     * @param  bool  $overDays  whether it is about a span of days
     * @param  bool  $anyDays  whether it takes two days beside the spans that have a name
     * @param  bool  $twice  asked in both languages, for a tool that says its findings in one
     * @param  array{figures: list<string>|null, tables: list<string>|null}|null  $gives
     */
    public function __construct(
        private string $tool,
        private string $of,
        private array $always = [],
        private array $takes = [],
        private array $requires = [],
        private bool $overDays = false,
        private bool $twice = false,
        private bool $anyDays = false,
        private ?array $gives = null,
    ) {}

    public function tool(): string
    {
        return $this->tool;
    }

    public function takes(): array
    {
        return ($this->overDays ? array_slice(Fields::days(), 0, $this->anyDays ? null : 1) : []) + $this->takes;
    }

    public function requires(): array
    {
        return $this->requires;
    }

    public function gives(): array
    {
        return $this->gives ?? ['figures' => null, 'tables' => null];
    }

    public function named(): string
    {
        return 'tool '.$this->tool.' '.$this->of.' '.json_encode($this->always);
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $ask = fn (Part $part) => $this->ask($call, $reading, $part);
        $parts = app(Parts::class);

        if ($this->of === self::OFFICE) {
            $ask(new Part(LegalEntity::query()->whereKey($call->for->office->companyIds())->orderBy('id')->firstOrFail()));

            return 1;
        }

        return $this->of === self::BOOKS ? $parts->eachBook($call, $reading, $ask) : $parts->eachCompany($call, $ask);
    }

    private function ask(SkillCall $call, Reading $reading, Part $part): void
    {
        $registry = app(ToolRegistry::class);
        $arguments = $this->arguments($call->input);
        $in = static fn (string $language): ToolContext => new ToolContext($call->for->user, app(CompanyContext::class), $language, $part->book['currency'] ?? null);
        $other = $reading->language === 'ar' ? 'en' : 'ar';

        try {
            $answer = $registry->invoke($this->tool, $arguments, $in($reading->language));
            $again = $this->twice ? self::speaking($other, fn () => $registry->invoke($this->tool, $arguments, $in($other))) : null;
        } catch (ToolRefused $refused) {
            [$state, $why] = match ($refused->reason) {
                // What it was asked for by the skill itself is nothing the asker could put right.
                ToolRefused::BAD_ARGUMENTS => array_intersect_key($call->input, $this->takes) === [] ? [SkillResult::REFUSED, 'not_offered_here'] : [SkillResult::NEEDS_INPUT, 'input_does_not_fit'],
                ToolRefused::NO_COMPANIES => [SkillResult::REFUSED, 'no_books_in_odoo'],
                ToolRefused::NOT_TURNED_ON => [SkillResult::REFUSED, 'strategy_is_off'],
                ToolRefused::FAILED, ToolRefused::BUDGET_SPENT, ToolRefused::UNKNOWN_TOOL => [SkillResult::FAILED, 'went_wrong'],
                default => [SkillResult::REFUSED, $refused->reason],
            };
            $reading->without($part, $state, $why);

            return;
        }

        $reading->restsOn($registry->restedOn($this->tool, $arguments, $call->for->user));
        Answers::read($this->tool, $answer, $again, $reading, $part);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function arguments(array $input): array
    {
        $given = array_intersect_key($input, $this->takes);

        if ($this->overDays) {
            $given += match (true) {
                // Two days are a span of their own to a tool, and would be passed over without that word.
                isset($input['from'], $input['to']) => ['range' => 'custom', 'start' => $input['from'], 'end' => $input['to']],
                isset($input['range']) => ['range' => $input['range']],
                $this->tool === 'run_report' => ['range' => 'last_month'],
                default => [],
            };
        }

        return $this->always + $given;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $ask
     * @return T
     */
    private static function speaking(string $language, \Closure $ask): mixed
    {
        $before = app()->getLocale();
        app()->setLocale($language);

        try {
            return $ask();
        } finally {
            app()->setLocale($before);
        }
    }
}
