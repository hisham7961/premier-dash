<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Fabric\Contracts\SaysSinceWhenItIsRead;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/** A dataset is read since it was turned on. What happened before that is history, however late it comes in. */
final class SinceWhen implements SaysSinceWhenItIsRead
{
    public function since(int $source, string $dataset): ?CarbonImmutable
    {
        return ConnectStream::query()->where('connect_source_id', $source)->where('dataset', $dataset)->where('is_on', true)->first(['on_since'])?->on_since;
    }

    /** The same place at the same provider. Whose account it is may be another company's business, so of that only its provider is looked at. */
    public function follows(int $source): array
    {
        $now = ConnectSource::query()->find($source, ['id', 'connect_account_id', 'kind', 'key']);

        return $now === null ? [] : array_map(intval(...), ConnectSource::query()->whereKeyNot($now->id)->where('connect_sources.kind', $now->kind)->where('connect_sources.key', $now->key)
            ->join('connect_accounts as was', 'was.id', '=', 'connect_sources.connect_account_id')
            ->join('connect_accounts as its', static fn (JoinClause $on): JoinClause => $on->on('its.provider', '=', 'was.provider')->where('its.id', $now->connect_account_id))
            ->where(static fn (Builder $over): Builder => $over->where('connect_sources.state', ConnectSource::ENDED)->orWhereIn('was.state', ConnectAccount::OVER))
            ->orderBy('connect_sources.id')->pluck('connect_sources.id')->all());
    }
}
