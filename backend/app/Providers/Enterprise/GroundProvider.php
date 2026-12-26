<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Views\Asked\OffersAChoice;
use App\Domain\Enterprise\Views\Asked\OfItsRecords;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Kept\FactsMoved;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Enterprise\Views\Kept\SourcesMoved;
use App\Domain\Enterprise\Views\Own\SourcesToday;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\StrategyBrand;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/** The views of the center: the example every one is written after, what they can be narrowed by, and what says that something moved. */
final class GroundProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(SourcesToday::class, Areas::VIEWS);
        $this->app->tag([SourcesMoved::class, FactsMoved::class], SaysWhatMoved::TAG);

        foreach ([
            Filter::SOURCE => self::sources(...),
            Filter::PROVIDER => self::providers(...),
            Filter::BRAND => self::brands(...),
            Filter::PROJECT => static fn (User $reader, array $companies): array => self::sources($reader, $companies, ['project']),
            Filter::CHANNEL => static fn (User $reader, array $companies): array => self::sources($reader, $companies, ['store', 'marketplace']),
        ] as $filter => $read) {
            $this->app->bind('enterprise.filter.'.$filter, static fn (): OfItsRecords => new OfItsRecords($filter, $read));
            $this->app->tag('enterprise.filter.'.$filter, OffersAChoice::TAG);
        }
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $kinds  of `ConnectSource::KINDS`, any where none is named
     * @return list<array{value: int, title: string}>
     */
    private static function sources(User $reader, array $companies, array $kinds = []): array
    {
        return ConnectSource::query()->whereIn('legal_entity_id', $companies)->where('state', '!=', ConnectSource::FOUND)->when($kinds !== [], static fn ($found) => $found->whereIn('kind', $kinds))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'legal_entity_id'])
            ->map(static fn (ConnectSource $one): array => ['value' => (int) $one->id, 'title' => $one->name])->values()->all();
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{value: string, title: string}>
     */
    private static function providers(User $reader, array $companies): array
    {
        // The account may be held by another company: what is offered is the word of its provider and nothing of the account.
        return DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')
            ->whereIn('s.legal_entity_id', $companies)->where('s.state', '!=', ConnectSource::FOUND)->distinct()->orderBy('a.provider')->pluck('a.provider')->map(static fn (string $one): array => ['value' => $one, 'title' => str($one)->headline()->value()])->values()->all();
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{value: int, title: Said}>
     */
    private static function brands(User $reader, array $companies): array
    {
        return StrategyBrand::query()->whereIn('legal_entity_id', $companies)->orderBy('id')->get()
            ->map(static fn (StrategyBrand $one): array => ['value' => (int) $one->id, 'title' => Said::of('enterprise_ground.as_told', ['name' => ['en' => $one->name, 'ar' => $one->name_ar ?? $one->name]])])->values()->all();
    }
}
