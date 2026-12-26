<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Support\Redactor;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderMoves;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Support\Facades\DB;

/**
 * What a run asked, answered field by field. The values are kept for the next run, and the answer stands on the
 * order in words like any other, so that whoever reads the work reads what was said.
 */
final readonly class WhatWasAsked
{
    public function __construct(private OrderBoard $board, private RunBook $book, private OfficeContext $offices) {}

    /** What is asked now, or null where nothing is, or where the question came in words alone. */
    public static function open(WorkforceOrder $order): ?WorkforceRun
    {
        $last = $order->awaits !== OrderMoves::ANSWER ? null : WorkforceRun::query()->where('order_id', $order->id)->orderByDesc('number')->first();

        return $last !== null && $last->state === WorkforceRun::ENDED && ($last->asks['fields'] ?? []) !== [] && $last->plan_version === $order->plan_version ? $last : null;
    }

    /**
     * @param  array<string, mixed>  $given  by the names of the fields
     * @return array{0: list<string>, 1: list<string>} what stood in the way, and the names of what does not fit
     */
    public function give(WorkforceOrder $order, ActingFor $by, array $given, ?int $seen = null): array
    {
        return $this->offices->upkeep(fn (): array => DB::transaction(function () use ($order, $by, $given, $seen): array {
            OrderBoard::holdTheWorkOf((int) $order->office_id);
            $run = self::open($order->refresh());
            $given = Redactor::array($given);

            if ($run === null) {
                return [['no_question_is_open'], []];
            }

            [$said, $wrong] = Questions::form($run->asks['fields'], $given);

            if ($wrong !== []) {
                return [['answers_do_not_fit'], $wrong];
            }

            $problems = $this->board->answer($order, $by, self::inWords($run->asks['fields'], $said), $seen);
            $problems === [] && $this->book->hears($run, $said);

            return [$problems, []];
        }), $by->office);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $said
     */
    private static function inWords(array $fields, array $said): string
    {
        $in = app()->getLocale() === 'ar' ? 'ar' : 'en';

        // One alone is read back as it stands, so its value has to be the whole of it.
        return count($fields) === 1 ? self::shown($fields[0], $said[$fields[0]['name']], $in)
            : implode("\n", array_map(static fn (array $one): string => $one['label'][$in].': '.self::shown($one, $said[$one['name']], $in), $fields));
    }

    private static function shown(array $field, mixed $value, string $in): string
    {
        $offered = array_find($field['choices'] ?? [], static fn (array $one): bool => $one['value'] === $value);

        return match (true) {
            $offered !== null => $offered['label'][$in],
            is_bool($value) => $in === 'ar' ? ($value ? 'نعم' : 'لا') : ($value ? 'yes' : 'no'),
            is_array($value) => implode($in === 'ar' ? '، ' : ', ', array_map(strval(...), $value)),
            default => (string) $value,
        };
    }
}
