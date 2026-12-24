<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\WithoutAModel;
use App\Models\User;
use Illuminate\Console\Command;

/** Runs of the evaluation what needs no model, as one person over one company, and says what was not run. */
final class EvaluateWithoutAModel extends Command
{
    protected $signature = 'premier:ai-evaluation
        {--user= : The number of the person whose permissions it runs with}
        {--company= : The number of the legal entity the lookups are asked about}
        {--category=strategy : The part of the questions to ask}
        {--json : Print the report as JSON}';

    protected $description = 'Ask the evaluation questions that need no model, and report the sample, time and failures. Nothing is written or sent.';

    public function handle(WithoutAModel $evaluation): int
    {
        $reader = User::query()->with(['role.permissions', 'permissionOverrides'])->where('is_active', true)->find((int) $this->option('user'));
        $category = (string) $this->option('category');

        if (! $reader instanceof User || (int) $this->option('company') < 1 || ! in_array($category, BenchmarkCategory::ALL, true)) {
            $this->error('Name an active person with --user, a legal entity with --company, and a category of the evaluation.');

            return self::INVALID;
        }

        $told = $evaluation->run($category, $reader, (int) $this->option('company'));

        if ($this->option('json')) {
            $this->line((string) json_encode($told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        ['sample' => $sample, 'specialists' => $right, 'lookups' => $lookups, 'model' => $model] = $told;
        $this->line("Questions: {$sample['cases']} ({$category}, version {$told['corpus_version']})");
        $this->line("Sent to the right specialist: {$right['right']} of {$right['of']}".($right['elsewhere'] === [] ? '' : '. Not: '.implode(', ', $right['elsewhere'])));
        $this->line("Lookups that answered: {$lookups['answered']} of {$lookups['of']}, refused: {$lookups['refused']}, failed: {$lookups['failed']}");

        foreach ($lookups['not_answered'] as $one) {
            $this->line("  {$one['id']}  {$one['tool']}  {$one['why']}");
        }

        $this->line($told['milliseconds'] === null ? 'Time: nothing was looked up' : "Time of a lookup: {$told['milliseconds']['median']} ms in the middle, {$told['milliseconds']['longest']} ms at most");
        $this->line('Cost: none, nothing was sent to a model');
        $this->line("Answers of a model: not run ({$model['not_run']} questions). {$model['why']['en']}");

        // A question that went elsewhere is a finding of the evaluation. A lookup that broke is a fault here.
        return $lookups['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
