<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Strategy\Evidence\EvidenceRead;
use App\Domain\Strategy\Said;
use App\Models\StrategyBrief;
use JsonSerializable;

/** A brief as one reader may read it. Whatever is shown, written into a file or given to a model is made of this. */
final readonly class BriefRead implements JsonSerializable
{
    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  list<array<string, mixed>>  $lines
     */
    public function __construct(public StrategyBrief $brief, public array $sections, public array $lines, public EvidenceRead $evidence, public bool $withheld) {}

    /** @return list<array<string, mixed>> every fact, with the section it stands in, the gravest first */
    public function facts(): array
    {
        $facts = array_merge(...array_map(
            static fn (array $section): array => array_map(static fn (array $fact): array => [...$fact, 'section' => $section['section']], $section['facts']),
            $this->sections,
        ));
        usort($facts, static fn (array $a, array $b): int => BriefMaker::rank($a['severity']) <=> BriefMaker::rank($b['severity']));

        return $facts;
    }

    /** @return array<string, mixed>|null */
    public function fact(string $key): ?array
    {
        return array_find($this->facts(), static fn (array $one): bool => $one['key'] === $key);
    }

    /** @return list<string> what somebody has to hold to read all that is in here */
    public function needs(): array
    {
        $shown = array_column($this->facts(), 'key');
        $facts = array_filter(array_merge(...array_column($this->brief->sections, 'facts')), static fn (array $one): bool => in_array($one['key'], $shown, true));
        $lines = array_filter($this->brief->charts, fn (array $one): bool => in_array($one['id'], array_column($this->lines, 'id'), true));

        return array_values(array_unique(array_merge(...array_column($facts, 'needs'), ...array_column($lines, 'needs'))));
    }

    /**
     * What is not known, which is something else than that nothing changed.
     *
     * @return array{silent: list<Said>, silent_without_a_name: int, failed: list<Said>, failed_without_a_name: int, lines_failed: bool}
     */
    public function notKnown(): array
    {
        $named = static fn (array $parts): array => array_values(array_map(Said::fromKept(...), array_filter($parts)));
        $coverage = $this->brief->coverage;

        return [
            'silent' => $named($coverage['silent']), 'silent_without_a_name' => count($coverage['silent']) - count(array_filter($coverage['silent'])),
            'failed' => $named($coverage['failed']), 'failed_without_a_name' => count($coverage['failed']) - count(array_filter($coverage['failed'])),
            'lines_failed' => $coverage['lines_failed'],
        ];
    }

    /** @return list<Said> what is not known, each as a whole sentence */
    public function gaps(): array
    {
        $quiet = $this->notKnown();
        $say = static fn (string $key, array $with = []): Said => Said::of('strategy_office.file.'.$key, $with);

        return array_values(array_filter([
            ...array_map(static fn (Said $part): Said => $say('silent', ['parts' => $part]), $quiet['silent']),
            $quiet['silent_without_a_name'] === 0 ? null : $say('silent_unnamed', ['count' => (string) $quiet['silent_without_a_name']]),
            ...array_map(static fn (Said $part): Said => $say('failed', ['parts' => $part]), $quiet['failed']),
            $quiet['failed_without_a_name'] === 0 ? null : $say('failed_unnamed', ['count' => (string) $quiet['failed_without_a_name']]),
            $quiet['lines_failed'] ? $say('lines_failed') : null,
        ]));
    }

    /** How many points it does not hold because there are too many, of those this reader may read. */
    public function more(): int
    {
        return array_sum(array_column($this->sections, 'more'));
    }

    /** Whether something broke while it was written. */
    public function isBroken(): bool
    {
        return $this->brief->coverage['failed'] !== [] || $this->brief->coverage['lines_failed'];
    }

    /** Whether every part could say something, and none of them that a figure is not known. */
    public function isAllKnown(): bool
    {
        return ! $this->isBroken() && $this->brief->coverage['silent'] === [] && array_all($this->facts(), static fn (array $one): bool => ! $one['is_unknown']);
    }

    /** @return list<Said> the lines in which a point is not known, by their titles */
    public function linesWithGaps(): array
    {
        return array_values(array_map(static fn (array $one): Said => $one['title'], array_filter($this->lines, static fn (array $one): bool => array_any(
            array_merge(...array_column($one['lines'], 'points')), static fn (array $point): bool => ! $point['metric']->isAvailable(),
        ))));
    }

    /** @return list<array{source: string, state: string, last_read: string|null}> the books that were not read as they should be when it was written */
    public function sourcesNotRead(): array
    {
        return array_values(array_filter($this->brief->coverage['sources'], static fn (array $one): bool => $one['state'] !== SourceStanding::READ));
    }

    /**
     * A source in the words the guardians have for it.
     *
     * @param  array{source: string, state: string, last_read: string|null}  $kept
     * @return array<string, mixed>
     */
    public static function sourceInWords(array $kept): array
    {
        return [...$kept, 'name' => Said::of('strategy_guard.sources.'.$kept['source']), 'state_said' => Said::of('strategy_guard.standing.'.$kept['state'])];
    }

    /** One sentence on what the brief came to for this reader, and another on what it does not hold. */
    public function inOneSentence(): Said
    {
        $told = count(array_filter($this->facts(), static fn (array $one): bool => ! $one['is_unknown']));

        if ($told === 0) {
            return Said::of('strategy_office.came_to.'.match (true) {
                $this->withheld => 'withheld',
                $this->isAllKnown() && $this->sections !== [] => 'nothing_changed',
                array_any($this->sections, static fn (array $one): bool => $one['state'] === BriefReader::NOTHING_CHANGED) => 'partly_known',
                default => 'not_known',
            });
        }

        $rest = array_filter([
            $this->more() > 0 ? Said::of('strategy_office.came_to.more', ['count' => (string) $this->more()]) : null,
            match (true) {
                $this->isBroken() => Said::of('strategy_office.came_to.some_failed'),
                $this->isAllKnown() => null,
                default => Said::of('strategy_office.came_to.some_not_known'),
            },
            $this->withheld ? Said::of('strategy_office.came_to.some_withheld') : null,
        ]);

        $said = array_reduce($rest, static fn (?Said $before, Said $next): Said => $before === null ? $next : Said::of('strategy_office.came_to.and', ['one' => $before, 'other' => $next]));

        return Said::of('strategy_office.came_to.told', ['count' => (string) $told, 'rest' => $said === null ? '' : Said::of('strategy_office.came_to.rest', ['said' => $said])]);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['sections' => $this->sections, 'lines' => $this->lines, 'not_known' => $this->notKnown(), 'came_to' => $this->inOneSentence(), 'more' => $this->more(), 'withheld' => $this->withheld];
    }
}
