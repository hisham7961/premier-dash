<?php

declare(strict_types=1);

namespace App\Domain\Sync\Practice;

use App\Domain\Business\Practice\BooksOfInvention;
use App\Domain\Odoo\Providers\MockOdooProvider;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

/** Reads the records of an invented account as those of a real one are read, step by step, from files that go at once. */
final readonly class ReadsBooksOfInvention implements BooksOfInvention
{
    public function write(array $companies): array
    {
        // Never beside what belongs to somebody: whoever asks takes all of it back.
        DB::transactionLevel() > 0 || throw new LogicException('Books of invention are written inside a transaction that is taken back.');

        $files = new FixtureStore(sys_get_temp_dir().'/premier-practice-'.Str::uuid());

        try {
            foreach ((new StoryInOdooWords)->of($companies) as $model => $records) {
                $files->put($model, $records);
            }

            $account = OdooConnection::query()->create(['name' => 'Practice', 'base_url' => 'https://practice.invalid', 'provider' => 'mock', 'is_active' => true, 'initial_sync_completed_at' => now()]);
            $reading = new SyncRunner($account, new MockOdooProvider($files));

            foreach (MapperRegistry::keys() as $step) {
                $read = $reading->run($step, 'initial');
                in_array($read->status, ['succeeded', 'skipped'], true) || throw new RuntimeException("The invented books could not be read: {$step}, {$read->error_summary}");
            }

            (new PostSyncPasses($account))->runAll();
            $read = Company::query()->withoutGlobalScopes()->where('odoo_connection_id', $account->id)->orderBy('odoo_id')->get();

            return array_values($read->all());
        } finally {
            $files->clear();
        }
    }

    public function products(Company $of): array
    {
        return Product::query()->withoutGlobalScopes()->where('odoo_connection_id', $of->odoo_connection_id)->whereNotNull('default_code')->pluck('id', 'default_code')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
