<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Who may write `jurisdictions.coverage_status`, and the reason the answer has to be "almost nobody".
 *
 * `coverage_status` is the field a reader uses to decide whether to trust what the Legal Center says
 * about a country. "active" means somebody published a pack of rules for it; "unknown" means nobody
 * has. §6 is explicit that coverage is **derived from the packs that exist**, not an opinion typed
 * into a form — because a jurisdiction marked "active" with no rules behind it is a screen that
 * promises law it does not have, which is the fabrication §1 forbids wearing a status badge.
 *
 * So there are exactly two places in `app/` that assign it:
 *
 * - `JurisdictionRegistry::create()` writes `unknown` once, at creation.
 * - `CountryPackRegistry::refreshCoverage()` re-derives it from the packs, after every publication
 *   and withdrawal, and writes only when the derived value differs.
 *
 * ## Why a test and not a model guard
 *
 * `Jurisdiction` is `$guarded = ['id']`, so mass assignment *can* reach `coverage_status`: a single
 * `->update($request->validated())` anywhere would hand a client the field. Nothing in the model or
 * the schema stops it. The protection is entirely that only two statements in the codebase name the
 * column — which is a property of the tree, and a property of the tree is what a test can hold.
 *
 * `JurisdictionRegistry::problemsWith()` refuses it from a payload with `coverage_is_not_set_by_hand`,
 * and the controller validates it as presence-only so that refusal is what a client meets. Both are
 * on the list below, which is how this test knows they are still there.
 *
 * ## How the list is checked
 *
 * What this walks is every line under `app/`, comments stripped, that **assigns** the column —
 * `'coverage_status' =>`, the shape every write in this codebase is spelled in, whether through
 * `forceFill`, `update`, `create` or `insert`. Reading the property, naming it in an eager-load
 * select list or comparing against it cannot write it, and holding an allowlist of those would churn
 * on every column added to a `with()` while catching nothing.
 *
 * Each assignment must appear below with a kind, and the kind is verified by what the line assigns —
 * so "it's on the list" is never the whole argument:
 *
 * - **`derives`** — the one derivation. Must live in `CountryPackRegistry` and write through
 *   `forceFill`, i.e. a deliberate single-field write rather than a payload passed along.
 * - **`defaults`** — the creation default. The value must be the literal
 *   `Jurisdiction::COVERAGE_UNKNOWN`; a default of anything else would be a claim about a country
 *   nobody has researched.
 * - **`validates`** — a validation rule, not a write. Must be presence-only (`['sometimes']`), so
 *   the rule cannot quietly become the thing that lets a value through, and must be under `Http/`.
 * - **`echoes`** — a response or audit field. The value must itself be a read of `coverage_status`,
 *   which is what makes it a pass-through rather than an assignment of something new.
 *
 * So the line this test exists to catch — `'coverage_status' => $request->input('coverage_status')`,
 * or anything else that puts a caller's value in the field — is caught wherever it is written, and
 * fits none of the four kinds. The behaviour behind the derivation, and that a synthetic pack never
 * moves a real country, is held by `CountryPackRegistryTest`.
 */
final class CoverageIsDerivedTest extends TestCase
{
    /**
     * Every line under `app/` that assigns `coverage_status`.
     *
     * Keyed by `relative/path.php::<the line, trimmed>`. The line text is part of the key on
     * purpose: editing one of these statements fails the test too, not only adding a new one.
     *
     * `times` is how often the line occurs, so removing one of two identical guards is visible
     * here too rather than hiding behind the other.
     *
     * @var array<string, array{kind: string, times: int, why: string}>
     */
    private const ACCOUNTED_FOR = [
        'Domain/Legal/Expansion/ComparisonMatrix.php::'
            ."'coverage_status' => (string) \$j->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'The expansion comparison carries each jurisdiction\'s coverage beside its '
                    .'column, because R19.6 bars a jurisdiction whose coverage is not verified, '
                    .'reviewed or active from contributing to any cell — and a column that is empty '
                    .'for that reason must be distinguishable, on the screen, from a column that is '
                    .'empty because the place asks for nothing. The word is read straight from the '
                    .'view the migration declares, which selects the three statuses that may '
                    .'contribute, so the engine neither restates the list nor writes the column.',
            ],
        'Domain/Legal/ControlTower.php::'
            ."'coverage_status' => (string) \$place->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'The Control Tower names each jurisdiction in scope that has no published '
                    .'pack, and carries the word beside it. §4 forbids presenting an unresearched '
                    .'country as compliant, so the gap has to be legible rather than merely counted: '
                    .'a reader seeing `unknown` next to a country knows the score excluded it and '
                    .'knows which country to commission a pack for. Read straight from the column '
                    .'after the registry derived it; the Tower writes nothing anywhere.',
            ],
        'Domain/Legal/Status/UncoveredRegister.php::'
            ."'coverage_status' => (string) \$place->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'The register of what no approved rule covers names each place an entity '
                    .'answers to, with the word the packs earned it beside the subjects that are '
                    .'missing. Read from the column and written nowhere.',
            ],
        'Domain/Legal/CountryPackRegistry.php::'
            ."\$jurisdiction->forceFill(['coverage_status' => \$derived])->save();" => [
                'kind' => 'derives',
                'times' => 1,
                'why' => 'The derivation. `coverageFor()` takes the highest coverage rank across the '
                    .'jurisdiction\'s real packs, so the field is a reading of the packs rather than '
                    .'an assertion beside them. It is guarded by a difference check one line up, so '
                    .'republishing the same pack does not touch `updated_at` and does not look, to '
                    .'anybody reading the audit trail, like coverage moved when it did not.',
            ],
        'Domain/Legal/JurisdictionRegistry.php::'
            ."'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN," => [
                'kind' => 'defaults',
                'times' => 1,
                'why' => 'A jurisdiction is born with no packs, so the only honest starting value is '
                    .'`unknown`. It is written here rather than defaulted in the schema so that the '
                    .'creation path states it: a reader of this method sees what a new country '
                    .'claims about itself, which is nothing.',
            ],
        'Http/Controllers/Api/V1/Legal/JurisdictionController.php::'
            ."'coverage_status' => ['sometimes']," => [
                'kind' => 'validates',
                'times' => 2,
                'why' => 'Declared so the field is *recognised* and reaches the registry\'s refusal '
                    .'with a problem key, instead of being dropped by `validated()` and the request '
                    .'quietly succeeding while ignoring half of what was sent. Presence-only by '
                    .'design: there is no rule here that could ever let a value through.',
            ],
        'Http/Controllers/Api/V1/Legal/CountryPackController.php::'
            ."'coverage_status' => \$published->pack?->jurisdiction?->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'Recorded in the audit entry for a publication, because what coverage became '
                    .'is the consequence of the act being logged. Read after the derivation ran, so '
                    .'the trail says what the field holds rather than what the publisher hoped.',
            ],
        'Http/Controllers/Api/V1/Legal/CountryPackController.php::'
            ."'coverage_status' => \$withdrawn->pack?->jurisdiction?->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'The same for a withdrawal, and the more important of the two: a withdrawal '
                    .'is how coverage goes *down*, and a reader who notices a country drop to unknown '
                    .'needs the entry that says which withdrawal did it.',
            ],
        'Http/Controllers/Api/V1/Legal/CountryPackController.php::'
            ."'coverage_status' => \$row->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'The coverage view\'s header. Beside it sits every known topic, including '
                    .'the ones with no pack, so a reader can see what the single word is a summary '
                    .'of rather than take it on faith.',
            ],
        'Http/Controllers/Api/V1/Legal/CountryPackController.php::'
            ."'coverage_status' => \$pack->jurisdiction->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'Carried on every pack response, so a client never has to decide for itself '
                    .'whether a pack it is holding means the country is covered.',
            ],
        'Http/Controllers/Api/V1/Legal/JurisdictionController.php::'
            ."'coverage_status' => \$jurisdiction->coverage_status," => [
                'kind' => 'echoes',
                'times' => 1,
                'why' => 'The response field. A client needs to know whether to trust the Center for '
                    .'this country, which is the whole purpose of the field; it is handed back '
                    .'exactly as stored.',
            ],
    ];

    /** The kinds that assign the column. There must be one of each, and no third writer. */
    private const WRITING_KINDS = ['derives', 'defaults'];

    #[Test]
    public function every_mention_of_the_column_is_accounted_for(): void
    {
        $found = $this->mentions();

        foreach (array_keys($found) as $site) {
            self::assertArrayHasKey(
                $site,
                self::ACCOUNTED_FOR,
                'A new statement names `jurisdictions.coverage_status`: '.$site."\n"
                .'Coverage is derived from the packs (§6), so a statement that assigns it needs '
                .'not to exist: route the change through CountryPackRegistry::refreshCoverage(). If '
                .'this hands back a value it read from the same column, declare it `echoes` in '
                .self::class.'::ACCOUNTED_FOR with a reason.',
            );
        }

        foreach (self::ACCOUNTED_FOR as $site => $entry) {
            self::assertArrayHasKey(
                $site,
                $found,
                'A declared site is gone or its line changed: '.$site."\n"
                .'If it was deliberate, update the list. If a guard was removed, put it back.',
            );

            self::assertSame(
                $entry['times'],
                $found[$site] ?? 0,
                $site.' occurs a different number of times than declared. Two identical guards in '
                .'two methods are two guards: losing one leaves the other passing this test on its '
                .'own, which is why the count is here.',
            );
        }
    }

    #[Test]
    public function the_column_has_exactly_one_derivation_and_one_default(): void
    {
        // The headline. Two writers, named, and the test fails the moment there is a third — which
        // matters more than usual here because `Jurisdiction` is `$guarded = ['id']`, so nothing
        // below this line stops a third writer from working.
        $writers = array_filter(
            self::ACCOUNTED_FOR,
            static fn (array $entry): bool => in_array($entry['kind'], self::WRITING_KINDS, true),
        );

        self::assertCount(2, $writers, 'Exactly two statements may assign coverage_status.');

        self::assertSame(
            ['defaults', 'derives'],
            $this->sorted(array_column($writers, 'kind')),
            'One creation default and one derivation.',
        );

        $byKind = [];

        foreach ($writers as $site => $entry) {
            $byKind[$entry['kind']] = $site;
        }

        self::assertStringStartsWith(
            'Domain/Legal/CountryPackRegistry.php::',
            $byKind['derives'],
            'The derivation belongs to the class that reads the packs.',
        );
        self::assertStringContainsString('forceFill', $byKind['derives'], 'A single-field write, not a payload.');
        self::assertStringContainsString(
            'Jurisdiction::COVERAGE_UNKNOWN',
            $byKind['defaults'],
            'A new jurisdiction claims nothing about itself.',
        );
    }

    #[Test]
    public function the_derivation_writes_only_when_the_value_changed(): void
    {
        // Not an allowlist row, because it is a claim about what surrounds the write. Without the
        // difference check every publication would rewrite the row and bump `updated_at`, so the
        // audit trail would show coverage moving on days it did not — and a reader comparing two
        // reports would go looking for a change that never happened.
        $source = (string) file_get_contents(app_path('Domain/Legal/CountryPackRegistry.php'));

        self::assertStringContainsString(
            "if (\$derived !== \$jurisdiction->coverage_status) {\n"
            ."            \$jurisdiction->forceFill(['coverage_status' => \$derived])->save();",
            $source,
            'The derivation must stay guarded by a comparison against the stored value.',
        );
    }

    #[Test]
    public function every_kind_is_one_this_test_can_verify(): void
    {
        $checks = [
            'derives' => static fn (string $site): bool => str_contains($site, 'forceFill'),
            'defaults' => static fn (string $site): bool => str_contains($site, 'COVERAGE_UNKNOWN'),
            'validates' => static fn (string $site): bool => str_contains($site, "['sometimes']")
                && str_starts_with($site, 'Http/'),
            // A pass-through: what it assigns is itself a read of the same column.
            'echoes' => static fn (string $site): bool => str_contains($site, '->coverage_status,'),
        ];

        foreach (self::ACCOUNTED_FOR as $site => $entry) {
            self::assertArrayHasKey(
                $entry['kind'],
                $checks,
                $site.' declares an unknown kind. Add it here with something a machine can check, '
                .'or the list stops describing the tree and starts excusing it.',
            );

            self::assertTrue(
                $checks[$entry['kind']]($site),
                $site.' is declared `'.$entry['kind'].'` but does not look like one.',
            );

            self::assertGreaterThan(
                80,
                strlen($entry['why']),
                $site.' needs a reason the next reader can use, not a label.',
            );
        }
    }

    #[Test]
    public function the_model_offers_no_other_way_in(): void
    {
        // Were the field ever added to a `$fillable`, a `$casts` mutator or an accessor that writes,
        // the statement count above would stop being the whole story.
        $model = (string) file_get_contents(app_path('Models/Jurisdiction.php'));

        self::assertStringNotContainsString(
            '$fillable',
            $model,
            'Jurisdiction guards by exception. An allowlist here would need this test rewritten.',
        );
        self::assertStringNotContainsString(
            'function setCoverageStatusAttribute',
            $model,
            'A mutator would be a writer this test cannot see.',
        );
        self::assertStringNotContainsString(
            'function coverageStatus',
            $model,
            'An attribute cast would be a writer this test cannot see.',
        );
    }

    /**
     * Every line under `app/` naming the column, comments stripped, keyed as the list above.
     *
     * @return array<string, int>
     */
    private function mentions(): array
    {
        $found = [];

        /** @var iterable<SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace(app_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

            foreach ($this->codeLines((string) file_get_contents($file->getPathname())) as $line) {
                // The assignment shape, which is how every write in this codebase is spelled.
                // A read, an eager-load select list or a comparison cannot write the column.
                if (! str_contains($line, "'coverage_status' =>")) {
                    continue;
                }

                $site = str_replace(DIRECTORY_SEPARATOR, '/', $relative).'::'.$line;
                $found[$site] = ($found[$site] ?? 0) + 1;
            }
        }

        return $found;
    }

    /**
     * The file's lines with every comment blanked out.
     *
     * A docblock explaining why coverage is derived is not a statement that writes it, and a test
     * that cannot tell the difference would be answered by deleting the prose — the opposite of what
     * this file is for. `token_get_all()` draws the line where PHP draws it.
     *
     * @return list<string>
     */
    private function codeLines(string $source): array
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                $code .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                    // Keep the newlines, so a comment never joins the lines around it.
                    ? str_repeat("\n", substr_count($token[1], "\n"))
                    : $token[1];

                continue;
            }

            $code .= $token;
        }

        return array_map(trim(...), explode("\n", $code));
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
