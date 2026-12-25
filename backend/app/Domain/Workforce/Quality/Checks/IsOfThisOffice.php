<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** Every figure, row and name is of the companies of this office and of nobody else. */
final readonly class IsOfThisOffice implements Check
{
    public function key(): string
    {
        return 'is_of_this_office';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        $others = 0;
        $looked = 0;

        foreach ($result->pieces as $piece) {
            foreach ([$piece->result->figures, $piece->result->tables, $piece->again === null ? [] : []] as $part) {
                foreach ($part as $one) {
                    foreach (self::places(is_array($one) ? $one : ['key' => $one->key]) as [$kind, $id]) {
                        $looked++;
                        $others += in_array($id, $kind === 'c' ? $result->companies : $result->entities, true) ? 0 : 1;
                    }
                }
            }
        }

        if ($others > 0) {
            return Found::failed('something_of_another_company', ['looked_at' => $looked, 'others' => $others]);
        }

        // The name is not repeated: whoever reads what the check found may not know that company either.
        $text = $result->text();
        $named = count(array_filter($result->strangers, static fn (string $name): bool => mb_strlen($name) > 3 && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu', $text) === 1));

        return $named > 0 ? Found::failed('names_another_company', ['names' => $named]) : Found::passed(['looked_at' => $looked]);
    }

    /**
     * The books and companies something says it is of: the ending of a key, and the columns of a row.
     *
     * @param  array<string, mixed>  $one
     * @return list<array{0: string, 1: int}>
     */
    private static function places(array $one): array
    {
        $out = [];
        array_walk_recursive($one, static function (mixed $value, int|string $key) use (&$out): void {
            if ($key === 'key' && is_string($value) && preg_match('/@([ce])(\d+)$/D', $value, $of) === 1) {
                $out[] = [$of[1], (int) $of[2]];
            }

            if (is_numeric($value) && in_array($key, ['company_id', 'legal_entity_id', 'entity_id'], true)) {
                $out[] = [$key === 'company_id' ? 'c' : 'e', (int) $value];
            }
        });

        return $out;
    }
}
