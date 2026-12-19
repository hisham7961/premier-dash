<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A tax setting the owner can edit has to be read by something.
 *
 * Six of the controls on the tax settings screen were stored, validated, echoed back and
 * labelled as behaviour, and read by nothing: `presentation`, `prices_include_tax`,
 * `show_tax_columns`, `reports_visible`, `enabled_categories` and the tax setting's own
 * `reporting_currency`. Each returned exactly three kinds of hit — the cast and its default in
 * `CompanyTaxSetting`, the echo in `TaxController::settings()`, and the validation rule in
 * `updateSettings()` — and the platform's own documentation agreed with the lie, `docs/v2/TAX.md`
 * stating that `show_tax_columns` and `reports_visible` decide "whether tax is shown at all for
 * this company".
 *
 * The owner decided it on 2026-12-19: implement `reports_visible` and `enabled_categories`, and
 * remove the other four from the screen and the validator. This test is the part that lasts. A
 * seventh control added without a reader fails here rather than in a review two years later.
 *
 * **What counts as a consumer.** A file under `app/` that names `CompanyTaxSetting` — the only
 * way to come by one — and reads the attribute off it. The three places that merely carry the
 * value do not count, which is the whole point: storing it, echoing it and mapping it are what
 * a write-only setting already does.
 */
final class TaxSettingFieldsAreReadTest extends TestCase
{
    private const CONTROLLER = 'app/Http/Controllers/Api/V1/TaxController.php';

    /**
     * Carrying a value is not reading it.
     *
     * `CompanyTaxSetting` casts and defaults it, `TaxController` validates and echoes it, and a
     * mapper would write it from Odoo. A setting whose only readers are these is write-only by
     * definition.
     */
    private const CARRIERS = [
        'app/Models/CompanyTaxSetting.php',
        'app/Http/Controllers/Api/V1/TaxController.php',
        'app/Domain/Sync/Mappers/',
    ];

    /**
     * The one validated field that is prose rather than a control, and so is exempt.
     *
     * `note` is the owner's own sentence about a company, shown back to them verbatim. Being
     * displayed IS what it does — it promises no behaviour, so nothing can fail to honour it.
     * Every other key in the validator claims to change what the platform does, and that claim
     * is what this test checks.
     */
    private const PROSE = ['note'];

    #[Test]
    public function every_editable_tax_setting_has_a_consumer(): void
    {
        $fields = $this->validatedFields();

        self::assertNotSame([], $fields, 'No validated fields found — has updateSettings() moved?');

        $withoutAReader = [];

        foreach ($fields as $field) {
            if (in_array($field, self::PROSE, true)) {
                continue;
            }

            if ($this->readersOf($field) === []) {
                $withoutAReader[] = $field;
            }
        }

        self::assertSame(
            [],
            $withoutAReader,
            'These tax settings are validated, stored and echoed, and read by nothing: '
            .implode(', ', $withoutAReader)
            .'. Either give the field a reader or take the control off the screen and out of the '
            .'validator — a setting the owner can change that changes nothing is a screen that lies.',
        );
    }

    /**
     * The two the owner decided to implement are named here as well as counted above.
     *
     * The list above would also be satisfied by removing them, which is not what was decided.
     */
    #[Test]
    public function the_two_settings_the_owner_kept_are_read_outside_the_controller(): void
    {
        foreach (['reports_visible', 'enabled_categories'] as $field) {
            self::assertNotSame(
                [],
                $this->readersOf($field),
                "{$field} was kept on the screen on the owner's decision of 2026-12-19 and has to be read.",
            );
        }
    }

    /** The four that were removed are gone from the validator, not merely hidden on the screen. */
    #[Test]
    public function the_four_settings_the_owner_removed_are_no_longer_accepted(): void
    {
        $fields = $this->validatedFields();

        foreach (['presentation', 'prices_include_tax', 'show_tax_columns', 'reporting_currency'] as $field) {
            self::assertNotContains(
                $field,
                $fields,
                "{$field} was removed from the tax screen on the owner's decision of 2026-12-19; "
                .'the endpoint must not still accept it. The column stays in the database — the '
                .'owner may have filled it in — but nothing reads or writes it.',
            );
        }
    }

    /**
     * The top-level keys `updateSettings()` validates.
     *
     * Read out of the source rather than by calling the endpoint, because the question is what
     * the validator accepts, and a field accepted but never submitted is exactly the shape of
     * the defect.
     *
     * @return list<string>
     */
    private function validatedFields(): array
    {
        $source = (string) file_get_contents(base_path(self::CONTROLLER));

        $at = strpos($source, 'public function updateSettings');
        self::assertNotFalse($at, 'updateSettings() is not in '.self::CONTROLLER);

        $validate = strpos($source, '$request->validate([', $at);
        self::assertNotFalse($validate, 'updateSettings() no longer validates inline.');

        $end = strpos($source, '        ]);', $validate);
        self::assertNotFalse($end, 'Could not find the end of the validation array.');

        $block = substr($source, $validate, $end - $validate);

        preg_match_all("/^\s*'([a-z_]+)' => \[/m", $block, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Files that read this attribute off a company tax setting.
     *
     * @return list<string>
     */
    private function readersOf(string $field): array
    {
        $readers = [];

        foreach ($this->phpFiles(base_path('app')) as $path) {
            $relative = str_replace(base_path().'/', '', $path);

            foreach (self::CARRIERS as $carrier) {
                if (str_starts_with($relative, $carrier)) {
                    continue 2;
                }
            }

            $source = (string) file_get_contents($path);

            // The class has to be named: `CompanyTaxSetting::forCompany()` is the only way to
            // come by one, so a file that never mentions it is not reading this setting off one.
            if (! str_contains($source, 'CompanyTaxSetting')) {
                continue;
            }

            if (preg_match('/->'.preg_quote($field, '/').'\b/', $source) === 1) {
                $readers[] = $relative;
            }
        }

        return $readers;
    }

    /** @return list<string> */
    private function phpFiles(string $directory): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
