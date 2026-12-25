<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Skills\Ways\CostsSomething;
use App\Domain\Workforce\Skills\Ways\NotWithout;
use App\Domain\Workforce\Skills\Ways\Way;
use App\Models\WorkforceOffice;

/**
 * A skill of the library: its definition, the act it is, what it needs, and the ways it takes to its answer. What it
 * can do stands here and in its ways, in code; no text and no result adds to it.
 */
final readonly class Ability implements Skill
{
    /**
     * @param  string  $act  of the closed list of acts
     * @param  list<Way>  $ways
     * @param  list<string>  $opens  permissions that open more of the answer to whoever holds them, and that it does without
     * @param  list<string>  $instead  skills that do part of it where this one cannot, by key
     * @param  string|null  $piece  the part of the workforce that answers for it, where that is another one
     */
    public function __construct(
        private SkillDefinition $definition,
        public string $act,
        public array $ways,
        public array $opens = [],
        public array $instead = [],
        public ?string $piece = null,
    ) {}

    public function definition(): SkillDefinition
    {
        return $this->definition;
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return $this->standingWithout(app(OfficeNeeds::class)->missing($this->definition->needs, $office), $office);
    }

    /**
     * The same, where somebody who asks for many of them looked up already what is not there.
     *
     * @param  list<string>  $notThere  needs the office does not meet, of any skill
     */
    public function standingWithout(array $notThere, WorkforceOffice $office): Standing
    {
        $answer = $this->answeredElsewhere();

        if ($this->piece !== null && $answer === null) {
            return Standing::notReady('its_piece_is_not_there', ['piece:'.$this->piece]);
        }

        $missing = array_values(array_intersect($this->definition->needs, $notThere));

        return $missing === [] ? ($answer?->standing($office) ?? Standing::ready()) : Standing::notReady('something_is_missing', $missing);
    }

    public function run(SkillCall $call): SkillResult
    {
        $answer = $this->answeredElsewhere();

        if ($this->piece !== null) {
            return $answer?->run($call) ?? SkillResult::without(SkillResult::REFUSED, 'its_piece_is_not_there');
        }

        $reading = new Reading(app()->getLocale());
        $parts = 0;

        foreach ($this->ways as $at => $way) {
            if (! $call->pulse->beat($this->definition->key, $at, count($this->ways))) {
                return SkillResult::without(SkillResult::FAILED, 'stopped');
            }

            try {
                $parts += Parts::orSay($reading, static fn (): int => $way->take($call, $reading)) ?? 1;
            } catch (NotWithout $first) {
                return new SkillResult(SkillResult::NEEDS_INPUT, 'say_first', unknown: ['input:'.$first->field]);
            }
        }

        return $reading->result($parts);
    }

    /** The most a use may take. Null where nobody can say, and then a purse that has a limit says no. */
    public function atMost(): Amounts
    {
        if ($this->definition->cost === 'none') {
            return Amounts::nothing();
        }

        foreach ($this->ways as $way) {
            if ($way instanceof CostsSomething) {
                return $way->atMost();
            }
        }

        return new Amounts;
    }

    /** Every permission any part of it may ask for: what it cannot do without and what opens more. @return list<string> */
    public function mayUse(): array
    {
        return array_values(array_unique([...$this->definition->permissions, ...$this->opens]));
    }

    /** Of everything that makes it do what it does. What it is called is not in it. */
    public function digest(): string
    {
        $is = $this->definition;

        return hash('sha256', (string) json_encode([
            $is->key, $is->version, $is->input, $is->output, $is->permissions, $this->opens, $is->data, $is->reach, $is->effect, $is->review, $is->cost, $is->fits, $is->needs, $is->tests,
            $this->act, $this->piece, array_map(static fn (Way $way): string => $way->named(), $this->ways),
        ]));
    }

    private function answeredElsewhere(): ?AnswersASkill
    {
        foreach ($this->piece === null ? [] : app()->tagged(AnswersASkill::class) as $one) {
            if ($one->key() === $this->definition->key) {
                return $one;
            }
        }

        return null;
    }
}
