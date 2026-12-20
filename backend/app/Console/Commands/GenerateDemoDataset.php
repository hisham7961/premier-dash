<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Odoo\Fixtures\DemoDatasetGenerator;
use App\Domain\Odoo\Support\FixtureStore;
use Illuminate\Console\Command;

class GenerateDemoDataset extends Command
{
    protected $signature = 'premier:generate-demo
                            {--months=26 : How many months of history to generate}
                            {--fresh : Delete the existing dataset first}';

    protected $description = 'Generate the demo dataset in Odoo record shape (served by the mock provider)';

    public function handle(): int
    {
        $store = FixtureStore::default();

        if ($this->option('fresh')) {
            $store->clear();
            $this->line('Cleared existing fixtures.');
        }

        $this->info('Generating demo dataset…');

        $generator = new DemoDatasetGenerator($store, (int) $this->option('months'));
        $counts = $generator->generate();

        $rows = [];

        foreach ($counts as $model => $count) {
            $rows[] = [$model, number_format($count)];
        }

        $this->table(['Odoo model', 'Records'], $rows);
        $this->newLine();
        $this->info('Written to '.$store->path());
        $this->comment('This is fictional demo data. It is served only through a connection whose provider is "mock".');

        return self::SUCCESS;
    }
}
