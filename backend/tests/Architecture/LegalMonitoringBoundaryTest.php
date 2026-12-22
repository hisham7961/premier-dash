<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Legal\Monitoring\SourceTexts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SplFileInfo;

/**
 * Where the words of a law may come from, and what a change in them may never touch.
 */
final class LegalMonitoringBoundaryTest extends TestCase
{
    /** @return array<string, string> path under `app/` to its code, comments taken out */
    private static function code(string ...$under): array
    {
        $root = dirname(__DIR__, 2).'/app/';
        $found = [];

        foreach ($under as $folder) {
            /** @var iterable<SplFileInfo> $files */
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.$folder, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $source = (string) preg_replace('#/\*.*?\*/|^\s*//[^\n]*#ms', '', (string) file_get_contents($file->getPathname()));
                    $found[substr($file->getPathname(), strlen($root))] = $source;
                }
            }
        }

        self::assertNotSame([], $found);

        return $found;
    }

    /**
     * A text of a source was read from the source or handed over by a person. There is one place that
     * writes one, it takes a fetch, a file or what somebody typed, and nothing that answers for a
     * model can reach it.
     */
    #[Test]
    public function the_words_of_a_law_never_come_from_a_model(): void
    {
        $writers = [];

        foreach (self::code('') as $path => $code) {
            if (preg_match("/LegalSourceText::(query\(\)->)?(create|insert|forceCreate|upsert|firstOrCreate|updateOrCreate)|new LegalSourceText\b|table\('legal_source_texts'\)/", $code) === 1) {
                $writers[] = $path;
            }
        }

        self::assertSame(['Domain/Legal/Monitoring/SourceTexts.php'], $writers);

        // The keeper takes no generated words: neither it nor the reader it uses knows a gateway.
        foreach ([SourceTexts::class, LegalTextReader::class] as $class) {
            $source = (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());
            self::assertDoesNotMatchRegularExpression('/Gateway|ToolRegistry|Assistant|Completion|Provider\b/', $source, $class);
        }

        // And nothing on the model's side hands words to a source.
        foreach (self::code('Domain/Ai') as $path => $code) {
            self::assertDoesNotMatchRegularExpression('/SourceTexts|SourceRegistry|SourceChanges|recordText|legal_source_(texts|versions)/', $code, $path);
        }
    }

    /**
     * What a rate change would come to is worked out beside the recorded figures. The figures
     * themselves are what was invoiced and declared, and nothing in the centre writes one.
     */
    #[Test]
    public function nothing_in_the_centre_writes_a_recorded_figure(): void
    {
        $mirror = 'invoices|invoice_items|invoice_taxes|taxes|account_moves|account_move_lines|accounting_entries|payments|sales_orders|sales_order_lines|fiscal_positions|products|partners';
        $write = '(insert|insertGetId|insertOrIgnore|update|updateOrInsert|upsert|delete|truncate|increment|decrement)';

        foreach (self::code('Domain/Legal', 'Http/Controllers/Api/V1/Legal') as $path => $code) {
            self::assertDoesNotMatchRegularExpression("/table\('({$mirror})( as \w+)?'\)(?:(?!;).)*->{$write}\(/s", $code, $path);
            self::assertDoesNotMatchRegularExpression('/\b(Invoice|InvoiceItem|InvoiceTax|Tax|Payment|SalesOrder|FiscalPosition|Partner)::(query\(\)(?:(?!;).)*->)?(create|update|insert|upsert|delete|forceCreate)\(/s', $code, $path);
        }
    }

    /**
     * Work nobody is signed in for says whose records it reads. A job is held to its one entity, a
     * command only chooses which entities to queue, and two read the public list of sources, which
     * belongs to no company.
     */
    #[Test]
    public function every_unattended_legal_pass_is_held_to_what_it_may_read(): void
    {
        $held = [];
        $public = ['Jobs/CheckLegalSource.php', 'Console/Commands/CheckLegalSources.php'];

        foreach (self::code('Jobs', 'Console/Commands') as $path => $code) {
            if (preg_match('/use App\\\\(Domain\\\\Legal|Models\\\\Legal)/', $code) !== 1 || in_array($path, $public, true)) {
                continue;
            }

            if (str_starts_with($path, 'Jobs/')) {
                self::assertStringContainsString('->runOnly($this->legalEntityId,', $code, $path.' reads records without saying whose');
                self::assertStringNotContainsString('runUnscoped', $code, $path.' was handed one entity and could read them all');
            } else {
                self::assertStringContainsString('->runUnscoped(', $code, $path.' would find nothing, as nobody is signed in');
                self::assertStringContainsString('::dispatch(', $code, $path.' should choose who is looked at and queue the look');
            }

            $held[] = $path;
        }

        self::assertContains('Jobs/WatchLegalEntity.php', $held);
        self::assertContains('Console/Commands/WatchLegalEntities.php', $held);

        foreach ($public as $path) {
            self::assertDoesNotMatchRegularExpression('/LegalEntity\b|LegalObligation|LegalDocument|LegalCase|LegalRisk/', self::code('Jobs', 'Console/Commands')[$path], $path);
        }

        // Being held to an entity on nobody's behalf is for work with no reader. A page that did it
        // would show an entity to somebody who was never given it. The notices are worked out by the
        // scheduler, and who may read each is asked one person at a time after that.
        foreach (self::code('') as $path => $code) {
            if (str_contains($code, '->runOnly(') && $path !== 'Providers/Legal/CentreNotices.php') {
                self::assertStringStartsWith('Jobs/', $path);
            }

            if (str_starts_with($path, 'Http/')) {
                self::assertDoesNotMatchRegularExpression('/\bLegalNotices\b|\bCentreNotices\b/', $code, $path);
            }
        }
    }

    /** Whoever reads why a figure is old is told that a pass was cut off, and not left with silence. */
    #[Test]
    public function every_legal_pass_closes_its_own_record_when_it_is_cut_off(): void
    {
        foreach (self::code('Jobs') as $path => $code) {
            if (preg_match('/use App\\\\(Domain\\\\Legal|Models\\\\Legal)/', $code) !== 1) {
                continue;
            }

            self::assertStringContainsString('function failed(', $code, $path);

            // Trying again needs a wait between the tries, or three failures take one second.
            if (preg_match('/\$tries = ([2-9])/', $code) === 1) {
                self::assertStringContainsString('$backoff', $code, $path);
            }
        }
    }

    /**
     * One way to tell somebody something. A legal service that wrote its own row would skip the
     * reader's permissions, their quiet hours, the record of what was sent and the once-only key.
     */
    #[Test]
    public function nothing_in_the_centre_writes_a_notice_itself(): void
    {
        foreach (self::code('Domain/Legal', 'Http/Controllers/Api/V1/Legal', 'Providers/Legal', 'Jobs') as $path => $code) {
            self::assertDoesNotMatchRegularExpression(
                "/\bNotification::(query\(\)(?:(?!;).)*->)?(create|firstOrCreate|updateOrCreate|insert|upsert|forceCreate)\(|new Notification\(|table\('notifications'\)/s", $code, $path,
            );
        }
    }
}
