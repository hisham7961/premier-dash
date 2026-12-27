<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Contracts\CanBeFound;
use App\Domain\Strategy\Said;
use App\Models\User;

/** The procedures that hold today, by their words. A replaced one is found by whoever asks for its year. */
final readonly class FoundBySearch implements CanBeFound
{
    /** The count of an answer goes no further. */
    private const MOST = 100;

    public function __construct(private InForce $inForce) {}

    public function type(): string
    {
        return 'procedures';
    }

    public function label(): Said
    {
        return Said::of('enterprise_keep.blocks.procedures');
    }

    public function permission(): string
    {
        return Permissions::ENTERPRISE_VIEW_OPERATIONS;
    }

    public function find(User $reader, array $companies, string $words, int $most): array
    {
        [$year, $asked] = self::yearIn($words);
        $found = $this->inForce->meeting($reader, $companies, $asked, self::MOST, $year);

        return ['total' => count($found), 'results' => array_map(static function (Found $one) use ($year): array {
            $its = $one->version;
            $day = $one->holdsToday ? null : max($its->from_day->toDateString(), $year.'-01-01');
            $says = Said::of('enterprise_keep.found.'.($one->holdsToday ? 'now' : 'then'), ['number' => $its->procedure->number, 'version' => $its->version] + ($one->holdsToday ? [] : ['from' => $its->from_day->toDateString(), 'to' => $its->to_day->toDateString()]));

            return ['id' => (int) $its->enterprise_procedure_id, 'title' => $its->title, 'subtitle' => $says->in(app()->getLocale()), 'company' => (int) $its->legal_entity_id, 'to' => "/enterprise/excellence/procedures/{$its->enterprise_procedure_id}?entity={$its->legal_entity_id}".($day === null ? '' : '&on_day='.$day)];
        }, array_slice($found, 0, $most))];
    }

    /** @return array{0: ?int, 1: list<string>} a year that is over, and the words without it */
    public static function yearIn(string $words): array
    {
        $all = array_values(array_filter(explode(' ', PartsOfAText::folded($words)), static fn (string $one): bool => mb_strlen($one) > 1));
        $year = array_find($all, static fn (string $one): bool => preg_match('/^20\d{2}$/', $one) === 1 && (int) $one <= (int) date('Y'));

        return [$year === null ? null : (int) $year, array_values(array_filter($all, static fn (string $one): bool => $one !== $year))];
    }
}
