<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Planning\Commitment;
use App\Domain\Enterprise\Planning\Commitments;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One list of what has to be paid next, each with its paper and its day. Nothing is paid from here. */
final class DueView implements View
{
    use OfPlans;

    public const KEY = 'treasury.due';

    private const int DAYS = 30;

    private const int TILES = 6;

    public function __construct(private readonly Commitments $commitments, private readonly EntityClock $clock) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('views.due'), self::say('views.due_about'), self::needs(), ['D11.03'], [], isOfDays: false, isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = array_map(fn (LegalEntity $one): string => $this->clock->today($one)->toDateString(), $companies);
        $all = array_merge(...array_values(array_map(fn (LegalEntity $one): array => $this->commitments->of($one, CarbonImmutable::parse($today[(int) $one->id])->addDays(self::DAYS)->toDateString()), $companies)));
        [$open, $hidden] = self::open($ask, array_values(array_filter($all, static fn (Commitment $one): bool => ! $one->comesIn() && $one->on !== null)));
        $counted = array_values(array_filter($open, static fn (Commitment $one): bool => ! $one->isToldTwice));

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): ?Figures => self::atAGlance($counted, $today))
            ->block('due', self::say('blocks.due'), static fn (): ?Table => self::listed($ask, 'due', $counted, $companies, $today, self::say('views.due_says')))
            ->block('to_know', self::say('blocks.to_know'), static fn () => self::toKnow($hidden, count($open) - count($counted)))
            ->answer(array_values(array_map(static fn (int $id, LegalEntity $one) => self::covered($one, array_any($all, static fn (Commitment $its): bool => $its->company === $id), 'views.nothing_bound'), array_keys($companies), $companies)),
                method: self::say('views.due_method', ['n' => self::DAYS]), state: $counted === [] ? Answer::UNAVAILABLE : null);
    }

    /**
     * @param  list<Commitment>  $some
     * @param  array<int, string>  $today
     */
    private static function atAGlance(array $some, array $today): ?Figures
    {
        $sums = [];

        foreach ($some as $one) {
            $at = $one->amount->currency;
            $sums[$at]['due'] = ($sums[$at]['due'] ?? Money::zero($at))->plus($one->amount);
            $one->isLate($today[$one->company]) && $sums[$at]['late'] = ($sums[$at]['late'] ?? Money::zero($at))->plus($one->amount);
        }

        ksort($sums);
        $tiles = [];

        foreach ($sums as $currency => $its) {
            $tiles[] = new Tile('due-'.$currency, self::say('views.due_tile', ['currency' => $currency]), Metric::ok($its['due']), says: self::say('views.due_tile_says', ['n' => self::DAYS]));
            isset($its['late']) && $tiles[] = new Tile('late-'.$currency, self::say('views.late_tile', ['currency' => $currency]), Metric::ok($its['late']), isMoreBetter: false, says: self::say('views.late_tile_says'));
        }

        return $tiles === [] ? null : new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_slice($tiles, 0, self::TILES));
    }
}
