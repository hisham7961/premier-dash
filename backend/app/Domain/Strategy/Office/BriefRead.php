<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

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

    /** One sentence on what the brief came to for this reader. */
    public function inOneSentence(): Said
    {
        $told = count($this->facts());
        $quiet = $this->notKnown();
        $isAllKnown = $this->brief->coverage['silent'] === [] && $this->brief->coverage['failed'] === [] && ! $quiet['lines_failed'];

        return Said::of('strategy_office.came_to.'.match (true) {
            $told > 0 => 'told',
            $this->withheld => 'withheld',
            $isAllKnown && $this->sections !== [] => 'nothing_changed',
            array_any($this->sections, static fn (array $one): bool => $one['state'] === BriefReader::NOTHING_CHANGED) => 'partly_known',
            default => 'not_known',
        }, ['count' => (string) $told]);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['sections' => $this->sections, 'lines' => $this->lines, 'not_known' => $this->notKnown(), 'came_to' => $this->inOneSentence(), 'withheld' => $this->withheld];
    }
}
