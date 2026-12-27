<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use Carbon\CarbonImmutable;

/** What a reading says of a source itself becomes an event, in the transaction in which it is written down there. */
final readonly class NewsOfASource implements HearsOfASource
{
    private const AS = [
        SourceNews::AUTHORITY_ENDED => EventType::AUTHORITY_ENDED, SourceNews::LATE => EventType::SOURCE_STALE, SourceNews::STANDS => EventType::SOURCE_STALE, SourceNews::REFUSED => EventType::SOURCE_REFUSED,
        SourceNews::SHAPE_CHANGED => EventType::SHAPE_CHANGED, SourceNews::RECOVERED => EventType::SOURCE_RECOVERED, SourceNews::AUTHORITY_GIVEN => EventType::SOURCE_RECOVERED,
    ];

    public function __construct(private Hub $hub) {}

    public function hear(SourceNews $news): void
    {
        $type = self::AS[$news->kind] ?? null;

        // That a right will end, or that somebody ended the account themselves, is no event of its source.
        if ($type === null) {
            return;
        }

        $now = CarbonImmutable::now();
        $why = is_string($news->facts['why'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $news->facts['why']) === 1 ? $news->facts['why'] : null;

        $this->hub->tell(new EventDraft(
            $news->company, $type, implode(':', [$news->source ?? 'account:'.$news->account, $news->dataset ?? '-', $news->run ?? '-', $now->format('U.u')]), $now,
            match ($type) {
                EventType::AUTHORITY_ENDED => ['account' => $news->account],
                EventType::SOURCE_REFUSED => ['dataset' => $news->dataset, 'rows' => (int) ($news->facts['rows'] ?? 1), 'why' => $why],
                // How many words and fields, and not which: a word of the provider is no code of ours.
                EventType::SHAPE_CHANGED => ['dataset' => $news->dataset, 'words' => count((array) ($news->facts['words'] ?? [])), 'fields' => count((array) ($news->facts['missing'] ?? []))],
                EventType::SOURCE_RECOVERED => $news->dataset === null ? ['account' => $news->account] : ['dataset' => $news->dataset],
                default => ['dataset' => $news->dataset, 'why' => $news->kind === SourceNews::LATE ? 'late' : $why],
            },
            $news->source, correlation: $news->run === null ? null : 'run:'.$news->run,
        ));
    }
}
