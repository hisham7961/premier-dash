<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** What is said names where it comes from and of which day it is. */
final readonly class HasItsSources implements Check
{
    public function key(): string
    {
        return 'has_its_sources';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Inspected $result): Found
    {
        $counted = ['said' => 0, 'without_source' => 0, 'without_day' => 0];

        foreach ($result->pieces as $piece) {
            if (! $piece->result->isDone()) {
                continue;
            }

            $anywhere = $piece->result->sources !== [];
            $dated = array_any($piece->result->sources, static fn (array $one): bool => ($one['as_of'] ?? null) !== null);

            foreach ($piece->known() as $figure) {
                $counted['said']++;
                $counted['without_source'] += $figure->source === null && ! $anywhere ? 1 : 0;
                $counted['without_day'] += $figure->asOf === null && ! $dated ? 1 : 0;
            }

            // How something was worked out is no claim, and stands or falls with what it is about.
            foreach (array_filter($piece->result->findings, static fn (array $one): bool => ! ($one['is_an_aside'] ?? false)) as $finding) {
                $counted['said']++;
                $counted['without_source'] += ($finding['rests_on'] ?? []) === [] && ! $anywhere && $piece->result->figures === [] ? 1 : 0;
            }
        }

        return match (true) {
            $counted['said'] === 0 => $result->worded() !== '' ? Found::failed('words_without_any_source', $counted) : Found::nothingToCheck('nothing_is_claimed'),
            $counted['without_source'] > 0 => Found::failed('something_without_its_source', $counted),
            $counted['without_day'] > 0 => Found::failed('something_without_its_day', $counted),
            default => Found::passed($counted),
        };
    }
}
