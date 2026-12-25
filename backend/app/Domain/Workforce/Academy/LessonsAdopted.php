<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\WorkforceLesson;

/**
 * The lessons an office agreed to. Their words are in its memory already, so nothing is found here a second time; what is
 * asked is whether a lesson still holds, and for whom: one that was ended, or came of work closed to a reader, is told to nobody or not to them.
 */
final readonly class LessonsAdopted implements Source
{
    public const KEY = 'workforce_lesson';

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
        return WorkBehind::among(WorkforceLesson::query(), $ask->acting->user)->where('state', WorkforceLesson::ADOPTED)->whereKey(array_map(intval(...), $ids))->get()
            ->mapWithKeys(static fn (WorkforceLesson $one): array => [(string) $one->id => new AtSource(AtSource::markOf((string) $one->better), $one->title, null, $one->observed_on?->toDateString(), $one->needs, '/workforce/lessons/'.$one->id)])->all();
    }
}
