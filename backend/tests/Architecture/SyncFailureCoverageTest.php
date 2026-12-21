<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Sync\SyncFailure;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every failure the platform can record has words, in both languages, with something to do.
 *
 * `SyncFailure` is only worth having if it is exhaustive. A category it does not hold falls through
 * to `unknown`, which is honest but useless — and the whole reason this class exists is that the
 * owner's second Odoo account failed thirty datasets and the screen showed counts. One token
 * reaching a screen as "we cannot say" would put the defect back.
 *
 * So the tokens are read out of the source that produces them rather than listed here twice: the
 * `errorCode` every Odoo exception passes to its parent, and every category
 * `OdooErrorDiagnostics::classify()` can return. An exception added with a new code, or a new
 * category in the classifier, fails this test on the day it is written.
 */
final class SyncFailureCoverageTest extends TestCase
{
    #[Test]
    public function every_error_code_an_odoo_exception_carries_is_a_category(): void
    {
        $codes = [];

        foreach (glob(app_path('Domain/Odoo/Exceptions/*.php')) ?: [] as $file) {
            $source = (string) file_get_contents($file);

            // `parent::__construct($message, 'auth', ...)` and the named form both. The default on
            // `OdooException` itself is excluded: it is the fallback, not a code anything throws.
            if (preg_match_all("/parent::__construct\(\s*\\\$message,\s*'([a-z_]+)'/", $source, $matches) === 0) {
                continue;
            }

            foreach ($matches[1] as $code) {
                $codes[$code] = basename($file, '.php');
            }
        }

        self::assertGreaterThan(5, count($codes), 'the scan found almost no error codes, so it is not reading the exceptions');

        foreach ($codes as $code => $class) {
            self::assertTrue(
                SyncFailure::known($code),
                $class." throws the code '{$code}' and SyncFailure has no entry for it, so a reader "
                .'is told the cause has not been classified when it has a name.',
            );
        }
    }

    #[Test]
    public function every_category_the_classifier_returns_is_a_category_here_too(): void
    {
        $source = (string) file_get_contents(app_path('Domain/Odoo/Support/OdooErrorDiagnostics.php'));

        // `return ['company_scope', self::DETERMINISTIC];` — the classifier's own answers.
        preg_match_all("/return \[\s*'([a-z_]+)',\s*self::(?:DETERMINISTIC|TRANSIENT)/", $source, $matches);

        self::assertGreaterThan(5, count($matches[1]), 'the scan found almost no categories');

        foreach (array_unique($matches[1]) as $category) {
            self::assertTrue(
                SyncFailure::known($category),
                "OdooErrorDiagnostics can answer '{$category}' and SyncFailure has no entry for it.",
            );
        }
    }

    /**
     * The transport codes, which are the ones this work added and the ones most easily forgotten.
     *
     * `OdooTransportException` names them in a table keyed by cURL's error numbers rather than in a
     * `parent::__construct` call, so the scan above cannot see them.
     */
    #[Test]
    public function every_transport_cause_is_a_category(): void
    {
        $source = (string) file_get_contents(app_path('Domain/Odoo/Exceptions/OdooTransportException.php'));

        preg_match_all("/=> '([a-z_]+)'/", $source, $matches);

        self::assertGreaterThan(5, count($matches[1]), 'the scan found almost no transport causes');

        foreach (array_unique($matches[1]) as $category) {
            self::assertTrue(SyncFailure::known($category), "'{$category}' is a transport cause with no entry.");
        }
    }

    #[Test]
    public function both_language_files_name_every_category_and_neither_names_one_that_is_gone(): void
    {
        foreach (['en', 'ar'] as $language) {
            /** @var array<string, mixed> $file */
            $file = require base_path('lang/'.$language.'/odoo.php');
            $named = array_keys($file['failure'] ?? []);

            self::assertSame(
                array_keys(SyncFailure::CATEGORIES),
                $named,
                "lang/{$language}/odoo.php should name every failure category, in the same order, and "
                .'no others — a category with no sentence reaches a screen blank, and a sentence '
                .'with no category is a paragraph nobody will ever read.',
            );
        }
    }

    /**
     * A category that names a setup step names one the guided setup actually has.
     *
     * The step is what the clients turn into a button, so a key the guide does not hold is a button
     * that goes nowhere.
     */
    #[Test]
    public function a_category_that_names_a_setup_step_names_one_that_exists(): void
    {
        $steps = OdooSetupGuide::STEPS;
        $named = 0;

        foreach (SyncFailure::CATEGORIES as $category => [$recurrence, $step]) {
            self::assertContains($recurrence, [SyncFailure::PERMANENT, SyncFailure::TRANSIENT],
                $category.' is neither permanent nor transient');

            if ($step === null) {
                continue;
            }

            self::assertContains($step, $steps, $category.' points at a setup step that does not exist: '.$step);
            $named++;
        }

        self::assertGreaterThan(0, $named, 'no category points at a setup step, so that half is untested');
        self::assertSame(
            $named,
            count(SyncFailure::setupCategories()),
            'setupCategories() should be exactly the categories that name a step',
        );
    }
}
