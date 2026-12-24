<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

/**
 * Removes the files of legal documents that no longer have to be kept.
 *
 * Only where somebody recorded a day to keep a document until and that day has passed. A document
 * with no such day is kept, because nothing here decides how long a law requires anything.
 *
 * What goes is the file and every word copied out of it. What stays is the record: what kind of
 * paper it was, its versions, its hash, what a person confirmed from it, who opened it, and a line
 * one of our own letters cites. A document under a legal hold keeps everything, whatever its day
 * says, and so does one that a letter still open rests on.
 */
final class PruneLegalDocuments extends Command
{
    protected $signature = 'premier:prune-legal-documents {--dry-run : Say what would go and remove nothing}';

    protected $description = 'Remove the files of legal documents whose retention has ended, unless a legal hold keeps them';

    public function handle(DocumentRegister $register, LegalEntityContext $context): int
    {
        // Our own day counts too: further east it has ended already. Each entity is then asked by its own.
        $entities = $context->runUnscoped(static fn (): array => LegalDocument::query()
            ->whereNotNull('retain_until')
            ->whereNull('bytes_discarded_at')
            ->where('retain_until', '<=', BusinessTime::today()->toDateString())
            ->distinct()
            ->orderBy('legal_entity_id')
            ->pluck('legal_entity_id')
            ->all());

        $counted = ['removed' => 0, 'hold:set' => 0, 'retention:letter_open' => 0];

        foreach ($entities as $legalEntityId) {
            foreach ($this->prune($register, $context, (int) $legalEntityId) as $outcome) {
                $counted[$outcome]++;
            }
        }

        $this->info(sprintf(
            '%s%d file(s) past their retention %s; %d kept by a legal hold, %d for a letter still open.',
            $this->option('dry-run') ? '[dry-run] ' : '',
            $counted['removed'],
            $this->option('dry-run') ? 'would be removed' : 'removed',
            $counted['hold:set'],
            $counted['retention:letter_open'],
        ));

        return self::SUCCESS;
    }

    /**
     * One legal person's documents, one at a time.
     *
     * The hold is asked again by the register as it removes each one, with the row locked, so a
     * hold placed after this list was read still stops it.
     *
     * @return list<'removed'|'hold:set'|'retention:letter_open'> what became of each
     */
    private function prune(DocumentRegister $register, LegalEntityContext $context, int $legalEntityId): array
    {
        return $context->runUpkeepOf($legalEntityId, function () use ($register, $legalEntityId): array {
            $today = (new EntityClock)->today(LegalEntity::query()->findOrFail($legalEntityId));
            $due = LegalDocument::query()
                ->with('legalEntity')
                ->whereNotNull('retain_until')
                ->whereNull('bytes_discarded_at')
                ->where('retain_until', '<', $today->toDateString())
                ->orderBy('id')
                ->get();

            $outcomes = [];

            foreach ($due as $document) {
                $why = $this->option('dry-run') ? DocumentRegister::whyKept($document) : $register->discardBytes($document)[1];
                $outcome = $why[0] ?? 'removed';

                if (in_array($outcome, ['removed', 'hold:set', 'retention:letter_open'], true)) {
                    $outcomes[] = $outcome;
                } else {
                    $this->warn('Document '.$document->id.' was not pruned: '.implode(' ', $why));
                }
            }

            return $outcomes;
        });
    }
}
