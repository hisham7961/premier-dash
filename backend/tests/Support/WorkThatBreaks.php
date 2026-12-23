<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\Contracts\LegalWork;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use RuntimeException;

/** A piece of legal work that always gives up, with a word in its fault that is somebody's. */
final class WorkThatBreaks implements LegalWork, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(private readonly string $about) {}

    public function handle(): void
    {
        throw new RuntimeException($this->about.' could not be read.');
    }
}
