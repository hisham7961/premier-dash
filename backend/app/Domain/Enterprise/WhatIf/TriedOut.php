<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Intelligence\WhatIf\Models\ScenarioModel;
use App\Models\WhatIfScenario;
use Carbon\CarbonImmutable;

/** One scenario as it came out, whether it was tried a moment ago or kept a year ago. */
final readonly class TriedOut
{
    /**
     * @param  array<string, mixed>  $assumed
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $ground
     * @param  list<string>  $needs
     */
    public function __construct(
        public ScenarioModel $model, public int $version, public Asked $ask, public array $assumed, public array $result, public array $ground, public array $needs, public string $groundDigest,
        public string $digest, public CarbonImmutable $startsOn, public CarbonImmutable $endsOn,
    ) {}

    public function page(): Page
    {
        return new Page($this->model, $this->ask->currency, $this->assumed, $this->result, $this->ground);
    }

    /** What stands in the library of it, beside its name. @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'model' => $this->model->key(), 'model_version' => $this->version, 'companies' => array_map(intval(...), $this->ask->companies), 'currency' => $this->ask->currency, 'needs' => $this->needs,
            'starts_on' => $this->startsOn->toDateString(), 'ends_on' => $this->endsOn->toDateString(), 'ground_from' => $this->ask->days->startDate(), 'ground_to' => $this->ask->days->endDate(),
            'ground' => $this->ground, 'assumed' => $this->assumed, 'result' => $this->result, 'digest' => $this->digest,
            // What the question was narrowed to, so that another try can begin with it.
            'definition' => ['of' => (object) $this->ask->of, 'from' => $this->ask->from], 'definition_version' => WhatIfScenario::DEFINITION_VERSION,
        ];
    }
}
