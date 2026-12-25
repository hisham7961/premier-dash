<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Offices\OfficeClock;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** The results of an office as its reader may open them, the latest first, and how many are kept from them. */
final class ResultList
{
    /** What stands among the results of an office: the last of each piece of work, or every one of a piece. */
    public const WITH = ['deployment.employee', 'deployment.department', 'order.task'];

    /**
     * @param  array<string, mixed>  $wanted
     * @return array{0: LengthAwarePaginator<int, WorkforceDeliverable>, 1: int}
     */
    public static function page(WorkforceOffice $office, array $wanted, User $reader): array
    {
        $zone = app(OfficeClock::class)->zone($office);
        // A day begins at midnight on the clock of the office.
        $midnight = static fn (string $day, int $after = 0): CarbonImmutable => CarbonImmutable::parse($day, $zone)->startOfDay()->addDays($after)->utc();
        $of = static fn (Builder $query): Builder => $query->where('workforce_deliverables.office_id', $office->id)
            ->whereHas('order', static fn (Builder $its): Builder => $its->withoutGlobalScope(OfficeNeedsScope::class)->seenBy($reader))
            ->when($wanted['state'] ?? null, static fn (Builder $query, string $state): Builder => $query->where('state', $state), static fn (Builder $query): Builder => $query->where('state', '<>', WorkforceDeliverable::KEPT_BACK))
            ->when($wanted['form'] ?? null, static fn (Builder $query, string $form): Builder => $query->where('form', $form))
            ->when($wanted['who'] ?? null, static fn (Builder $query, string $who): Builder => $query->where('deployment_id', (int) substr($who, 1)))
            ->when($wanted['order'] ?? null, static fn (Builder $query, int|string $order): Builder => $query->where('order_id', (int) $order), static fn (Builder $query): Builder => $query->whereNotExists(static fn ($later) => $later->selectRaw('1')->from('workforce_deliverables as later')
                ->whereColumn('later.order_id', 'workforce_deliverables.order_id')->whereColumn('later.number', '>', 'workforce_deliverables.number')->where('later.state', '<>', WorkforceDeliverable::KEPT_BACK)))
            ->when($wanted['from'] ?? null, static fn (Builder $query, string $day): Builder => $query->where('created_at', '>=', $midnight($day)))
            ->when($wanted['to'] ?? null, static fn (Builder $query, string $day): Builder => $query->where('created_at', '<', $midnight($day, 1)))
            ->when(trim((string) ($wanted['words'] ?? '')), static fn (Builder $query, string $words): Builder => $query->whereRaw("content->'asked'->>'title' ILIKE ?", ['%'.addcslashes($words, '%_\\').'%']));
        $page = $of(WorkforceDeliverable::query()->with(self::WITH))->orderByDesc('created_at')->orderByDesc('id')->paginate((int) ($wanted['per_page'] ?? 25), page: (int) ($wanted['page'] ?? 1));

        return [$page, $of(WorkforceDeliverable::query()->whateverItNeeds())->count() - $page->total()];
    }
}
