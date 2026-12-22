<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Money\Money;
use App\Domain\Support\ArtifactClass;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\TestCase;

/**
 * A filing draft refuses rather than reporting a zero — V4 §13 R13.15, R13.26, R13.27.
 *
 * A filing is a statement to a government. The difference between "we owe nothing" and "we do not
 * know what we owe" is the difference between a return and a false return, and a spreadsheet cell
 * cannot hold that difference: an empty cell reads as nought to every person who has ever opened
 * one, and a nought reads as a figure somebody computed.
 *
 * So the central test here is {@see self::an_unavailable_figure_blocks_the_export()}, and it is
 * asserted twice over: once on a hand-built position, where each state can be placed exactly, and
 * once end to end through the real {@see TaxPosition} with no approved rate in force — the ordinary
 * production case, since a jurisdiction whose rates nobody has recorded yet is the state this
 * platform starts in for every new country.
 *
 * The second property is provenance. A draft that does not name the rule versions and the period it
 * was computed from cannot be checked by anybody later, including by the person who filed it, which
 * is what §33 means by reproducible.
 */
final class FilingDraftTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private int $companyId;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ── The refusal ───────────────────────────────────────────────────────────────────

    /**
     * The mandated one: one unavailable figure the statement needs, and nothing may be written.
     *
     * Every other figure is present and correct. The one that is missing is the modelled tax, which
     * is the state of every entity in a jurisdiction whose rates nobody has recorded — so this is not
     * an exotic input, it is the common one. The assertions check all three things that have to be
     * true at once: the draft says no, it names what is missing in both languages, and the writer
     * payload does not exist, because a file that exists is a file somebody will send.
     */
    #[Test]
    public function an_unavailable_figure_blocks_the_export(): void
    {
        $draft = (new FilingDraft)->from($this->position([
            'tax_estimated' => Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE),
            'estimate_difference' => Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE),
        ]));

        self::assertFalse($draft['may_be_exported']);

        $refused = array_column($draft['refused_because'], 'reason', 'line');

        self::assertSame([
            'output_tax_modelled' => Unavailable::NO_RATE_RULE_IN_FORCE,
            'modelled_less_recorded' => Unavailable::NO_RATE_RULE_IN_FORCE,
        ], $refused);

        // Named in both languages, because the owner reads one of them and a blank reason is a
        // refusal with nothing saying why.
        foreach ($draft['refused_because'] as $refusal) {
            self::assertNotSame('', trim((string) $refusal['detail']), $refusal['line']);
            self::assertNotSame('', trim((string) $refusal['detail_ar']), $refusal['line']);
            self::assertNotSame('', trim((string) $refusal['label_ar']), $refusal['line']);
        }

        // And nothing to write. This is the assertion the requirement turns on.
        self::assertNull((new FilingDraft)->writerPayload($draft));
        self::assertNull((new FilingDraft)->writerPayload($draft, 'ar'));
    }

    /**
     * The same refusal, reached through the real engine on real mirror rows.
     *
     * The hand-built case above proves the rule; this proves the wiring — that `TaxPosition` really
     * does return an unavailable modelled figure where no approved rate is in force, and that the
     * draft really is refused on it. A test that only ever saw a hand-made `Metric` would keep
     * passing if the two classes stopped agreeing about the key.
     */
    #[Test]
    public function with_no_approved_rate_in_force_the_real_position_cannot_be_filed(): void
    {
        $entity = $this->entity();
        $this->link($entity);
        $this->sale(base: '1000.000', tax: '50.000');

        $position = (new TaxPosition)->for($entity, self::FROM, self::TO, new TaxDisclosure(true, true));

        // The recorded side is whole: the refusal is not a lack of data, it is a lack of a rule.
        self::assertSame(Metric::OK, $position['figures']['tax_collected']->state);
        self::assertSame(Metric::UNAVAILABLE, $position['figures']['tax_estimated']->state);

        $draft = (new FilingDraft)->from($position);

        self::assertFalse($draft['may_be_exported']);
        self::assertContains('output_tax_modelled', array_column($draft['refused_because'], 'line'));
        self::assertNull((new FilingDraft)->writerPayload($draft));

        /*
         * And the recorded lines still carry their real amounts in the refused draft. The refusal is
         * about what may be *filed*, not about hiding what is known — a screen still has to show the
         * owner what was recorded, so they can see what the filing is waiting on.
         */
        $lines = array_column($draft['lines'], null, 'key');
        self::assertSame('50.000', $lines['output_tax_recorded']['amount']);
        self::assertNull($lines['output_tax_modelled']['amount']);
    }

    /**
     * A band is not a figure, and neither of its bounds is the figure.
     *
     * `Metric::isAvailable()` is false for a range, and the draft leans on that deliberately. The
     * failure this guards against is a renderer helpfully printing a midpoint, which would be a
     * number nobody computed appearing on a government form.
     */
    #[Test]
    public function a_range_blocks_the_export_as_firmly_as_an_absence(): void
    {
        $draft = (new FilingDraft)->from($this->position([
            'tax_estimated' => Metric::range(
                Money::of('40.000', 'KWD'),
                Money::of('60.000', 'KWD'),
                'Two approved rates could apply and nothing decides between them.',
            ),
        ]));

        self::assertFalse($draft['may_be_exported']);
        self::assertNull((new FilingDraft)->writerPayload($draft));

        $refusal = array_column($draft['refused_because'], null, 'line')['output_tax_modelled'];

        self::assertStringContainsString('range', $refusal['detail']);
        self::assertStringContainsString('neither of its bounds', $refusal['detail']);
        self::assertNotSame('', trim((string) $refusal['detail_ar']));

        // The line itself carries no amount — not the low bound, not the midpoint, nothing.
        $line = array_column($draft['lines'], null, 'key')['output_tax_modelled'];
        self::assertNull($line['amount']);
        self::assertSame(Metric::RANGE, $line['state']);
    }

    /**
     * A figure the position did not return at all is a refusal, not a skipped line.
     *
     * This is the shape a renamed key takes. Dropping the line would make the filing shorter and
     * silently wrong; refusing it makes the rename a visible failure the first time anybody tries to
     * export.
     */
    #[Test]
    public function a_figure_the_position_never_returned_is_refused_rather_than_omitted(): void
    {
        $position = $this->position();
        unset($position['figures']['tax_net']);

        $draft = (new FilingDraft)->from($position);

        self::assertFalse($draft['may_be_exported']);
        self::assertContains('net_tax_recorded', array_column($draft['refused_because'], 'line'));
    }

    /**
     * Withheld is not the same as absent, and both block the filing.
     *
     * `TaxDisclosure` answers an unavailable metric where the reader lacks the grant. A draft built
     * from a withheld position must not be exportable, or the export becomes the way around the
     * permission.
     */
    #[Test]
    public function a_reader_who_may_not_see_the_recorded_figures_cannot_export_them_either(): void
    {
        $entity = $this->entity();
        $this->link($entity);
        $this->sale(base: '1000.000', tax: '50.000');
        $this->rateRule('5');

        $withheld = (new TaxPosition)->for($entity, self::FROM, self::TO, new TaxDisclosure(recorded: false, modelled: true));

        $draft = (new FilingDraft)->from($withheld);

        self::assertFalse($draft['may_be_exported']);
        self::assertNull((new FilingDraft)->writerPayload($draft));
        self::assertContains('output_tax_recorded', array_column($draft['refused_because'], 'line'));
    }

    // ── What an exportable draft carries ──────────────────────────────────────────────

    #[Test]
    public function a_complete_position_exports_and_names_the_rule_version_and_the_period(): void
    {
        $entity = $this->entity();
        $this->link($entity);
        $this->sale(base: '1000.000', tax: '50.000');
        $version = $this->rateRule('5');

        $position = (new TaxPosition)->for($entity, self::FROM, self::TO, new TaxDisclosure(true, true));
        $draft = (new FilingDraft)->from($position);

        self::assertSame([], $draft['refused_because']);
        self::assertTrue($draft['may_be_exported']);

        $provenance = $draft['provenance'];

        // The period it was computed from.
        self::assertSame(self::FROM, $provenance['period_from']);
        self::assertSame(self::TO, $provenance['period_to']);

        // And the rule version, by id, so the figure can be recomputed years later.
        self::assertSame(
            [[
                'rule_key' => 'vat.standard',
                'title' => (string) $version->rule?->title,
                'title_ar' => (string) $version->rule?->title_ar,
                'rule_version_id' => (int) $version->id,
                'pack_version' => '2026.01',
                'rate' => '5',
                'from' => self::FROM,
                'to' => self::TO,
            ]],
            $provenance['rules_in_force'],
        );

        // The legal person that files, not the ERP's unit.
        self::assertSame((int) $entity->id, $provenance['entity_id']);
        self::assertSame('Filing Draft Fixture FZ-LLC', $provenance['entity']);
        self::assertSame('AE', $provenance['entity_country']);
    }

    /**
     * The publication behind the rate is named, on the artefact and in the file.
     *
     * Rules move between versions of a pack, so a rate with only a rule id behind it cannot be taken
     * back to the text a reviewer approved.
     */
    #[Test]
    public function the_pack_version_behind_the_rate_is_named(): void
    {
        $entity = $this->entity();
        $this->link($entity);
        $this->sale(base: '1000.000', tax: '50.000');
        $version = $this->rateRule('5');

        $draft = (new FilingDraft)->from(
            (new TaxPosition)->for($entity, self::FROM, self::TO, new TaxDisclosure(true, true)),
        );

        self::assertSame('AE.vat 2026.01', $draft['provenance']['rule_pack_version']);
        self::assertSame(
            [[(int) $version->country_pack_version_id, [(int) $version->id]]],
            array_map(
                static fn (array $pack): array => [$pack['version_id'], $pack['rule_version_ids']],
                $draft['provenance']['rule_packs'],
            ),
        );

        foreach (['en' => 'version 2026.01', 'ar' => 'النسخة 2026.01'] as $locale => $expected) {
            $payload = (new FilingDraft)->writerPayload($draft, $locale);
            self::assertNotNull($payload);
            self::assertStringContainsString($expected, implode("\n", $payload['meta']['notes']));
        }
    }

    /** A statement that used no rate names no pack, and no statement claims a reporting taxonomy. */
    #[Test]
    public function a_version_that_was_not_used_is_stated_as_absent(): void
    {
        $position = $this->position();
        $position['basis']['rates_in_force'] = [];

        $provenance = (new FilingDraft)->from($position)['provenance'];

        self::assertNull($provenance['rule_pack_version']);
        self::assertSame([], $provenance['rule_packs']);
        self::assertNull($provenance['taxonomy_version']);
        self::assertStringContainsString('No published rule pack was used', $provenance['version_note']);
        self::assertStringContainsString('not mapped to an official reporting taxonomy', $provenance['taxonomy_note']);
        self::assertNotSame('', trim((string) $provenance['taxonomy_note_ar']));
        self::assertNotSame('', trim((string) $provenance['version_note_ar']));
    }

    #[Test]
    public function the_writer_payload_is_exactly_the_shape_the_single_writer_consumes(): void
    {
        $draft = (new FilingDraft)->from($this->position());
        $payload = (new FilingDraft)->writerPayload($draft);

        self::assertNotNull($payload);
        self::assertSame(['title', 'headers', 'rows', 'meta'], array_keys($payload));
        self::assertCount(4, $payload['headers']);

        foreach ($payload['rows'] as $row) {
            self::assertCount(4, $row);

            foreach ($row as $cell) {
                // Strings, not floats: a three-decimal dinar does not survive an IEEE double, which
                // is why `ReportWriter` takes text.
                self::assertIsString($cell);
            }
        }

        // `ReportMeta`'s keys, so the writer's provenance block prints without a special case.
        foreach (['period', 'companies', 'currency', 'generated', 'synced', 'notes'] as $key) {
            self::assertArrayHasKey($key, $payload['meta']);
        }

        self::assertIsArray($payload['meta']['notes']);
        self::assertNotSame([], $payload['meta']['notes']);
    }

    /**
     * An informative line that is unavailable reaches the file as its reason, never as a blank.
     *
     * The three non-required lines exist to tell a reader what the statement rests on. One of them
     * being unknown must not empty a cell: a reader opening the file months later reads an empty
     * amount column as nought.
     */
    #[Test]
    public function an_unavailable_informative_line_prints_its_reason_rather_than_an_empty_cell(): void
    {
        $draft = (new FilingDraft)->from($this->position([
            'sales_base' => Metric::unavailable(Unavailable::BEFORE_COVERAGE),
        ]));

        self::assertTrue($draft['may_be_exported'], 'an informative line should not block the filing');

        $payload = (new FilingDraft)->writerPayload($draft);
        self::assertNotNull($payload);

        $row = array_values(array_filter(
            $payload['rows'],
            static fn (array $row): bool => $row[0] === 'Sales in the period',
        ))[0];

        self::assertNotSame('', trim($row[2]));
        self::assertSame('Unavailable', $row[1]);
        self::assertStringNotContainsString('0.000', $row[2]);

        // The state is a word in the language of the file, not the name the program knows it by.
        $arabic = (new FilingDraft)->writerPayload($draft, 'ar');
        self::assertNotNull($arabic);
        self::assertContains('غير متاح', array_column($arabic['rows'], 1));
        self::assertNotContains(Metric::OK, array_column($arabic['rows'], 1));
    }

    /**
     * M4's separation, carried onto the artefact: recorded and modelled are two lines and the
     * difference is a third. Nothing here adds one into the other.
     */
    #[Test]
    public function recorded_and_modelled_stay_two_lines_with_the_difference_as_a_third(): void
    {
        $draft = (new FilingDraft)->from($this->position());

        $lines = array_column($draft['lines'], null, 'key');

        self::assertSame('50.000', $lines['output_tax_recorded']['amount']);
        self::assertSame('55.000', $lines['output_tax_modelled']['amount']);
        self::assertSame('5.000', $lines['modelled_less_recorded']['amount']);

        // The recorded line is `ok` and the modelled line is `estimated`, on the artefact as on the
        // screen: a filing that printed this platform's arithmetic as a record would be the single
        // most dangerous thing in the product.
        self::assertSame(Metric::OK, $lines['output_tax_recorded']['state']);
        self::assertSame(Metric::ESTIMATED, $lines['output_tax_modelled']['state']);
    }

    /** R13.26 and §35: a local draft is never anything but a draft. */
    #[Test]
    public function every_draft_is_a_draft_and_says_so_in_both_languages(): void
    {
        $draft = (new FilingDraft)->from($this->position());

        self::assertSame(ArtifactClass::DRAFT, $draft['artifact_class']);
        self::assertFalse(ArtifactClass::needsRecordedAcceptance(ArtifactClass::DRAFT));

        foreach (['en', 'ar'] as $language) {
            self::assertNotSame('', trim((string) $draft['artifact_class_note'][$language]));
            self::assertNotSame('', trim((string) $draft['disclaimer'][$language]));
        }

        // The disclaimer travels into the file, not only onto the screen, because the file is what
        // gets attached to an email six months later with no screen in sight.
        $payload = (new FilingDraft)->writerPayload($draft);
        self::assertNotNull($payload);
        self::assertContains($draft['disclaimer']['en'], $payload['meta']['notes']);
        self::assertContains($draft['artifact_class_note']['en'], $payload['meta']['notes']);

        $arabic = (new FilingDraft)->writerPayload($draft, 'ar');
        self::assertNotNull($arabic);
        self::assertContains($draft['disclaimer']['ar'], $arabic['meta']['notes']);
    }

    /** Where no rule is in force the notes say so, rather than printing an empty rule list. */
    #[Test]
    public function a_draft_with_no_rule_in_force_says_so_in_its_notes(): void
    {
        $position = $this->position();
        $position['basis']['rates_in_force'] = [];

        $payload = (new FilingDraft)->writerPayload((new FilingDraft)->from($position));

        self::assertNotNull($payload);
        self::assertContains('No approved rule version is in force for this period.', $payload['meta']['notes']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /**
     * A complete, exportable tax position, with named figures overridden.
     *
     * Hand-built rather than computed, so each availability state can be placed exactly — the point
     * of these tests is what the draft does with a state, not how the state was arrived at. The real
     * engine is exercised by the two tests that call {@see TaxPosition} directly.
     *
     * @param  array<string, Metric>  $overrides
     * @return array<string, mixed>
     */
    private function position(array $overrides = []): array
    {
        $figures = [
            'tax_collected' => Metric::ok(Money::of('50.000', 'KWD')),
            'tax_paid' => Metric::ok(Money::of('20.000', 'KWD')),
            'tax_net' => Metric::ok(Money::of('30.000', 'KWD')),
            'taxable_base' => Metric::ok(Money::of('1000.000', 'KWD')),
            'sales_base' => Metric::ok(Money::of('1100.000', 'KWD')),
            'base_at_a_decided_rate' => Metric::ok(Money::of('1100.000', 'KWD')),
            'base_relieved' => Metric::ok(Money::of('0.000', 'KWD')),
            'base_without_a_decided_rate' => Metric::ok(Money::of('0.000', 'KWD')),
            'tax_estimated' => Metric::estimated(Money::of('55.000', 'KWD'), 'One approved rate of 5%.'),
            'estimate_difference' => Metric::estimated(Money::of('5.000', 'KWD'), 'Modelled less recorded.'),
        ];

        return [
            'entity' => ['id' => 7, 'name' => 'Filing Draft Fixture FZ-LLC', 'country_code' => 'AE'],
            'period' => ['from' => self::FROM, 'to' => self::TO],
            'currency' => 'KWD',
            'figures' => [...$figures, ...$overrides],
            'basis' => [
                'companies_counted' => 1,
                'companies_excluded_unverified' => 0,
                'rates_in_force' => [
                    [
                        'rule_key' => 'vat.standard',
                        'title' => 'Standard rate',
                        'title_ar' => 'النسبة الأساسية',
                        'rule_version_id' => 41,
                        'pack_version' => '2026.01',
                        'rate' => '5',
                        'from' => self::FROM,
                        'to' => self::TO,
                    ],
                ],
            ],
        ];
    }

    private function entity(): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Filing Draft Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        return $entity;
    }

    private function link(LegalEntity $entity): void
    {
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'),
            'link_state' => 'verified',
            'verified_by' => $this->userWithEverything()->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function sale(string $base, string $tax): void
    {
        $this->aSale(
            connectionId: (int) DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'),
            companyId: $this->companyId,
            moveType: 'out_invoice',
            base: $base,
            tax: $tax,
        );
    }

    private function rateRule(string $rate): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent'],
            key: 'vat.standard',
            packCode: 'AE.vat',
            effectiveFrom: self::FROM,
        );
    }
}
