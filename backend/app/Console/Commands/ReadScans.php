<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Recognition\PicturesOfPages;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use App\Domain\Ai\Attachments\Scanning\ScanVerdict;
use App\Jobs\ReadAttachment;
use App\Jobs\ReadLegalDocument;
use App\Models\AiAttachment;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Has the photographs and scans read that were kept unread while there was no text recognition.
 *
 * Also the files whose reading was cut off. By hand, once recognition has been switched on, and as often
 * as anybody likes: what has been looked at is not queued again. Copies of published laws are not among
 * them, because no law is taken from a picture.
 */
final class ReadScans extends Command
{
    protected $signature = 'premier:read-scans
        {--most=50 : How many at once, the newest first. What somebody uploads meanwhile waits behind them}
        {--check : Only say how many there are}';

    protected $description = 'Read the photographs and scans that were kept while there was no text recognition';

    public function handle(TextRecognition $engine): int
    {
        if (! $engine->available()) {
            $this->error('There is no text recognition here. It needs tesseract with Arabic and English, pdftoppm and pdfinfo, and TEXT_RECOGNITION must not be false. Nothing was changed.');

            return self::FAILURE;
        }

        $this->line($engine->engine().' '.$engine->version().' reads Arabic and English here.');
        $most = $this->option('check') ? 0 : max(0, (int) $this->option('most'));
        $unread = self::unread();
        $inPart = self::readInPart();

        $queued = $unread->clone()->latest('id')->limit($most)->get()->each(self::readFile(...))->count();
        $papers = $inPart->clone()->latest('id')->limit($most - $queued)->get()->each(self::readPaperAgain(...))->count();

        if ($most > 0) {
            $this->info(($queued + $papers).' queued to be read.');
        }

        // Those just queued no longer count as unread, and a paper read in part does until its turn comes.
        $this->line($unread->count().' kept unread and '.($inPart->count() - $papers).' read without their scanned pages.');

        return self::SUCCESS;
    }

    /** How many files wait for somebody to ask for this, whether or not anything here can read them. */
    public static function keptUnread(): int
    {
        return self::unread()->count() + self::readInPart()->count();
    }

    /** @return Builder<AiAttachment> files of which nothing was read */
    private static function unread(): Builder
    {
        return self::atHand()
            ->where(static fn (Builder $one): Builder => $one
                ->where(static fn (Builder $kept): Builder => self::notLookedAt($kept)
                    ->whereIn('state', [AiAttachment::NO_TEXT_LAYER, AiAttachment::UNREADABLE_TEXT])
                    ->whereIn('kind', [Kinds::IMAGE, Kinds::PDF]))
                ->orWhere(static fn (Builder $stopped): Builder => $stopped
                    ->where('state', AiAttachment::FAILED)
                    ->where('failure', AiAttachment::READING_CUT_OFF)));
    }

    /**
     * Legal papers with text on some pages and a picture on others. A file of a conversation keeps no
     * earlier reading to fall back on, so one of those is left with what it has.
     *
     * @return Builder<AiAttachment>
     */
    private static function readInPart(): Builder
    {
        return self::notLookedAt(self::atHand())
            ->where('state', AiAttachment::EXTRACTED)
            ->whereNotNull('legal_entity_id')
            ->whereRaw('json_array_length(summary->?) > 0', [PicturesOfPages::BARE]);
    }

    /** @return Builder<AiAttachment> what is still there, is no law, and may be opened */
    private static function atHand(): Builder
    {
        return AiAttachment::query()
            ->whereNotNull('path')
            ->whereNull('legal_source_id')
            ->where(static fn (Builder $one): Builder => $one->whereNull('legal_entity_id')->orWhereHas('legalDocument'))
            // What the malware scan has not let through is read once it has.
            ->unless(NoFileScanner::standsIn(), static fn (Builder $files): Builder => $files->where('scan_state', ScanVerdict::CLEAN));
    }

    /**
     * @param  Builder<AiAttachment>  $files
     * @return Builder<AiAttachment>
     */
    private static function notLookedAt(Builder $files): Builder
    {
        return $files->whereRaw("coalesce(summary->'recognition'->>'available', 'false') = 'false'");
    }

    private static function readFile(AiAttachment $file): void
    {
        $file->forceFill(['state' => AiAttachment::WAITING, 'failure' => AiAttachment::READING_QUEUED])->save();
        ReadAttachment::soon($file);
    }

    /** What it says stays readable meanwhile. */
    private static function readPaperAgain(AiAttachment $file): void
    {
        ReadLegalDocument::dispatch((int) $file->legal_entity_id, (int) $file->legalDocument()->value('id'));
    }
}
