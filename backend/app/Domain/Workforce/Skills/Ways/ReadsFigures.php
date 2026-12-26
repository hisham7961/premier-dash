<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Skills\HowFarRead;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Words;

/**
 * Figures of a company, whether its books are in Odoo, in two accounts of it or kept here, each as the engine that owns
 * it says it, and the same figure for the days before. The change between the two is not worked out here.
 */
final readonly class ReadsFigures implements Way
{
    /** @param  list<string>  $ids  as `CompanyFigures::ids()` knows them */
    public function __construct(private array $ids, private bool $withTheDaysBefore = true, private string $usual = 'last_month') {}

    /** @return list<string> */
    public function ids(): array
    {
        return $this->ids;
    }

    public function takes(): array
    {
        return Fields::days();
    }

    public function requires(): array
    {
        return [];
    }

    public function gives(): array
    {
        return ['figures' => $this->withTheDaysBefore ? [...$this->ids, ...array_map(static fn (string $id): string => $id.'.before', $this->ids)] : $this->ids, 'tables' => []];
    }

    public function named(): string
    {
        return 'figures '.implode(' ', $this->ids).($this->withTheDaysBefore ? ' and before' : '');
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $reach = app(HowFarRead::class);

        return app(Parts::class)->eachCompany($call, $reading, function (Part $part) use ($call, $reading, $reach): void {
            $today = app(EntityClock::class)->today($part->company);
            $days = isset($call->input['from'], $call->input['to']) ? DateRange::of($call->input['from'], $call->input['to']) : DateRange::preset($call->input['range'] ?? $this->usual, $today);

            $told = 0;

            foreach ($this->ids as $at => $id) {
                if (! $call->pulse->beat($id, $at, count($this->ids))) {
                    $reading->unknown('stopped');

                    return;
                }

                // One figure is one step: its rights and its books are read once for it, and anew for the next one.
                if (! ReadOnce::during(fn (): bool => $this->tell($reading, $reach, $part, $id, $days, ''))) {
                    continue;
                }

                $told++;
                $this->withTheDaysBefore && ReadOnce::during(fn (): bool => $this->tell($reading, $reach, $part, $id, $days->previous(), '.before'));
            }

            match ($told) {
                0 => $reading->without(SkillResult::REFUSED, 'not_permitted'),
                count($this->ids) => null,
                default => $reading->unknown('not_permitted'),
            };
        });
    }

    /** False where the reader may not see it: then it is no figure without an amount, but nothing at all. */
    private function tell(Reading $reading, HowFarRead $reach, Part $part, string $id, DateRange $days, string $end): bool
    {
        $told = app(CompanyFigures::class)->metric($part->company, $id, $days);

        if ($told->metric->reason === Unavailable::NOT_PERMITTED) {
            return false;
        }

        // Where the company has several sets of books there is no figure over them, and each of them has one.
        $reading->restsOn(array_any([$told->metric, ...array_column($told->parts, 'metric')], static fn (Metric $one): bool => $one->isAvailable()) ? $told->needs : []);
        $source = CompanyFigures::restsOn($id) ?? 'books';
        $label = $end === '' ? self::called($id) : Words::both('ends.before', ['what' => self::called($id)['en'], 'what_ar' => self::called($id)['ar']]);
        $say = static function (Metric $metric, Part $of) use ($reading, $reach, $id, $end, $days, $label, $source, $told): void {
            $far = $reach->ofFigure($of, $id, $days);
            $isKnown = $metric->isAvailable() && ! $far->isNothing;
            $metric->isAvailable() && $reading->reachedOnly($far);
            $reading->metric(
                $id.$end, $label, $isKnown || ! $metric->isAvailable() ? json_decode((string) json_encode($metric), true) : ['state' => 'unavailable', 'value' => null, 'reason' => $far->why], $of, $source,
                $far->until, CompanyFigures::standsOnOneDay($id) ? null : $days->startDate().'/'.max($days->startDate(), $isKnown ? $far->until : $days->endDate()), $told->kind(),
            );
        };
        $say($told->metric, $part);

        // Two accounts are told apart. There is no figure over them.
        foreach ($told->parts as $one) {
            $say($one['metric'], new Part($part->company, ['company_id' => $one['company_id'], 'name' => $one['name'], 'connection_id' => 0, 'currency' => ''], $one['name']));
        }

        return true;
    }

    /** @return array{en: string, ar: string} */
    private static function called(string $id): array
    {
        return MetricRegistry::has($id) ? ['en' => MetricRegistry::get($id)->label, 'ar' => MetricRegistry::get($id)->labelAr] : Words::called($id);
    }
}
