<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Notifications\NotificationTypes;
use Closure;

/**
 * One thing that is watched while the legal work runs: what is counted, from how many somebody is told,
 * which notice tells them and who may be told.
 */
final readonly class WatchedSubject
{
    /**
     * @param  string  $alert  the kind of notice that says it, from the one catalogue of them
     * @param  int  $limit  somebody is told once the count reaches this
     * @param  bool  $ofEntities  it counts records of legal entities, so it is counted for one entity or
     *                            for one reader, and an unattended look adds up counts and never records
     * @param  Closure(): ?int  $count  null where there is nothing to count it from
     */
    public function __construct(
        public string $key,
        public string $alert,
        public int $limit,
        public bool $ofEntities,
        private Closure $count,
    ) {}

    /** What its line in the log is called, the same on every installation and in every release. */
    public function event(): string
    {
        return 'legal.watch.'.$this->key;
    }

    /** Who is told is who may read that kind of notice, so the two can never say different things. */
    public function permission(): string
    {
        return (string) NotificationTypes::permissionFor($this->alert);
    }

    public function count(): ?int
    {
        return ($this->count)();
    }

    public function isOver(?int $count): bool
    {
        return $count !== null && $count >= $this->limit;
    }

    /** @return array{en: string, ar: string} */
    public function said(string $what, array $with = []): array
    {
        $key = 'officer.watch.'.$this->key.'.'.$what;

        return ['en' => (string) __($key, $with, 'en'), 'ar' => (string) __($key, $with, 'ar')];
    }
}
