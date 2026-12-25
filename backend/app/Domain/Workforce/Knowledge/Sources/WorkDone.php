<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Domain\Workforce\Orders\Stage;
use App\Models\WorkforceOrder;
use Illuminate\Support\Collection;

/**
 * The finished work of an employee in this office, or of all of them where a person asks. Read from the board.
 *
 * What stands there is what was asked, which may be a question or a wish. It is told as work that was finished, with
 * the way to its result, and never as something that is so.
 */
final readonly class WorkDone implements Source
{
    private const LATELY = 300;

    public function key(): string
    {
        return 'order';
    }

    public function find(SourceAsk $ask): array
    {
        return $this->orders($ask)->map(static fn (WorkforceOrder $one): array => [$ask->meets($one->task?->title, $one->purpose, $one->expected_outcome), $one])
            ->filter(static fn (array $its): bool => $its[0] > 0)->sortBy([static fn (array $a, array $b): int => $b[0] <=> $a[0], static fn (array $a, array $b): int => $b[1]->id <=> $a[1]->id])->take($ask->atMost)
            ->map(fn (array $its): Known => new Known('employee', (string) $its[1]->purpose, ['kind' => $this->key(), 'id' => (int) $its[1]->id, 'title' => $its[1]->task?->title], Standing::VERIFIED_INTERNAL, $its[1]->stage_at?->toDateString() ?? $its[1]->updated_at?->toDateString(),
                $its[1]->needs, key: 'order:'.$its[1]->id, about: self::called($its[1], 'en'), aboutAr: self::called($its[1], 'ar'), kind: Known::WORK, link: '/workforce/work/'.$its[1]->id))->values()->all();
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        // Work that is not finished stands as well: an item may say what was learned on the way.
        return WorkforceOrder::query()->seenBy($ask->acting->user)->with('task')->whereKey(array_map(intval(...), $ids))->get()
            ->mapWithKeys(static fn (WorkforceOrder $one): array => [(string) $one->id => new AtSource(AtSource::markOf((int) $one->id), $one->task?->title, null, $one->stage_at?->toDateString(), $one->needs)])->all();
    }

    /** Its title, and before it what the words after it are. */
    private static function called(WorkforceOrder $one, string $language): string
    {
        return __('workforce_memory.told.work', ['title' => (string) $one->task?->title], $language);
    }

    /** @return Collection<int, WorkforceOrder> */
    private function orders(SourceAsk $ask): Collection
    {
        return WorkforceOrder::query()->seenBy($ask->acting->user)->with('task')->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])
            ->when($ask->acting->deployment !== null, static fn ($its) => $its->where('deployment_id', $ask->acting->deployment->id))->orderByDesc('id')->limit(self::LATELY)->get();
    }
}
