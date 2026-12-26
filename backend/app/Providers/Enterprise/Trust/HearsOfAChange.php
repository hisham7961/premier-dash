<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Trust;

use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\SourceNews;
use App\Jobs\Enterprise\LookForWhatDisagrees;

/** A source changed its shape, or reads again: the company is looked at once this is written down. */
final readonly class HearsOfAChange implements HearsOfASource
{
    public function hear(SourceNews $news): void
    {
        if (in_array($news->kind, [SourceNews::SHAPE_CHANGED, SourceNews::RECOVERED], true)) {
            LookForWhatDisagrees::dispatch($news->company);
        }
    }
}
