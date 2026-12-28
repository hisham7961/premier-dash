<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Runs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Runs\Coverage;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\Its;
use App\Domain\Connect\Runs\Rhythm;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\StreamDesk;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Runs\AskRequest;
use App\Http\Requests\Enterprise\Runs\ChooseStreamRequest;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a source can tell, what of it is read, how far that goes, and reading it by hand. */
final class StreamsController extends Controller
{
    use SaysWhyNotRead;

    public function __construct(private readonly StreamDesk $streams, private readonly RunDesk $desk, private readonly Its $its, private readonly Coverage $coverage) {}

    public function index(Request $request, int $entity, ConnectSource $source): JsonResponse
    {
        $account = $this->its->account($source);
        $streams = ConnectStream::query()->where('connect_source_id', $source->id)->get()->keyBy('dataset');

        try {
            $offered = $this->its->datasets($account);
            $why = $this->its->whyNot($source, $account);
        } catch (Refused $refused) {
            [$offered, $why] = [[], $refused->detail ?? $refused->why];
        }

        // One that a newer version of the connector no longer reads stays to be seen with what it brought.
        $all = collect($offered)->merge($streams->keys())->unique()->values();

        return response()->json([
            'data' => $all->map(fn (string $dataset): array => $this->stream($request->user(), $source, $account, $dataset, $streams[$dataset] ?? null))->all(),
            'why_not' => InWords::why($why),
        ]);
    }

    public function update(ChooseStreamRequest $request, int $entity, ConnectSource $source, string $dataset): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $source, $dataset): JsonResponse {
            $from = $request->validated('from_day');
            $stream = $this->streams->choose($source, $dataset, $request->boolean('is_on'), $request->validated('every_minutes') === null ? null : $request->integer('every_minutes'), $from === null ? null : CarbonImmutable::parse($from), $request->user());

            return response()->json(['data' => $this->stream($request->user(), $source, $this->its->account($source), $dataset, $stream)]);
        });
    }

    /** What is new now, chosen days, or a comparison of chosen days. */
    public function ask(AskRequest $request, int $entity, ConnectSource $source, string $dataset): JsonResponse
    {
        return $this->begun($request, $source, $dataset, $request->validated('mode'));
    }

    /** What was read before goes through the present reader once more. The provider is not asked. */
    public function replay(AskRequest $request, int $entity, ConnectSource $source, string $dataset): JsonResponse
    {
        return $this->begun($request, $source, $dataset, Taking::REPLAY);
    }

    private function begun(AskRequest $request, ConnectSource $source, string $dataset, string $mode): JsonResponse
    {
        $stream = ConnectStream::query()->where('connect_source_id', $source->id)->where('dataset', $dataset)->firstOrFail();

        return $this->unlessRefused(function () use ($request, $stream, $mode): JsonResponse {
            $days = $request->validated('from') === null ? null : new Span(CarbonImmutable::parse($request->validated('from')), CarbonImmutable::parse($request->validated('to')));
            $run = $this->desk->ask($stream, $mode, $days, $request->user(), $request->boolean('is_believed'));

            return response()->json(['data' => RunsController::told($run->fresh(RunsController::WITH), $request->user())], 202);
        });
    }

    /** @return array<string, mixed> */
    private function stream(User $reader, ConnectSource $source, ConnectAccount $account, string $dataset, ?ConnectStream $stream): array
    {
        $covered = $this->coverage->told($source, $account, $dataset, $stream);
        $reads = $this->reads($account, $dataset);
        $may = static fn (string $right): bool => CompanyAuthority::holdsForEntity($reader, $right, (int) $source->legal_entity_id);
        $isReady = $stream?->is_on === true && $reads !== null && $this->its->whyNot($source, $account) === null;
        $byTime = $reads !== null && Rhythm::goesByTime($reads);
        $moment = static fn (?CarbonImmutable $at): ?string => $at?->utc()->toIso8601ZuluString();
        // The days as the source counts them, which is how a span is asked for and told.
        $there = static fn (?CarbonImmutable $at): ?CarbonImmutable => $at?->setTimezone($source->zone ?? 'UTC');
        $ways = $may(Permissions::ENTERPRISE_CONNECT) ? [
            ...($reads !== null && $source->state === ConnectSource::GIVEN || $stream?->is_on === true ? ['choose'] : []), ...($isReady ? ['read_now'] : []), ...($isReady && $byTime ? ['read_days', 'compare'] : []),
        ] : [];

        return [
            'dataset' => ['code' => $dataset] + InWords::both("enterprise_facts.datasets.{$dataset}"),
            'is_on' => $stream?->is_on === true,
            'every_minutes' => $stream?->every_minutes,
            'from_day' => $stream?->from_day?->toDateString(),
            // What may be chosen: no more often than the provider lets, and no further back than it goes.
            'offers' => $reads === null ? null : ['least_minutes' => $reads->everyLeast, 'usual_minutes' => $reads->everyUsual, 'most_minutes' => Rhythm::SELDOM, 'oldest_day' => $byTime ? Rhythm::oldest($reads, $source)->toDateString() : null, 'is_by_days' => $byTime, 'is_everything_each_time' => $reads->isWhole && ! $byTime],
            'last' => $stream === null ? null : InWords::of('stream', $stream->state),
            'next_at' => $moment($stream?->next_at),
            'coverage' => [
                'state' => InWords::of('covered', $covered->state), 'why' => InWords::why($covered->why),
                // With no beginning everything there is was read.
                'from' => $moment($covered->from), 'to' => $moment($covered->to),
                'first_day' => $there($covered->from)?->toDateString(), 'last_day' => $there($covered->to)?->toDateString(), 'to_there' => $there($covered->to)?->toIso8601String(),
                'holes' => array_map(static fn (array $hole): array => [
                    'from' => $moment($hole['from']), 'to' => $moment($hole['to']),
                    'first_day' => $there($hole['from'])->toDateString(), 'last_day' => $there($hole['to'])->toDateString(),
                ], $covered->holes),
                'asked_at' => $moment($covered->askedAt), 'whole_at' => $moment($covered->wholeAt), 'told_at' => $moment($covered->toldAt), 'lag_seconds' => $covered->lag, 'kept_aside' => $covered->keptAside,
            ],
            'runs' => $stream === null ? [] : ConnectRun::query()->with(RunsController::WITH)->where('connect_stream_id', $stream->id)->whereIn('state', ConnectRun::LIVE)->orderBy('lane')->get()->map(static fn (ConnectRun $run): array => RunsController::told($run, $reader))->all(),
            'may' => [...$ways, ...($stream !== null && $reads !== null && $may(Permissions::ENTERPRISE_REPROCESS) ? ['read_again'] : [])],
        ];
    }

    private function reads(ConnectAccount $account, string $dataset): ?Reads
    {
        try {
            return $account->origin === ConnectAccount::FILE ? null : $this->its->reads($account, $dataset);
        } catch (Refused) {
            return null;
        }
    }
}
