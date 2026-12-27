<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Enterprise\Operations\Cases\MakesCases;
use App\Domain\Intelligence\Process\Mined;
use App\Domain\Intelligence\Process\Template;
use App\Models\EnterpriseProcess;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One process of one company over some days: what its cases came to, or that they are being read. */
final readonly class LookedAt
{
    public const READY = 'ready';

    /** Something moved since, and it is read again meanwhile. */
    public const OLD = 'old';

    public const WAITING = 'waiting';

    public const FAILED = 'failed';

    public function __construct(
        public LegalEntity $company,
        public string $process,
        public MakesCases $cases,
        public string $state,
        public ?Mined $mined,
        public ?CarbonImmutable $toldAt,
        public Template $template,
        public ?EnterpriseProcess $agreed,
    ) {}
}
