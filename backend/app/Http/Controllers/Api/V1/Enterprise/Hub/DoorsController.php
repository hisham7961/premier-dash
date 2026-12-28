<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Hub;

use App\Domain\Access\Permissions;
use App\Domain\Connect\Life\HookDesk;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Life\ShownOnce;
use App\Domain\Connect\Manifest\Messages;
use App\Domain\Fabric\Events\HubWords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Hub\ChangeSecretRequest;
use App\Http\Requests\Enterprise\Hub\MoveDoorRequest;
use App\Http\Support\Refusal;
use App\Models\ConnectHook;
use App\Models\ConnectHookRefusal;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The addresses at which the providers of a company leave messages. Address and secret are shown once, when they are made, and entered at the provider by a person. */
final class DoorsController extends Controller
{
    private const REFUSED_DAYS = 7;

    public function __construct(private readonly HookDesk $desk, private readonly EventAnswer $answer) {}

    /** Every source that could tell by itself, with its address where it has one, and those that were closed. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $may = $this->answer->holds($request->user(), Permissions::ENTERPRISE_CONNECT, (int) $entity->id);
        $hooks = ConnectHook::query()->with('maker:id,name')->where('state', '<>', ConnectHook::CLOSED)->get()->keyBy('connect_source_id');
        $sources = ConnectSource::query()->where(static fn ($all) => $all->where('state', ConnectSource::GIVEN)->orWhereIn('id', $hooks->keys()))->orderBy('name')->orderBy('id')->get();
        $told = [];

        foreach ($sources as $source) {
            $messages = $this->desk->messagesOf($source);
            $hook = $hooks->get($source->id);

            if ($messages !== null || $hook !== null) {
                $told[] = ['source' => ['id' => (int) $source->id, 'name' => $source->name], ...$this->means($messages), 'hook' => $hook === null ? null : $this->hook($hook, $source, $may), 'may' => $may && $hook === null ? ['make'] : []];
            }
        }

        return response()->json(['data' => $told, 'refused_days' => self::REFUSED_DAYS]);
    }

    public function make(Request $request, int $entity, ConnectSource $source): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->once($this->desk->make($source, $request->user()), $source, 201));
    }

    public function changeSecret(ChangeSecretRequest $request, int $entity, ConnectHook $hook): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->once(
            $this->desk->changeSecret($hook, $request->validated('secret'), $request->boolean('is_known_to_others'), $request->integer('lock_version'), $request->user()), $hook->connectSource, 200,
        ));
    }

    public function move(MoveDoorRequest $request, int $entity, ConnectHook $hook): JsonResponse
    {
        $how = match ($request->validated('state')) {
            ConnectHook::OPEN => $this->desk->open(...),
            ConnectHook::PAUSED => $this->desk->pause(...),
            default => $this->desk->close(...),
        };

        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => $this->hook($how($hook, $request->integer('lock_version'), $request->user()), $hook->connectSource, true)]));
    }

    /** The one answer that holds the address and the secret. Nothing on the way keeps it. */
    private function once(ShownOnce $made, ConnectSource $source, int $status): JsonResponse
    {
        return response()->json(['data' => [
            'hook' => $this->hook($made->hook, $source, true), 'address' => $made->address, 'secret' => $made->secret, ...$this->means($this->desk->messagesOf($source)),
        ]], $status)->header('Cache-Control', 'no-store, private');
    }

    /** @return array{how: ?array{en: string, ar: string}, secret_by: ?string, tells: list<array<string, string>>} */
    private function means(?Messages $messages): array
    {
        return [
            'how' => $messages?->how, 'secret_by' => $messages?->secret,
            'tells' => $messages === null ? [] : array_values(array_map(static fn (string $one): array => ['code' => $one] + (HubWords::dataset($one) ?? ['en' => $one, 'ar' => $one]), array_unique(array_column($messages->means, 'dataset')))),
        ];
    }

    /** @return array<string, mixed> */
    private function hook(ConnectHook $hook, ConnectSource $source, bool $may): array
    {
        $isTheirs = $source->state === ConnectSource::GIVEN;

        return [
            'id' => (int) $hook->id, 'state' => HubWords::of('door', $hook->state), 'why_not' => $isTheirs ? null : HubWords::why('source_taken_away'), 'ends_with' => $hook->ends_with, 'lock_version' => $hook->lock_version,
            'made_by' => self::person($hook->maker), 'made_at' => EventAnswer::at($hook->created_at?->toImmutable()), 'secret_at' => EventAnswer::at($hook->secret_at), 'before_until' => $hook->before_until?->isFuture() === true ? EventAnswer::at($hook->before_until) : null,
            'last_at' => EventAnswer::at($hook->lastAt()), 'is_quiet' => $hook->isQuiet(),
            'refused' => $hook->refusals()->where('on_day', '>', now()->subDays(self::REFUSED_DAYS)->toDateString())->orderByDesc('last_at')->get()->groupBy('why')->map(static fn ($all, string $why): array => HubWords::of('why', $why) + [
                'times' => (int) $all->sum('times'), 'last_at' => EventAnswer::at($all->first()->last_at), 'off_by' => $why === ConnectHookRefusal::MOMENT_OFF ? $all->first()->off_by : null,
            ])->values()->all(),
            'may' => ! $may ? [] : array_values(array_filter([
                $isTheirs && $hook->state !== ConnectHook::CLOSED ? 'secret' : null, $hook->state === ConnectHook::OPEN ? 'pause' : null, $hook->state === ConnectHook::PAUSED && $isTheirs ? 'open' : null, $hook->state !== ConnectHook::CLOSED ? 'close' : null,
            ])),
        ];
    }

    /** @return ?array{id: int, name: string} */
    private static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name];
    }

    /** @param  Closure(): JsonResponse  $does */
    private function unlessRefused(Closure $does): JsonResponse
    {
        try {
            return $does();
        } catch (NotSo $not) {
            return Refusal::because($not->problems, 'enterprise_hub', $not->problems === ['changed_meanwhile'] ? 409 : 422);
        }
    }
}
