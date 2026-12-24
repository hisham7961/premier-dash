<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** What a score came to, how much of it is known, and what stands in the way whatever it came to. */
final readonly class Score implements JsonSerializable
{
    /**
     * @param  string|null  $value  0 to 100 as a decimal, null where too little is known
     * @param  string  $coverage  the share of the weights that is known, out of 100
     * @param  list<ScorePart>  $parts
     * @param  list<Said>  $blockers  told beside any value, a high one as well
     * @param  Said|null  $whyNone  why there is no value
     */
    public function __construct(
        public string $model,
        public int $modelVersion,
        public ?string $value,
        public string $coverage,
        public array $parts,
        public array $blockers = [],
        public ?Said $whyNone = null,
    ) {}

    /** @param  list<ScorePart>  $parts  told beside the others, and counted with none of them */
    public function beside(array $parts): self
    {
        return $parts === [] ? $this : new self(
            $this->model, $this->modelVersion, $this->value, $this->coverage, [...$this->parts, ...$parts], $this->blockers, $this->whyNone,
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'model' => $this->model, 'model_version' => $this->modelVersion, 'value' => $this->value, 'coverage' => $this->coverage,
            'parts' => $this->parts, 'blockers' => $this->blockers, 'why_none' => $this->whyNone,
        ];
    }
}
