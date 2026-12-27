<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\Rentals;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\ComplianceRecord;
use App\Models\ConnectSource;
use App\Models\FabricResource;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/** Seats and licences: what is paid for, who uses it, when it is renewed, and which contracts stand behind it. */
final class LicencesView implements OffersItsOwn, View
{
    use OfTechnology;

    private const array KINDS = ['licence', 'seat_plan', 'domain', 'certificate'];

    private const int SOON_DAYS = 30;

    public function definition(): ViewDefinition
    {
        return self::defined('licences', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.16'], ['resources'], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('licences', self::say('blocks.licences'), fn (): ?Table => $this->licences($ask, $companies))
            ->block('contracts', self::say('blocks.contracts'), fn (): ?Table => $this->contracts($ask, $companies), P::LEGAL_VIEW)
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'resources'))
            ->answer(self::coverage($ask, ['resources']), method: self::say('licences.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('licences', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $its = $this->its($ask, (int) $company->id);
            $seated = $its->filter(static fn (FabricResource $one): bool => $one->seats !== null);
            $counted = $seated->filter(static fn (FabricResource $one): bool => $one->seats_used !== null);
            $none = Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);
            $priced = $its->filter(static fn (FabricResource $one): bool => $one->price_month !== null && $one->currency !== null);
            $currencies = $priced->map(static fn (FabricResource $one): string => trim((string) $one->currency))->unique();

            return ['licences' => $its->isEmpty() ? $none : Metric::ok($its->count()), 'seats' => $seated->isEmpty() ? $none : Metric::ok((int) $seated->sum('seats')), 'seats_used' => $counted->isEmpty() ? $none : ($counted->count() === $seated->count() ? Metric::ok((int) $counted->sum('seats_used')) : Metric::ok((int) $counted->sum('seats_used'))->doubted((string) __('enterprise_tech.untold.seats', ['n' => $seated->count() - $counted->count()], 'en'), (string) __('enterprise_tech.untold.seats', ['n' => $seated->count() - $counted->count()], 'ar'))),
                'a_month' => $currencies->count() === 1 ? self::money($priced->reduce(static fn (string $all, FabricResource $one): string => bcadd($all, (string) $one->price_month, 6), '0'), $currencies->first()) : ($currencies->isEmpty() ? $none : Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_tech.untold.several_currencies', locale: 'en'), (string) __('enterprise_tech.untold.several_currencies', locale: 'ar'))),
                'renew_soon' => $its->isEmpty() ? $none : Metric::ok($its->filter(self::isSoon(...))->count())];
        }, $companies), bad: ['a_month']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function licences(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->its($ask, $id)->sortBy(static fn (FabricResource $one): string => ($one->ends_on ?? $one->renews_on)?->toDateString() ?? '9999') as $one) {
                $price = self::money($one->price_month === null ? null : (string) $one->price_month, $one->currency);
                $empty = $one->seats === null || $one->seats_used === null ? null : max(0, $one->seats - $one->seats_used);
                $rows[] = self::row('licence-'.$one->id, ['company' => self::whose($company), 'name' => self::named($one->name), 'kind' => self::say('kinds.'.$one->kind), 'project' => self::projectNamed($id, Projects::of($id)->meant((int) $one->connect_source_id, $one->project_key)), 'seats' => self::number($one->seats), 'seats_used' => self::number($one->seats_used), 'a_month' => $price,
                    'for_empty' => $empty === null || $price->money() === null || (int) $one->seats === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok($price->money()->multipliedBy($empty)->dividedBy($one->seats)), 'renews' => $one->renews_on?->toDateString(), 'ends' => $one->ends_on?->toDateString()], tone: self::isSoon($one) ? Block::WATCH : null);
            }
        }

        return self::table($ask, 'licences', [self::whoseColumn($ask), self::column('name', isMain: true), self::column('kind'), self::column('project'), self::column('seats', Column::FIGURE), self::column('seats_used', Column::FIGURE), self::column('a_month', Column::FIGURE, true), self::column('for_empty', Column::FIGURE), self::column('renews', Column::DAY), self::column('ends', Column::DAY)], $rows, self::say('licences.how'));
    }

    /**
     * Contracts on record that name one of these services. They are kept with the other contracts and only read here.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function contracts(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $names = array_values(array_unique(array_filter(array_map(static fn (string $one): string => mb_strtolower(trim($one)), [...$this->its($ask, $id)->pluck('name')->all(), ...ConnectSource::query()->where('legal_entity_id', $id)->whereIn('id', Rentals::of($id)->pluck('connect_source_id')->unique())->pluck('name')->all()]), static fn (string $one): bool => mb_strlen($one) > 3)));

            foreach ($names === [] ? [] : ComplianceRecord::query()->live()->ofKind('contract')->where('legal_entity_id', $id)->orderByRaw('ends_on nulls last, id')->limit(500)->get() as $one) {
                $label = mb_strtolower($one->label.' '.$one->label_ar);

                if (array_any($names, static fn (string $name): bool => str_contains($label, $name))) {
                    $rows[] = self::row('contract-'.$one->id, ['company' => self::whose($company), 'name' => self::named(['en' => $one->label, 'ar' => $one->label_ar ?? $one->label]), 'renews' => $one->due_on?->toDateString(), 'ends' => $one->ends_on?->toDateString()], '/legal/documents/contracts?entity='.$id);
                }
            }
        }

        return self::table($ask->onPage(1), 'contracts', [self::whoseColumn($ask), self::column('name', isMain: true), self::column('renews', Column::DAY), self::column('ends', Column::DAY)], $rows, self::say('licences.contracts_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            foreach ($this->its($ask, $id) as $one) {
                self::isSoon($one) && $said[] = ['said' => self::say('licences.look.'.($one->ends_on !== null ? 'ends' : 'renews'), ['name' => $one->name, 'day' => ($one->ends_on ?? $one->renews_on)->toDateString()]), 'tone' => Block::WATCH, 'link' => null];
                $one->seats !== null && $one->seats_used !== null && $one->seats_used < $one->seats && $said[] = ['said' => self::say('licences.look.empty', ['name' => $one->name, 'n' => $one->seats - $one->seats_used, 'of' => $one->seats]), 'tone' => Block::WATCH, 'link' => null];
            }
        }

        return self::sentences('look_at', $said);
    }

    /** @return Collection<int, FabricResource> */
    private function its(Ask $ask, int $company): Collection
    {
        return Rentals::of($company)->filter(static fn (FabricResource $one): bool => in_array($one->kind, self::KINDS, true) && (self::project($ask) === null || Projects::of($company)->meant((int) $one->connect_source_id, $one->project_key) === self::project($ask)))->values();
    }

    private static function isSoon(FabricResource $one): bool
    {
        $day = ($one->ends_on ?? $one->renews_on)?->toDateString();

        return $day !== null && $day <= now()->addDays(self::SOON_DAYS)->toDateString();
    }
}
