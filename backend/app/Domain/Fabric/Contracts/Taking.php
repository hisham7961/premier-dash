<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** How rows come in: by which way, read by which version of which reader, and whether they are everything there is of a span. */
final readonly class Taking
{
    public const FULL = 'full';

    public const INCREMENTAL = 'incremental';

    public const BACKFILL = 'backfill';

    public const RECONCILE = 'reconcile';

    public const REPLAY = 'replay';

    public const FILE = 'file';

    public const MESSAGE = 'message';

    /** @param  ?Span  $whole  everything the source has of these days is in the rows, so what is missing is gone there */
    public function __construct(public string $mode, public string $readBy, public int $version, public ?int $run = null, public ?Span $whole = null, public ?int $byUser = null) {}
}
