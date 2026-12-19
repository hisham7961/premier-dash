<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Tools\ToolRegistry;

/**
 * What a benchmark score is a score *of* — V3 §40's versioning.
 *
 * §40: *"Use versioned evaluation cases, prompts, tool schemas, provider settings, and model
 * identifiers."* Four of the five are recorded on every run; this class supplies the two that are
 * properties of the running code rather than of the request.
 *
 * Both are content digests for the reason `BenchmarkCorpus` gives: a hand-kept version number is a
 * promise somebody forgets. A digest cannot drift from the thing it describes, so two runs whose
 * digests match were measured against the same instructions and the same argument shapes, and two
 * whose digests differ are not comparable however close their scores are. That is a claim a reader
 * of the comparison screen needs to be able to make.
 */
final class BenchmarkVersions
{
    /** A digest of every tool's purpose, permission, ceiling and argument schema. */
    public static function toolSchemas(): string
    {
        return self::digest(app(ToolRegistry::class)->schemas());
    }

    /**
     * A digest of the specialist profiles, which are the prompt.
     *
     * The instructions a model is given are assembled from the profile that took the question —
     * its purpose, its tasks, the tools it may call, its output schema and its written
     * instructions. Change any of those and the model is being asked something different, which is
     * exactly what a version is for.
     */
    public static function prompts(): string
    {
        $profiles = [];

        foreach (AgentRegistry::all() as $key => $profile) {
            $profiles[$key] = [
                'purpose' => $profile->purpose,
                'tasks' => $profile->tasks,
                'tools' => $profile->tools,
                'capabilities' => $profile->capabilities,
                'sensitivity_ceiling' => $profile->sensitivityCeiling,
                'max_turns' => $profile->maxTurns,
                'output_schema' => $profile->outputSchema,
                'instructions' => $profile->instructions,
            ];
        }

        ksort($profiles);

        return self::digest($profiles);
    }

    /** @param  array<string, mixed>  $subject */
    private static function digest(array $subject): string
    {
        return substr(hash('sha256', json_encode(
            $subject,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        )), 0, 16);
    }
}
