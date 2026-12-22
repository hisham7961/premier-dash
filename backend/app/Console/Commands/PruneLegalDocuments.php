<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Models\LegalDocument;
use Illuminate\Console\Command;

/**
 * Removes the files of legal documents that no longer have to be kept.
 *
 * Only where somebody recorded a day to keep a document until and that day has passed. A document
 * with no such day is kept, because nothing here decides how long a law requires anything.
 *
 * What goes is the file and every word copied out of it. What stays is the record: what kind of
 * paper it was, its versions, its hash, what a person confirmed from it and who opened it. A
 * document under a legal hold keeps everything, whatever its day says.
 */
final class PruneLegalDocuments extends Command
{
    protected $signature = 'premier:prune-legal-documents {--dry-run : Say what would go and remove nothing}';

    protected $description = 'Remove the files of legal documents whose retention has ended, unless a legal hold keeps them';

    public function handle(DocumentRegister $register, LegalEntityContext $context): int
    {
        $entities = $context->runUnscoped(static fn (): array => LegalDocument::query()
            ->whereNotNull('retain_until')
            ->whereNull('bytes_discarded_at')
            ->where('retain_until', '<', BusinessTime::today()->toDateString())
            ->distinct()
            ->orderBy('legal_entity_id')
            ->pluck('legal_entity_id')
            ->all());

        [$removed, $held] = [0, 0];

        foreach ($entities as $legalEntityId) {
            [$gone, $kept] = $this->prune($register, $context, (int) $legalEntityId);
            $removed += $gone;
            $held += $kept;
        }

        $this->info(sprintf(
            '%s%d file(s) past their retention %s; %d kept by a legal hold.',
            $this->option('dry-run') ? '[dry-run] ' : '',
            $removed,
            $this->option('dry-run') ? 'would be removed' : 'removed',
            $held,
        ));

        return self::SUCCESS;
    }

    /**
     * One legal person's documents, one at a time.
     *
     * The hold is asked again by the register as it removes each one, with the row locked, so a
     * hold placed after this list was read still stops it.
     *
     * @return array{0: int, 1: int} how many went, and how many a hold kept
     */
    private function prune(DocumentRegister $register, LegalEntityContext $context, int $legalEntityId): array
    {
        return $context->runUnscoped(function () use ($register, $legalEntityId): array {
            $due = LegalDocument::query()
                ->where('legal_entity_id', $legalEntityId)
                ->whereNotNull('retain_until')
                ->whereNull('bytes_discarded_at')
                ->where('retain_until', '<', BusinessTime::today()->toDateString())
                ->orderBy('id')
                ->get();

            if ($this->option('dry-run')) {
                return [$due->where('legal_hold', false)->count(), $due->where('legal_hold', true)->count()];
            }

            [$gone, $kept] = [0, 0];

            foreach ($due as $document) {
                [$pruned, $problems] = $register->discardBytes($document);

                if ($pruned !== null) {
                    $gone++;
                } elseif ($problems === ['hold:set']) {
                    $kept++;
                } else {
                    $this->warn('Document '.$document->id.' was not pruned: '.implode(' ', $problems));
                }
            }

            return [$gone, $kept];
        });
    }
}
