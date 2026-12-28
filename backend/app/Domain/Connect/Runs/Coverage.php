<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectAccount;
use App\Models\ConnectImport;
use App\Models\ConnectRefused;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * How far a source goes in a dataset. Made of what was read whole and of nothing else: an answer that came is not yet
 * everything, and a reading that broke off leaves a hole that is told.
 */
final readonly class Coverage implements TellsHowFarASourceGoes
{
    public function __construct(private Its $its) {}

    public function of(int $source, string $dataset): Covered
    {
        $its = ConnectSource::query()->find($source);
        $stream = $its === null ? null : ConnectStream::query()->where('connect_source_id', $source)->where('dataset', $dataset)->first();

        return $its === null ? new Covered($source, $dataset, Covered::NOT_READ) : $this->told($its, $this->its->account($its), $dataset, $stream);
    }

    public function among(array $companies, ?string $dataset = null): array
    {
        // A page asks for one kind after the other, and the sources are the same: what stands of them is read once, with all their streams and stops.
        [$sources, $streams, $accounts, $aside, $halts] = ReadOnce::of('sources and their streams of '.implode(',', $companies), function () use ($companies): array {
            $sources = ConnectSource::query()->whereIn('legal_entity_id', $companies)->whereNotNull('given_at')->orderBy('id')->get();

            return [
                $sources, ConnectStream::query()->whereIn('connect_source_id', $sources->pluck('id'))->orderBy('dataset')->get()->groupBy('connect_source_id'), $this->its->accounts($sources), $this->aside($sources->modelKeys()),
                $this->its->halts($sources->pluck('legal_entity_id')->merge($sources->pluck('held_by'))->map(intval(...))->unique()->values()->all()),
            ];
        });
        $told = [];

        foreach ($sources as $source) {
            $account = $accounts[$source->connect_account_id];
            /** @var Collection<int, ConnectStream> $its */
            $its = $account->origin === ConnectAccount::FILE ? new Collection : ($streams[$source->id] ?? new Collection)->when($dataset !== null, static fn (Collection $all): Collection => $all->where('dataset', $dataset));
            array_push($told, ...$this->ofSource($source, $account, $its, $aside, $halts));

            foreach ($account->origin === ConnectAccount::FILE ? $this->brought($source, $dataset) : [] as $covered) {
                $told[] = $covered;
            }
        }

        return $told;
    }

    /**
     * Those of accounts whose sources and streams are held already: what holds for all of a source is asked once.
     *
     * @param  Collection<int, ConnectAccount>  $accounts  by their number
     * @param  Collection<int, ConnectSource>  $sources  by their number
     * @param  Collection<int, ConnectStream>  $streams  by their number
     * @param  \Closure(ConnectAccount, int): ?string  $halts  of `Its::halts()`
     * @return array<int, Covered> by the number of the stream
     */
    public function ofAccounts(Collection $accounts, Collection $sources, Collection $streams, \Closure $halts): array
    {
        $aside = $this->aside($sources->modelKeys());
        $told = [];

        foreach ($streams->groupBy('connect_source_id') as $source => $its) {
            $told += array_combine($its->modelKeys(), $this->ofSource($sources[$source], $accounts[$sources[$source]->connect_account_id], $its, $aside, $halts));
        }

        return $told;
    }

    /**
     * @param  Collection<int, ConnectStream>  $streams
     * @param  array<string, int>  $aside
     * @param  \Closure(ConnectAccount, int): ?string  $halts
     * @return list<Covered>
     */
    private function ofSource(ConnectSource $source, ConnectAccount $account, Collection $streams, array $aside, \Closure $halts): array
    {
        $halted = $streams->isEmpty() ? null : $this->its->whyNot($source, $account, $halts);

        return $streams->map(fn (ConnectStream $stream): Covered => $this->read($source, $account, $stream, $halted, $aside["{$source->id}:{$stream->dataset}"] ?? 0))->values()->all();
    }

    /** One stream, with the source and the account whoever asks holds already. */
    public function told(ConnectSource $source, ConnectAccount $account, string $dataset, ?ConnectStream $stream): Covered
    {
        if ($account->origin === ConnectAccount::FILE) {
            return $this->brought($source, $dataset)[0] ?? new Covered((int) $source->id, $dataset, Covered::NOT_READ);
        }

        if ($stream === null) {
            return new Covered((int) $source->id, $dataset, Covered::NOT_READ);
        }

        return $this->read($source, $account, $stream, $this->its->whyNot($source, $account), $this->keptAside($source, $dataset));
    }

    /** @param  ?string  $halted  why nothing of its source may be read now */
    private function read(ConnectSource $source, ConnectAccount $account, ConnectStream $stream, ?string $halted, int $aside): Covered
    {
        $covers = Covers::read($stream->covers);
        $to = $covers->ends();
        $holes = $covers->holes($this->wantedFrom($source, $account, $stream));
        $halted = $stream->is_on ? $halted : 'turned_off';

        return new Covered(
            (int) $source->id, $stream->dataset,
            match (true) {
                $halted !== null => Covered::HALTED,
                $covers->isEmpty() => Covered::NEVER,
                in_array($stream->state, [ConnectStream::PARTIAL, ConnectStream::FAILING, ConnectStream::STANDS], true) => Covered::PARTIAL,
                Rhythm::isLate($stream, $to) => Covered::LATE,
                $holes !== [] => Covered::HOLES,
                default => Covered::WHOLE,
            },
            $covers->begins(), $to, $holes, $stream->asked_at, $stream->whole_at, $stream->told_at,
            $to === null ? null : max(0, (int) $to->diffInSeconds(now())), $aside, $stream->every_minutes, $halted ?? $stream->why,
        );
    }

    /** From when on it is wanted, where the manifest is there to say how far the provider goes. */
    private function wantedFrom(ConnectSource $source, ConnectAccount $account, ConnectStream $stream): ?CarbonImmutable
    {
        try {
            // Only what somebody chose is missing before the first day. How far a provider goes back moves on with every day.
            return $stream->from_day === null ? null : Rhythm::wantedFrom($stream, $this->its->reads($account, $stream->dataset), $source);
        } catch (Refused) {
            return null;
        }
    }

    /**
     * What came with files goes as far as the days the files say they cover.
     *
     * @return list<Covered>
     */
    public function brought(ConnectSource $source, ?string $dataset = null): array
    {
        $files = ConnectImport::query()->where('connect_source_id', $source->id)->where('state', ConnectImport::TAKEN)->when($dataset !== null, static fn ($query) => $query->where('dataset', $dataset))
            ->orderBy('id')->get(['id', 'dataset', 'covers_from', 'covers_to', 'taken_at'])->groupBy('dataset');
        $told = [];

        foreach ($files as $its => $imports) {
            $covers = Covers::read([]);

            foreach ($imports as $one) {
                if ($one->covers_from !== null && $one->covers_to !== null) {
                    $covers = $covers->with(CarbonImmutable::parse($one->covers_from->format('Y-m-d'), $source->zone), CarbonImmutable::parse($one->covers_to->format('Y-m-d'), $source->zone)->endOfDay());
                }
            }

            $to = $covers->ends();
            $last = $imports->max('taken_at');
            $holes = $covers->holes();
            $told[] = new Covered((int) $source->id, (string) $its, $covers->isEmpty() ? Covered::NEVER : ($holes === [] ? Covered::WHOLE : Covered::HOLES), $covers->begins(), $to, $holes, $last, $last, $to,
                $to === null ? null : max(0, (int) $to->diffInSeconds(now(), false)), $this->keptAside($source, (string) $its), null, 'brought_by_hand');
        }

        return $told;
    }

    /**
     * @param  array<int, int>  $sources
     * @return array<string, int> by the source and what is read of it
     */
    private function aside(array $sources): array
    {
        return ConnectRefused::query()->whereIn('connect_source_id', $sources)->where('state', ConnectRefused::OPEN)->groupBy('connect_source_id', 'dataset')
            ->selectRaw('connect_source_id, dataset, count(*) as rows')->toBase()->get()->mapWithKeys(static fn (object $one): array => ["{$one->connect_source_id}:{$one->dataset}" => (int) $one->rows])->all();
    }

    private function keptAside(ConnectSource $source, string $dataset): int
    {
        return ConnectRefused::query()->where('connect_source_id', $source->id)->where('dataset', $dataset)->where('state', ConnectRefused::OPEN)->count();
    }
}
