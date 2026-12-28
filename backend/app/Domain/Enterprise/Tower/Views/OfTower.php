<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Operations\Views\OfWork;
use App\Domain\Enterprise\Tower\Alert;
use App\Domain\Enterprise\Tower\AlertsTold;
use App\Domain\Enterprise\Tower\Ranked;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Enterprise\Tower\TowerPages;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;

/** What the pages of the tower have in common: their words, a line of an alert, and what one of several companies says. */
trait OfTower
{
    use OfWork;

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_tower.'.$what, $with);
    }

    private static function severity(string $severity): array
    {
        return Column::state(Said::of('strategy_guard.severity.'.$severity), self::toneOf($severity));
    }

    private static function toneOf(string $severity): string
    {
        return match ($severity) {
            Severity::CRITICAL, Severity::HIGH => Block::ACT,
            Severity::MEDIUM => Block::WATCH,
            default => Block::UNKNOWN,
        };
    }

    /** @param  list<Said>  $some */
    private static function sentence(array $some): ?Said
    {
        return $some === [] ? null : array_reduce(array_slice($some, 1), static fn (Said $all, Said $one): Said => self::say('and_then', ['one' => $all, 'other' => $one]), $some[0]);
    }

    /** @param  list<string>  $areas */
    private static function areas(array $areas): Said
    {
        return self::sentence(array_map(static fn (string $one): Said => self::say('areas.'.$one), $areas)) ?? self::say('areas.operations');
    }

    /** @param  list<string>  $from */
    private static function tellers(array $from): Said
    {
        return self::sentence(array_map(Signal::nameOf(...), $from)) ?? self::say('nothing');
    }

    /** @return array<string, string> the names of those who have something in hand, asked at once */
    private static function holders(array $ranked): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (Ranked $one): ?int => $one->alert->holder(), $ranked))));

        return $ids === [] ? [] : User::query()->whereKey($ids)->pluck('name', 'id')->all();
    }

    /**
     * @param  list<Ranked>  $ranked
     * @param  array<int, LegalEntity>  $companies
     * @return list<array<string, mixed>>
     */
    private static function alertRows(array $ranked, array $companies): array
    {
        $names = self::holders($ranked);

        return array_map(static function (Ranked $one) use ($companies, $names): array {
            $its = $one->alert;
            $state = $its->state();

            return self::row($its->key().'-'.$its->company(), [
                'what' => $its->title(), 'severity' => self::severity($its->severity()), 'company' => self::whose($companies[$its->company()]), 'why' => self::sentence($one->why(3)), 'since' => $its->since(), 'due' => $its->due(),
                'who' => $its->holder() === null ? self::say('nobody') : ($names[$its->holder()] ?? self::say('somebody')), 'state' => match (true) {
                    $state === Signal::OPEN => Column::state(self::say('states.open'), Block::WATCH),
                    $state === Signal::PUT_OFF && $its->until() !== null => Column::state(self::say('states.put_off_until', ['day' => $its->until()]), Block::UNKNOWN),
                    default => Column::state(self::say('states.'.$state), $state === Signal::TAKEN ? Block::GOOD : Block::UNKNOWN),
                },
                'sure' => $its->sure() === null ? self::say('sure.unknown') : self::say('sure.'.$its->sure()), 'areas' => self::areas($its->areas()), 'from' => self::tellers($its->from()), 'worth' => $its->worth(),
            ], TowerPages::alert($its->key(), $its->company()), self::toneOf($its->severity()));
        }, $ranked);
    }

    /** How each stands, where one that was put off stands among them. @param  list<Alert>  $some @return list<Column> */
    private static function stateOf(array $some): array
    {
        return array_any($some, static fn (Alert $one): bool => $one->state() === Signal::PUT_OFF) ? [self::column('state', Column::STATE)] : [];
    }

    /** @return list<int> the companies something else than their books is connected for */
    private static function withSources(Ask $ask): array
    {
        return ReadOnce::of('the companies with a source among '.implode(',', $ask->companies), static fn (): array => ConnectSource::query()->whereIn('legal_entity_id', $ask->companies)->where('state', ConnectSource::GIVEN)->distinct()->pluck('legal_entity_id')->map(intval(...))->all());
    }

    /** @return list<Said> the companies that speak through their books alone, by name */
    private static function onlyBooks(Ask $ask): array
    {
        $some = array_values(array_diff_key(self::companies($ask), array_flip(self::withSources($ask))));
        $names = static fn (string $in): array => array_map(static fn (LegalEntity $one): string => $one->displayName($in), $some);

        return $some === [] ? [] : [self::say('gaps.only_books', ['who' => ['en' => implode(', ', $names('en')), 'ar' => implode('، ', $names('ar'))]])];
    }

    private static function gapsOf(AlertsTold $told): array
    {
        return [
            ...$told->gaps, ...array_map(static fn (string $one): Said => self::say('gaps.silent', ['who' => Signal::nameOf($one)]), $told->silent),
            ...$told->behind > 0 ? [self::say('gaps.behind', ['n' => $told->behind])] : [],
        ];
    }

    /** The part that is about one company, asked of an engine that answers for one. */
    private static function inside(Ask $ask, int $company, Closure $do): mixed
    {
        return $ask->isAboutOne() ? $do() : app(LegalEntityContext::class)->runOverThese($ask->reader, [$company], $do);
    }

    /**
     * What the tower tells stands on other pages, and each of those says how far it reaches. Of a company that has no
     * source beside its books, nothing of its shops, banks, advertising and deliveries can be here, and that is said.
     *
     * @return list<Covered>
     */
    private static function asked(Ask $ask): array
    {
        $have = self::withSources($ask);

        return array_values(array_map(static fn (LegalEntity $one): Covered => in_array((int) $one->id, $have, true)
            ? new Covered((int) $one->id, 'connect', null, self::whose($one), Covered::COMPLETE, seenAt: now()->toImmutable())
            : new Covered((int) $one->id, 'connect', null, self::whose($one), Covered::PARTIAL, seenAt: now()->toImmutable(), why: self::say('sources.only_books')), self::companies($ask)));
    }

    /** @param  int|non-empty-list<int>  $companies */
    private static function view(string $key, int|array $companies, array $with = []): string
    {
        return TowerPages::view($key, $companies, $with);
    }

    /** @param  list<Alert>  $some */
    private static function many(array $some, string $severity): int
    {
        return count(array_filter($some, static fn (Alert $one): bool => $one->severity() === $severity));
    }
}
