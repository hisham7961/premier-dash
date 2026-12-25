<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\WorkforceFeedback;

/**
 * What people said of results and somebody made a correction of. The words of a correction are in the memory; what is
 * asked here is whether the work it was said of is open to whoever asks. A remark about work closed to them is not told.
 */
final readonly class RemarksKept implements Source
{
    public const KEY = 'feedback';

    public function key(): string
    {
        return self::KEY;
    }

    public function find(SourceAsk $ask): array
    {
        return [];
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        return WorkBehind::among(WorkforceFeedback::query(), $ask->acting->user)->where('state', '!=', WorkforceFeedback::REJECTED)->whereKey(array_map(intval(...), $ids))->get()
            ->mapWithKeys(static fn (WorkforceFeedback $one): array => [(string) $one->id => new AtSource(AtSource::markOf((int) $one->id), null, null, $one->said_at->toDateString(), $one->needs, '/workforce/academy/feedback')])->all();
    }
}
