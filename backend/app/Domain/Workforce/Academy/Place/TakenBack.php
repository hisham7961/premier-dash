<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use Illuminate\Cache\CacheManager;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Factory as Caches;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Mail\MailManager;
use Illuminate\Queue\Connectors\NullConnector;
use Illuminate\Queue\QueueManager;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use Throwable;

/**
 * Does something of which nothing remains. The database takes it back; and what a transaction does not hold is put
 * aside while it lasts: kept answers, jobs, files, letters and every way out. What was there before is there again
 * afterwards, whether it went well or not.
 */
final readonly class TakenBack
{
    private const ASIDE = ['cache', 'cache.store', 'cache.psr6', 'queue', 'queue.connection', 'filesystem', 'filesystem.disk', 'filesystem.cloud', 'mail.manager', 'mailer', 'session', 'session.store', HttpClient::class];

    public function __construct(private Application $app) {}

    /**
     * @template T
     *
     * @param  callable(): T  $work  what it gives back has to be plain values: the records are gone
     * @return T
     */
    public function after(callable $work): mixed
    {
        $settings = $this->app->make(Repository::class);
        $was = $settings->get(['cache.default', 'cache.stores', 'queue.default', 'queue.connections', 'filesystems.disks', 'mail.default', 'session.driver']);
        $kept = $this->putAside();
        $files = sys_get_temp_dir().'/premier-practice-'.Str::uuid();
        $level = DB::transactionLevel();

        try {
            $settings->set([
                'cache.stores' => array_map(static fn (): array => ['driver' => 'array', 'serialize' => true], (array) $was['cache.stores']),
                'queue.connections' => array_map(static fn (): array => ['driver' => 'null'], (array) $was['queue.connections']),
                'filesystems.disks' => array_map(static fn (string $disk): array => ['driver' => 'local', 'root' => $files.'/'.$disk, 'throw' => true], array_combine($disks = array_map(strval(...), array_keys((array) $was['filesystems.disks'])), $disks)),
                'mail.default' => 'array',
                'session.driver' => 'array',
            ]);
            $this->leaveNoWayOut();
            DB::beginTransaction();

            return $work();
        } finally {
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }

            $settings->set($was);
            $this->putBack($kept);
            (new Filesystem)->deleteDirectory($files);
        }
    }

    /**
     * One thing after another in the same place, each of them as if none had been before. What it locked is let go.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function andAgain(callable $work): mixed
    {
        $level = DB::transactionLevel();
        DB::beginTransaction();

        try {
            return $work();
        } finally {
            try {
                while (DB::transactionLevel() > $level) {
                    DB::rollBack();
                }
            } catch (Throwable $gone) {
                report($gone);
            }

            $this->app->make(Caches::class)->store()->clear();
        }
    }

    private function leaveNoWayOut(): void
    {
        $this->app->instance('cache', new CacheManager($this->app));
        $this->app->instance('filesystem', new FilesystemManager($this->app));
        $this->app->instance('mail.manager', new MailManager($this->app));
        $this->app->instance(HttpClient::class, (new HttpClient)->preventStrayRequests());
        $queues = new QueueManager($this->app);
        $queues->addConnector('null', static fn (): NullConnector => new NullConnector);
        $this->app->instance('queue', $queues);
        $this->app->instance('session', new SessionManager($this->app));
    }

    /** @return array<string, mixed> what stood there, and what was made for this one piece of work and holds some of it */
    private function putAside(): array
    {
        $names = self::ASIDE;
        $kept = (function () use ($names): array {
            /** @var Container $this */
            return array_intersect_key($this->instances, array_flip([...$names, ...$this->scopedInstances]));
        })->call($this->app);
        $this->forget();

        return $kept;
    }

    /** @param  array<string, mixed>  $kept */
    private function putBack(array $kept): void
    {
        $this->forget();

        foreach ($kept as $name => $one) {
            $this->app->instance($name, $one);
        }
    }

    private function forget(): void
    {
        $this->app->forgetScopedInstances();
        array_map($this->app->forgetInstance(...), self::ASIDE);
        array_map(Facade::clearResolvedInstance(...), self::ASIDE);
    }
}
