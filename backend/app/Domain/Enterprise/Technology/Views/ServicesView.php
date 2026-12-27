<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Contracts\Promised;
use App\Domain\Enterprise\Contracts\SaysWhatWasPromised;
use App\Domain\Enterprise\Technology\KindsOfTrouble;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Troubles;
use App\Domain\Enterprise\Technology\Watched;
use App\Domain\Enterprise\Technology\WatchedService;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Timeline;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Intelligence\Technology\ServiceLevel;
use App\Domain\Intelligence\Technology\Spans;
use App\Models\FabricIncident;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Whether services were up while somebody watched, how long nobody did, what went wrong, and what was promised. */
final class ServicesView implements OffersItsOwn, View
{
    use OfTechnology;

    private const array KINDS = ['outage', 'errors', 'slow', 'dependency', 'other'];

    /** @param  iterable<SaysWhatWasPromised>  $promised */
    public function __construct(private readonly Watched $watched, private readonly SubscribedFigures $clock, private readonly KindsOfTrouble $kinds, private readonly iterable $promised) {}

    public function definition(): ViewDefinition
    {
        return self::defined('services', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.09', 'D07.14'], ['service_checks', 'incidents']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('services', self::say('blocks.services'), fn (): ?Table => $this->services($ask, $companies))
            ->block('promises', self::say('blocks.promises'), fn (): ?Table => $this->promises($ask, $companies))
            ->block('incidents', self::say('blocks.incidents'), fn (): ?Timeline => $this->incidents($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'service_checks'))
            ->answer(self::coverage($ask, ['service_checks', 'incidents']), method: self::say('services.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('services', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $its = $this->its($ask, $company);
            $open = Troubles::of((int) $company->id, ...[...$this->span($ask->days, $company), self::KINDS])->filter(static fn (FabricIncident $one): bool => in_array($one->state, ['open', 'watched'], true));
            $sum = static fn (string $what): int => array_sum(array_map(static fn (WatchedService $one): int => (int) $one->{$what}, $its ?? []));
            $hasErrors = array_any($its ?? [], static fn (WatchedService $one): bool => $one->judged !== null);

            return ['services' => self::number($its === null ? null : count($its)), 'uptime' => self::uptime($its), 'watched' => self::watchedShare($its), 'down' => Unit::on($sum('watched') === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(intdiv($sum('down') + 59, 60)), Unit::MINUTES),
                'errors' => self::failedShare($hasErrors ? $sum('errors') : null, $hasErrors ? $sum('judged') : null, $sum('calls')), 'open' => self::number($this->kinds->isAnyToldOf((int) $company->id, self::KINDS) ? $open->count() : null)];
        }, $companies), good: ['uptime', 'watched'], bad: ['down', 'errors', 'open']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function services(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->its($ask, $company) ?? [] as $one) {
                [$said, $tone] = self::state([$one]);
                $rows[] = self::row('service-'.$one->id, ['company' => self::whose($company), 'name' => self::named($one->name), 'project' => self::projectNamed($id, $one->project), 'service' => Column::state($said, $tone), 'uptime' => self::uptime([$one]), 'watched' => self::watchedShare([$one]),
                    'down' => Unit::on($one->watched === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(intdiv($one->down + 59, 60)), Unit::MINUTES), 'middle' => self::number($one->middleMs), 'slow' => self::number($one->slowMs), 'errors' => self::failedShare($one->errors, $one->judged, $one->calls ?? 0)], tone: $tone === Block::ACT ? Block::ACT : null);
            }
        }

        return self::table($ask, 'services', [self::whoseColumn($ask), self::column('name', isMain: true), self::column('project'), self::column('service', Column::STATE), self::column('uptime', Column::FIGURE, true), self::column('watched', Column::FIGURE), self::column('down', Column::FIGURE), self::column('middle', Column::FIGURE), self::column('slow', Column::FIGURE), self::column('errors', Column::FIGURE)], $rows, self::say('services.how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function promises(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->promised as $says) {
                foreach ($says->of($id) as $one) {
                    // Only the days on which it holds count for it or against it.
                    $days = self::daysOf($one, $ask->days);
                    $service = $days === null ? null : array_find($this->its($ask, $company, $days) ?? [], static fn (WatchedService $its): bool => $its->id === $one->source.':'.$one->service);

                    if ($service === null) {
                        continue;
                    }

                    [$from, $to] = $this->span($days, $company);
                    $leftOut = Spans::joined(array_map(static fn (Span $span): array => [$span->from, $span->to], $one->excused), $from, $to);
                    $excused = Spans::seconds($leftOut);
                    $level = ServiceLevel::of($service->whole, $service->watched, $service->down, $one->percent, $excused, $leftOut === [] ? 0 : min($service->down, Spans::shared($this->outages($id, $one, $from, $to), $leftOut)));
                    $rows[] = self::row('promise-'.$service->id.'-'.md5($one->where), ['company' => self::whose($company), 'name' => self::named($service->name), 'where' => self::named($one->where), 'promised' => Unit::on(Metric::ok(BigDecimal::of($one->percent)), Unit::PERCENT), 'uptime' => self::uptime([$service]), 'watched' => self::watchedShare([$service]),
                        'allowed' => Unit::on(Metric::ok(intdiv($level->allowed ?? 0, 60)), Unit::MINUTES), 'down' => Unit::on(Metric::ok(intdiv($level->down + 59, 60)), Unit::MINUTES), 'excused' => Unit::on(Metric::ok(intdiv($excused, 60)), Unit::MINUTES), 'kept_state' => Column::state(self::say('promise.'.$level->state), match ($level->state) {
                            ServiceLevel::KEPT => Block::GOOD, ServiceLevel::BROKEN => Block::ACT, default => Block::UNKNOWN,
                        })], $one->link);
                }
            }
        }

        return self::table($ask->onPage(1), 'promises', [self::whoseColumn($ask), self::column('name', isMain: true), self::column('where'), self::column('promised', Column::FIGURE), self::column('uptime', Column::FIGURE), self::column('watched', Column::FIGURE), self::column('allowed', Column::FIGURE), self::column('down', Column::FIGURE), self::column('excused', Column::FIGURE), self::column('kept_state', Column::STATE)], $rows, self::say('services.promises_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function incidents(Ask $ask, array $companies): ?Timeline
    {
        $entries = [];

        foreach ($companies as $id => $company) {
            foreach (Troubles::of($id, ...[...$this->span($ask->days, $company), self::KINDS])->take(20) as $one) {
                $project = Projects::of($id)->meant((int) $one->connect_source_id, $one->project_key);

                if (self::project($ask) === null || $project === self::project($ask)) {
                    $entries[] = ['at' => $one->opened_at->toIso8601String(), 'title' => self::say('trouble.'.$one->kind, ['name' => $one->service_key ?? self::projectNamed($id, $project)]), 'says' => $one->closed_at === null ? self::say('trouble.'.(in_array($one->state, ['open', 'watched'], true) ? 'still' : 'end_unknown')) : self::say('trouble.lasted', ['minutes' => (int) ceil($one->opened_at->diffInSeconds($one->closed_at) / 60)]),
                        'tone' => in_array($one->state, ['open', 'watched'], true) ? Block::ACT : Block::WATCH, 'source' => self::named(self::sources($ask)[$one->connect_source_id] ?? ''), 'link' => null];
                }
            }
        }

        usort($entries, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return $entries === [] ? null : new Timeline('incidents', self::say('blocks.incidents'), array_slice($entries, 0, 20));
    }

    /** @return list<WatchedService>|null */
    private function its(Ask $ask, LegalEntity $company, ?DateRange $days = null): ?array
    {
        $all = $this->watched->of($company, $days ?? $ask->days);

        return $all === null || self::project($ask) === null ? $all : array_values(array_filter($all, static fn (WatchedService $one): bool => $one->project === self::project($ask)));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function span(DateRange $days, LegalEntity $company): array
    {
        return [$this->clock->dawn($company, $days->startDate()), $this->clock->close($company, $days->endDate())];
    }

    /** The days asked about on which a promise holds, or null where there is none that has begun. */
    private static function daysOf(Promised $one, DateRange $days): ?DateRange
    {
        [$from, $until] = [max($one->from ?? '', $days->startDate()), min($one->until ?? '9999-12-31', $days->endDate())];

        return $from > $until || $from > now()->toDateString() ? null : DateRange::of($from, $until);
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> when it was told to be down, each time once however many alarms told of it */
    private function outages(int $company, Promised $one, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Spans::joined(Troubles::of($company, $from, $to, ['outage'])->filter(static fn (FabricIncident $its): bool => (int) $its->connect_source_id === $one->source && $its->service_key === $one->service)
            ->map(static fn (FabricIncident $its): array => [CarbonImmutable::parse($its->opened_at), $its->closed_at === null ? $to : CarbonImmutable::parse($its->closed_at)])->values()->all(), $from, $to);
    }
}
