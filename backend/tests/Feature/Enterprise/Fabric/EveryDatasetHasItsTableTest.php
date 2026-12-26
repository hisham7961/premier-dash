<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Broken;
use App\Domain\Fabric\Intake\Persons;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** What a source can tell, the tables it is kept in, the models it is read by and the words it is named with are one thing. */
final class EveryDatasetHasItsTableTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    private const COMMON = ['id' => 'int8', 'legal_entity_id' => 'int8', 'connect_source_id' => 'int8', 'key' => 'varchar(191)', 'revision' => 'int4', 'fabric_record_id' => 'int8', 'seen_at' => 'timestamptz', 'taken_at' => 'timestamptz', 'gone_at' => 'timestamptz', 'on_day' => 'date'];

    private const PART = ['id' => 'int8', 'legal_entity_id' => 'int8', 'connect_source_id' => 'int8', 'parent_id' => 'int8', 'key' => 'varchar(191)'];

    private const TYPES = [
        'text' => 'varchar(500)', 'code' => 'varchar(120)', 'key' => 'varchar(191)', 'country' => 'bpchar(2)', 'currency' => 'bpchar(3)', 'money' => 'numeric(20,6)', 'rate' => 'numeric(24,12)', 'quantity' => 'numeric(18,4)',
        'decimal' => 'numeric(24,8)', 'integer' => 'int8', 'flag' => 'bool', 'moment' => 'timestamptz', 'day' => 'date', 'one_of' => 'varchar(24)', 'person' => 'varchar(72)', 'private' => 'text', 'list' => 'jsonb', 'map' => 'jsonb',
    ];

    #[Test]
    public function every_field_is_a_column_of_its_kind_and_every_column_a_field(): void
    {
        $tables = [];

        foreach ($this->sets() as [$set, $isPart]) {
            $asked = ($isPart ? self::PART : self::COMMON) + array_map(static fn ($field): string => self::TYPES[$field->type], $set->fields);
            $needed = [...array_keys($isPart ? self::PART : self::COMMON), ...$set->required()];
            $there = $holds = [];

            foreach (DB::select("select column_name, udt_name, character_maximum_length as long, numeric_precision as whole, numeric_scale as scale, is_nullable = 'NO' as needed from information_schema.columns where table_schema = current_schema() and table_name = ?", [$set->table()]) as $column) {
                $there[$column->column_name] = $column->udt_name.match (true) {
                    $column->long !== null => "({$column->long})",
                    $column->udt_name === 'numeric' => "({$column->whole},{$column->scale})",
                    default => '',
                };
                $column->needed && $holds[] = $column->column_name;
            }

            self::assertEquals($asked, $there, $set->key);
            $needed = array_values(array_unique(array_diff($needed, ['gone_at'])));
            self::assertSame([], [...array_diff($needed, $holds), ...array_diff($holds, $needed)], $set->key);
            $tables[] = $set->table();
        }

        $kept = array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), static fn (string $table): bool => str_starts_with($table, 'fabric_') && Schema::hasColumn($table, 'connect_source_id'));
        // What other pieces keep of the fabric points at a source as well, and has no key of it.
        self::assertSame([], array_values(array_diff($tables, $kept)));
        self::assertCount(38, $tables);
    }

    #[Test]
    public function the_words_a_field_may_hold_are_those_the_database_takes(): void
    {
        foreach ($this->sets() as [$set]) {
            foreach ($set->fields as $field) {
                if ($field->type === 'one_of') {
                    preg_match_all("/'([a-z_]+)'::character varying/", (string) DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ?', ["{$set->table()}_{$field->key}_known"]), $known);
                    self::assertEqualsCanonicalizing($field->words, $known[1], "{$set->key}.{$field->key}");
                }
            }
        }
    }

    #[Test]
    public function a_model_reads_its_own_table_inside_a_company_and_writes_nothing(): void
    {
        foreach ($this->sets() as [$set]) {
            $model = $set->model();
            self::assertSame($set->table(), (new $model)->getTable());
            self::assertSame($set, $model::dataset());
            self::assertContains(LegalEntityScoped::class, class_uses_recursive($model));
            self::assertSame($set->withheld(), array_values(array_intersect((new $model)->getHidden(), array_keys($set->fields))));

            try {
                (new $model)->forceFill(['key' => '1'])->save();
                self::fail("{$model} was written beside the intake");
            } catch (LogicException) {
            }
        }
    }

    #[Test]
    public function every_dataset_field_word_and_reason_is_said_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $words = require lang_path($locale.'/enterprise_facts.php');
            $sets = $this->sets();
            self::assertEqualsCanonicalizing(array_map(static fn (array $one): string => $one[0]->key, $sets), array_keys($words['datasets']));
            self::assertEqualsCanonicalizing(array_keys(array_merge(...array_map(static fn (array $one): array => $one[0]->fields, $sets))), array_keys($words['fields']));
            self::assertEqualsCanonicalizing(array_values(array_unique(array_merge(...array_map(static fn (array $one): array => array_merge(...array_values(array_map(static fn ($field): array => $field->words, $one[0]->fields))), $sets)))), array_keys($words['words']));
            self::assertEqualsCanonicalizing(Broken::REASONS, array_keys($words['refused']));

            foreach ($words['of'] as $set => $fields) {
                foreach ($fields as $field => $said) {
                    self::assertSame([], array_diff(array_keys($said), (Datasets::all()[$set] ?? Datasets::part($set))->fields[$field]->words));
                }
            }
        }
    }

    /** Every dataset with every field it has goes in, comes back as it was told and stands there with all its parts. */
    #[Test]
    public function a_row_with_everything_a_dataset_can_hold_goes_in_and_comes_back(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $this->openTheFabric();

        foreach (Datasets::all() as $set) {
            self::assertLessThanOrEqual(1, count(array_filter($set->fields, static fn ($field): bool => $field->isAboutAPerson())), $set->key);
            $row = new Row('full', CarbonImmutable::parse('2026-03-02T10:00:00Z'), $this->filled($set), array_map(fn (Dataset $part): array => [['key' => 'one'] + $this->filled($part)], $set->children));
            $taken = $this->takeIn($this->shop, $set->key, $row, Taking::FULL);
            self::assertSame([], $taken->refused, $set->key);
            $this->assertTaken(['same' => 1], $this->takeIn($this->shop, $set->key, $row, Taking::FULL));
            $fact = $this->unattended($this->ours, static fn () => $set->model()::query()->sole());

            foreach ($set->fields as $field) {
                self::assertNotNull($fact->getAttribute($field->key), "{$set->key}.{$field->key}");
            }

            foreach ($set->children as $part) {
                self::assertSame((int) $fact->id, (int) $this->unattended($this->ours, static fn () => $part->model()::query()->sole())->parent_id);
            }

            $least = new Row('least', null, array_intersect_key($this->filled($set), array_flip($set->required())));
            self::assertSame([], $this->takeIn($this->shop, $set->key, $least)->refused, $set->key.' cannot be told by what it asks for');
        }
    }

    /** @return array<string, mixed> */
    private function filled(Dataset $set): array
    {
        return array_map(fn ($field): mixed => match ($field->type) {
            'text' => 'Invented words', 'code' => 'invented', 'key' => '77', 'country' => 'KW', 'currency' => 'KWD', 'money', 'rate', 'quantity', 'decimal' => '1.25', 'integer' => 3, 'flag' => false,
            'moment' => '2026-03-02T10:00:00Z', 'day' => '2026-03-02', 'one_of' => $field->words[0], 'person' => $this->app->make(Persons::class)->digest((int) $this->ours->id, 'customer', 'someone@invented.example'),
            'private' => 'Invented transfer', 'list' => ['one', 'two'], 'map' => ['one' => '1'],
        }, $set->fields);
    }

    /** @return list<array{0: Dataset, 1: bool}> */
    private function sets(): array
    {
        $all = [];

        foreach (Datasets::all() as $set) {
            $all[] = [$set, false];

            foreach ($set->children as $part) {
                $all[] = [$part, true];
            }
        }

        return $all;
    }
}
