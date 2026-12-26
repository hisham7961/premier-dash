<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Quality\Advice;
use App\Domain\Workforce\Quality\AdviceTaken;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Http\Support\WorkforceReviewView as View;
use App\Models\User;
use App\Models\WorkforceAdviceTaken;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** What could be changed about the staff, the form each advice opens filled in, and what was carried out about it. Reading any of it changes nothing. */
class AdviceController extends Controller
{
    /** So many of what was carried out are told, the latest first. */
    private const CARRIED_OUT = 30;

    public function __construct(private readonly Advice $advice, private readonly AdviceTaken $taken) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $found = $this->advice->for($office);
        $staff = $this->staff(array_merge(array_column($found, 'deployment'), array_column($found, 'with')));

        return response()->json(['data' => array_map(fn (array $one): array => $this->told($one, $staff, $request->user(), $office), $found),
            'meta' => ['days' => Advice::DAYS, 'may' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_STAFF, $office) ? ['change_staff'] : []]]);
    }

    /** One of them with what its form has in it, and the note that leads back to it once something was carried out. */
    public function show(Request $request, WorkforceOffice $office, string $advice): JsonResponse
    {
        $one = $this->taken->find($office, $advice) ?? $this->shared($request->user(), $office, $advice);
        abort_if($one === null, 404);
        abort_unless(AdviceTaken::mayFollow($one, $request->user(), $office), 403);

        $filled = $this->taken->filledIn($one, $request->user(), $office);

        if (isset($filled['orders'])) {
            $lines = array_column(WorkforceOrderView::lines(array_column($filled['orders'], 'order'), $request->user()), null, 'id');
            $filled['orders'] = array_map(static fn (array $of): array => ['id' => (int) $of['order']->id, 'title' => $lines[$of['order']->id]['title'] ?? null, 'title_ar' => $lines[$of['order']->id]['title_ar'] ?? null, 'ticked' => $of['ticked']], $filled['orders']);
        }

        return response()->json(['data' => $this->told($one, $this->staff([$one['deployment'] ?? null, $one['with'] ?? null]), $request->user(), $office)
            + ['filled' => (object) $filled, 'note' => $this->taken->noteOf($one, $request->user(), $office)], 'meta' => ['days' => Advice::DAYS]]);
    }

    public function carriedOut(Request $request, WorkforceOffice $office): JsonResponse
    {
        // The way from a history or a test names one of them, which may be older than the last ones.
        $meant = $request->validate(['done' => ['nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX]])['done'] ?? null;
        $all = WorkforceAdviceTaken::query()->where('office_id', $office->id);
        $rows = (clone $all)->orderByDesc('at')->orderByDesc('id')->limit(self::CARRIED_OUT)->get();
        $meant === null || $rows->contains('id', (int) $meant) || $rows->push(...$all->whereKey((int) $meant)->get());

        return response()->json(['data' => $this->rows($rows)]);
    }

    /** Asked by the form once its act was done. What was done is looked for in the records; nothing is taken from the request but the note. */
    public function carryOut(Request $request, WorkforceOffice $office): JsonResponse
    {
        [$kept, $problems] = $this->taken->carriedOut($office, $request->user(), (string) $request->validate(['note' => ['required', 'string', 'max:8000']])['note']);

        return $kept === null ? Refusal::because($problems, 'workforce_quality') : response()->json(['data' => $this->rows(collect([$kept]))[0]], 201);
    }

    /** Roles that several offices have for themselves and hardly use. Nothing is said of an office whose staff the reader may not change. */
    public function sharing(Request $request, OfficeContext $context): JsonResponse
    {
        $offices = $this->officesOf($request->user(), $context);

        return response()->json(['data' => $context->upkeep(fn (): array => array_map(fn (array $one): array => ['kind' => View::word('advice', 'share'), 'role' => $one['role'], 'orders' => $one['orders'], 'key' => AdviceTaken::keyOf($one),
            'form' => AdviceTaken::formOf($one, (int) $one['staff'][0]->office_id), 'staff' => array_map(static fn (WorkforceDeployment $of): array => ['office_id' => (int) $of->office_id, 'who' => Who::employee($of)], $one['staff'])]
            + array_intersect_key(self::sentences($one['because'][0]), ['en' => 1, 'ar' => 1]), $this->sharedOnes($offices))), 'meta' => ['days' => Advice::DAYS]]);
    }

    /** @return array<string, mixed>|null */
    private function shared(User $reader, WorkforceOffice $office, string $key): ?array
    {
        $context = app(OfficeContext::class);
        $offices = $this->officesOf($reader, $context);

        return $context->upkeep(fn (): ?array => array_find($this->sharedOnes($offices), static fn (array $one): bool => AdviceTaken::keyOf($one) === $key && array_any($one['staff'], static fn (WorkforceDeployment $of): bool => (int) $of->office_id === (int) $office->id)));
    }

    /** @return list<int> */
    private function officesOf(User $reader, OfficeContext $context): array
    {
        return $context->upkeep(static fn (): array => WorkforceOffice::query()->with(['members', 'legalEntity'])->whereKey(OfficesInReach::of($reader))->get()
            ->filter(static fn (WorkforceOffice $one): bool => OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_STAFF, $one))->modelKeys());
    }

    /** @param list<int> $offices @return list<array<string, mixed>> */
    private function sharedOnes(array $offices): array
    {
        return array_map(static fn (array $one): array => $one + ['kind' => 'share', 'leads_to' => 'shared', 'because' => [
            ['key' => 'offices_with_little_work', 'count' => $one['orders'], 'of' => count(array_unique(array_column($one['staff'], 'office_id'))), 'share' => null, 'issue' => null, 'work' => null],
        ]], $this->advice->sharing($offices));
    }

    /** @param array<int, int|null> $ids @return Collection<int, WorkforceDeployment> */
    private function staff(array $ids): Collection
    {
        return WorkforceDeployment::query()->with(['employee', 'department'])->whereKey(array_values(array_unique(array_filter($ids))))->get()->keyBy('id');
    }

    /** @return array<string, mixed> */
    private function told(array $one, Collection $staff, User $reader, WorkforceOffice $office): array
    {
        return [
            'key' => AdviceTaken::keyOf($one), 'kind' => View::word('advice', $one['kind']), 'who' => Who::employee($staff->get($one['deployment'] ?? 0)), 'with' => Who::employee($staff->get($one['with'] ?? 0)), 'leads_to' => $one['leads_to'],
            // Null where the reader may not do it: they see the advice and no way that would end in a refusal.
            'form' => AdviceTaken::mayFollow($one, $reader, $office) ? AdviceTaken::formOf($one) : null, 'because' => array_map(self::sentences(...), $one['because']),
        ];
    }

    /** @param Collection<int, WorkforceAdviceTaken> $rows @return list<array<string, mixed>> */
    private function rows(Collection $rows): array
    {
        $staff = $this->staff($rows->flatMap(static fn (WorkforceAdviceTaken $one): array => [$one->deployment_id, $one->with_id, $one->done_to_id])->all());
        $people = User::query()->withTrashed()->whereKey($rows->pluck('by_user_id')->unique())->get()->keyBy('id');

        return $rows->map(static fn (WorkforceAdviceTaken $one): array => [
            'id' => (int) $one->id, 'kind' => View::word('advice', $one->kind), 'who' => Who::employee($staff->get($one->deployment_id)), 'with' => Who::employee($staff->get($one->with_id ?? 0)),
            'because' => array_map(self::sentences(...), $one->because), 'did' => ['code' => $one->did, 'en' => self::didIn($one, 'en'), 'ar' => self::didIn($one, 'ar')], 'done_to' => Who::employee($staff->get($one->done_to_id)),
            'to' => match ($one->did) {
                'version_begun' => ($version = WorkforceDeploymentVersion::query()->where('deployment_id', $one->done_to_id)->where('number', $one->count)->value('id')) === null ? null : "/workforce/studio/versions/{$version}",
                'trial_begun' => "/workforce/academy/trials/{$one->count}",
                default => "/workforce/employees/{$one->done_to_id}?part=history",
            },
            'by' => Who::person($people->get($one->by_user_id)), 'advised_at' => $one->advised_at->toIso8601String(), 'at' => $one->at->toIso8601String(),
        ])->values()->all();
    }

    private static function didIn(WorkforceAdviceTaken $one, string $locale): string
    {
        return View::say('advice_did.'.$one->did.($one->did === 'work_moved' && $one->count === 1 ? '_one' : ''), $locale, ['count' => (string) $one->count]);
    }

    /** @return array<string, mixed> the count with its sentence in both languages */
    private static function sentences(array $why): array
    {
        $said = static fn (string $locale): string => View::say('advice_because.'.$why['key'], $locale, ['count' => (string) $why['count'], 'of' => (string) $why['of'], 'days' => (string) Advice::DAYS, 'work' => (string) $why['work'], 'issue' => $why['issue'] === null ? '' : View::say('issues.'.$why['issue'], $locale)]);

        return $why + ['en' => $said('en'), 'ar' => $said('ar')];
    }
}
