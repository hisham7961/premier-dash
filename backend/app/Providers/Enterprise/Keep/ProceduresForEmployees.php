<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Keep;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Procedures\Found;
use App\Domain\Enterprise\Procedures\InForce;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\EnterpriseProcedureVersion;

/**
 * How things are done here, as it holds today, with its number and version. Where a year that is over is asked about,
 * what held then as well, named as that. The person the employee works for is who may read it, and nobody else is asked.
 *
 * What a procedure says is told as its text. An order in it is an order to people, and none to whoever reads it here.
 */
final readonly class ProceduresForEmployees implements Source
{
    public function __construct(private InForce $inForce) {}

    public function key(): string
    {
        return 'procedure';
    }

    public function find(SourceAsk $ask): array
    {
        $year = array_find($ask->words, static fn (string $one): bool => preg_match('/^20\d{2}$/', $one) === 1 && (int) $one <= (int) substr($ask->today, 0, 4));
        $words = array_values(array_filter($ask->words, static fn (string $one): bool => $one !== $year));

        $found = $this->inForce->meeting($ask->acting->user, $ask->companies, $words, PHP_INT_MAX, $year === null ? null : (int) $year);

        return array_map($this->known(...), array_slice(array_filter($found, static fn (Found $one): bool => self::isOpen($one->version, $ask)), 0, $ask->atMost));
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        $stands = [];

        foreach ($this->inForce->now($ask->acting->user, $ask->companies, array_map(intval(...), array_filter($ids, static fn (string $one): bool => ctype_digit($one)))) as $id => $one) {
            self::isOpen($one, $ask) && $stands[(string) $id] = $this->atSource($one, $ask);
        }

        // What is told is told by its version, `9.3` for version 3 of the procedure 9, and is asked about as that: it may hold no more, and its words may be gone.
        foreach (array_filter($ids, static fn (string $one): bool => preg_match('/^\d+\.\d+$/', $one) === 1) as $id) {
            $one = $this->inForce->version($ask->acting->user, $ask->companies, ...array_map(intval(...), explode('.', $id)));
            $one !== null && self::isOpen($one, $ask) && $stands[$id] = $this->atSource($one, $ask);
        }

        return $stands;
    }

    /** One whose words stand in a paper is there for whoever may open that paper, and for nobody else: what is told of it is kept and handed on. */
    private static function isOpen(EnterpriseProcedureVersion $one, SourceAsk $ask): bool
    {
        return $one->legal_document_id === null || Papers::mayRead($one->legalDocument, $ask->acting->user);
    }

    private function known(Found $found): Known
    {
        $one = $found->version;
        $id = $one->enterprise_procedure_id.'.'.$one->version;

        return new Known('company', $found->passage, ['kind' => $this->key(), 'id' => $id, 'title' => self::title($one)], Standing::OWNER_STATED, $one->from_day->toDateString(), self::needs($one),
            key: 'procedure:'.$id, about: self::title($one).($found->heading === null ? '' : ', '.$found->heading), kind: 'fact', appliesTo: self::days($one, $found->holdsToday), until: $one->to_day?->toDateString(),
            outOfDate: $found->holdsToday ? null : Known::MOVED_ON, companyId: (int) $one->legal_entity_id, link: self::link($one, $found->holdsToday));
    }

    private function atSource(EnterpriseProcedureVersion $one, SourceAsk $ask): AtSource
    {
        $holds = $this->inForce->holdsToday($ask->company((int) $one->legal_entity_id), $one);

        return new AtSource(AtSource::markOf((int) $one->id, $one->text_sha256, $one->legal_document_extraction_id), self::title($one), (string) $one->version, $one->from_day->toDateString(), self::needs($one), self::link($one, $holds), $holds);
    }

    private static function title(EnterpriseProcedureVersion $one): string
    {
        return __('enterprise_keep.found.titled', ['title' => $one->title, 'number' => $one->procedure->number, 'version' => $one->version], 'en');
    }

    private static function days(EnterpriseProcedureVersion $one, bool $holdsToday): string
    {
        return __('enterprise_keep.found.'.($holdsToday ? 'holds_since' : 'held_then'), ['from' => $one->from_day->toDateString(), 'to' => (string) $one->to_day?->toDateString()], 'en');
    }

    private static function link(EnterpriseProcedureVersion $one, bool $holdsToday): string
    {
        return "/enterprise/excellence/procedures/{$one->enterprise_procedure_id}?entity={$one->legal_entity_id}".($holdsToday ? '' : '&on_day='.$one->from_day->toDateString());
    }

    /** @return list<string> */
    private static function needs(EnterpriseProcedureVersion $one): array
    {
        return array_values(array_unique([Permissions::ENTERPRISE_VIEW, Permissions::ENTERPRISE_VIEW_OPERATIONS, ...$one->needs, ...($one->legalDocument === null ? [] : Papers::needs($one->legalDocument))]));
    }
}
