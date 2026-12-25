<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/** One step of a plan or a playbook: what is to come out, by which method or skill, by whom and after what. */
final readonly class PlanStep
{
    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array<string, mixed>  $input
     * @param  list<string>  $after  keys of the steps before it
     * @param  string|null  $role  key of a template, where nobody is chosen yet
     * @param  string|null  $method  key of a kind of work, where it is not one skill alone
     * @param  bool  $mayBeMissing  whether the rest goes on without it, and says so
     * @param  string|null  $why  why it cannot be done as it stands: nobody, or what keeps them from it
     * @param  int|null  $reviewer  a person who looks at its result, where the one of the employee is not enough
     * @param  list<int>  $instead  others at work here who could do it, by their number, the most free first
     */
    public function __construct(
        public string $key,
        public array $title,
        public ?string $skill,
        public array $input = [],
        public array $after = [],
        public ?int $deployment = null,
        public ?string $role = null,
        public string $risk = 'routine',
        public ?string $result = null,
        public ?string $method = null,
        public bool $mayBeMissing = false,
        public ?string $why = null,
        public ?int $reviewer = null,
        public array $instead = [],
    ) {}

    /** @param  array<string, mixed>  $but */
    public function with(array $but): self
    {
        return new self(...$but + get_object_vars($this));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param  array<string, mixed>  $kept */
    public static function read(array $kept): self
    {
        return new self(...array_intersect_key($kept, get_class_vars(self::class)));
    }

    /** Of what it is and who has it, and not of what stands before it. */
    public function digest(): string
    {
        $input = $this->input;
        ksort($input);

        return hash('sha256', (string) json_encode([$this->key, $this->skill, $this->method, $input, $this->deployment, $this->risk], JSON_UNESCAPED_UNICODE));
    }
}
