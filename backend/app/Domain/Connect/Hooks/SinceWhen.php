<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Fabric\Contracts\SaysSinceWhenItIsRead;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;

/** A dataset is read since it was turned on. What happened before that is history, however late it comes in. */
final class SinceWhen implements SaysSinceWhenItIsRead
{
    public function since(int $source, string $dataset): ?CarbonImmutable
    {
        return ConnectStream::query()->where('connect_source_id', $source)->where('dataset', $dataset)->where('is_on', true)->first(['on_since'])?->on_since;
    }
}
