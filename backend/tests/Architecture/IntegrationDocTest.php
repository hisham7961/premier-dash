<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * docs/ODOO_INTEGRATION.md §5 against the engine it describes.
 *
 * The document is hand-written, so none of the generated-artefact checks
 * (`premier:openapi --check`, `premier:metrics-doc --check`, `premier:ai-corpus --check`)
 * covers it. It had drifted in the most expensive direction a document can: §5 described the
 * sync engine as paging by **offset** inside a `write_date` window and prescribed, as the fix,
 * the keyset resume the engine had meanwhile grown — so a reader was sent to repair a defect
 * that no longer existed while the correction that replaced it went undocumented.
 *
 * These assertions are deliberately narrow. They do not try to prove the document is right;
 * no test can. They pin the one claim whose truth value is decidable from the tree — which of
 * offset paging and keyset resume the engine uses, and for which models — so that the document
 * and `SyncRunner` cannot drift apart again in silence.
 */
final class IntegrationDocTest extends TestCase
{
    private const DOC = 'docs/ODOO_INTEGRATION.md';

    private const RUNNER = 'app/Domain/Sync/SyncRunner.php';

    private function doc(): string
    {
        $path = base_path('../'.self::DOC);
        self::assertFileExists($path, self::DOC.' is the document under test');

        return (string) file_get_contents($path);
    }

    private function runner(): string
    {
        $path = base_path(self::RUNNER);
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    #[Test]
    public function the_integration_doc_does_not_claim_offset_paging_for_a_model_with_write_date(): void
    {
        $runner = $this->runner();

        // The premise: the engine really does resume by key for a model that exposes
        // write_date. If either of these ever stops being true, this test is asserting the
        // wrong thing and should fail here rather than pass over a stale document.
        self::assertStringContainsString(
            "\$order = \$hasWriteDate ? 'write_date asc, id asc' : 'id asc';",
            $runner,
            'SyncRunner no longer chooses the sort by whether write_date exists',
        );
        self::assertStringContainsString(
            "\$keyset = \$order === 'write_date asc, id asc';",
            $runner,
            'SyncRunner no longer keys the keyset walk off that sort',
        );
        self::assertMatchesRegularExpression(
            '/private static function after\(array \$cursor\): array/',
            $runner,
            'SyncRunner::after() — the resume domain — is gone',
        );

        $doc = $this->doc();

        self::assertStringNotContainsString(
            'walks a window by **offset**',
            $doc,
            self::DOC.' still describes the pass as walking a window by offset. SyncRunner '
            .'resumes by key for every model that exposes write_date; offset paging survives '
            .'only for a model whose capability set has none.',
        );

        // And it must not prescribe the keyset domain as future work, which is the other half
        // of the same drift: the engine already sends it.
        self::assertStringNotContainsString(
            'The fix is keyset paging on the real composite key',
            $doc,
            self::DOC.' still prescribes keyset paging as the fix for a defect the engine has '
            .'already corrected.',
        );
        self::assertStringNotContainsString(
            'restoring the dropped column',
            $doc,
            self::DOC.' still asks for sync_checkpoints.cursor_odoo_id back. The resume is not '
            .'a comparison against an id, so there is no id to store.',
        );
    }

    /** What differs from one release of Odoo to the next is written by the lists the readings go by. */
    #[Test]
    public function the_tables_by_release_are_the_ones_the_lists_write(): void
    {
        $this->artisan('premier:odoo-releases-doc --check')->assertSuccessful();
    }

    #[Test]
    public function the_integration_doc_states_the_resume_the_engine_actually_sends(): void
    {
        $doc = $this->doc();

        // Not vacuous in the other direction either: having denied the stale claim, the
        // section has to make the true one. A document that simply deleted the paragraph would
        // pass the test above and leave the P0 correction undocumented, which is the failure
        // this whole entry is about.
        foreach ([
            'write_date',
            'not in',
            'cursor_write_date',
        ] as $needle) {
            self::assertStringContainsString(
                $needle,
                $doc,
                self::DOC.' no longer names `'.$needle.'`, so it cannot be describing the resume '
                .'SyncRunner::after() sends.',
            );
        }

        self::assertMatchesRegularExpression(
            '/write_date.{0,80}walked by offset/su',
            $doc,
            self::DOC.' must still say that a model without write_date is walked by offset — '
            .'that path is live and it is the one a reader has to know about.',
        );
    }
}
