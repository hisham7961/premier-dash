<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** LiteLLM tells of a day all its models at once, each under its own name. Which key and which person stands there too and is left where it is. */
final readonly class LiteLlm implements ShapesARow
{
    private Counted $use;

    public function __construct()
    {
        $this->use = new Counted([
            'prompt_tokens' => [['prompt_tokens'], 'tokens'], 'cache_read_tokens' => [['cache_read_input_tokens'], 'tokens'], 'cache_write_tokens' => [['cache_creation_input_tokens'], 'tokens'],
            'output_tokens' => [['completion_tokens'], 'tokens'], 'requests' => [['api_requests'], 'requests'], 'failed_requests' => [['failed_requests'], 'requests'],
        ], ['name'], ['name']);
    }

    public function shape(string $dataset, array $told): array
    {
        $rows = [];

        foreach ((array) ($told['breakdown']['models'] ?? []) as $name => $model) {
            $one = ['date' => $told['date'] ?? null, 'name' => (string) $name, 'model' => Charge::code((string) $name)] + (array) ($model['metrics'] ?? []);
            $rows = [...$rows, ...$this->use->shape($dataset, $one)];
        }

        return $rows;
    }
}
