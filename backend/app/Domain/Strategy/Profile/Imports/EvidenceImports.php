<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Imports;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\FactShape;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\AssetBook;
use App\Domain\Strategy\Profile\Registers\BrandBook;
use App\Domain\Strategy\Profile\Registers\Gtin;
use App\Domain\Strategy\Profile\Registers\OfferBook;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Domain\Support\Reading\AmountsInText;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyEvidenceImport;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes in what a table of the company says of its offers, its addresses or itself.
 *
 * Nobody is asked to trust it: each row is shown with what would become of it, and taken in it waits like
 * anything else until a person confirms it. A row that says otherwise than the registers is never taken.
 */
final readonly class EvidenceImports
{
    public const MOST_ROWS = 2000;

    /** What becomes of a row. */
    public const NEW = 'new';

    public const KNOWN = 'known';

    /** The same number stands here for something of another name. */
    public const DIFFERS = 'differs';

    public const PROBLEM = 'problem';

    /** Something is on record here that this reader may not see. Whether the row agrees with it is not said. */
    public const WITHHELD = 'withheld';

    public const STATES = [self::NEW, self::KNOWN, self::DIFFERS, self::PROBLEM, self::WITHHELD];

    public function __construct(private OfferBook $offers, private AssetBook $assets, private BrandBook $brands, private FactBook $facts, private EntityClock $clock) {}

    /** Whether this file was brought already as this kind, and not dropped since. */
    public function before(LegalEntity $company, string $kind, string $sha256): ?StrategyEvidenceImport
    {
        return StrategyEvidenceImport::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('kind', $kind)->where('file_sha256', $sha256)
            ->where('state', '<>', StrategyEvidenceImport::DROPPED)->first();
    }

    /**
     * Keep what a file said, row by row, with the columns that are known by their name.
     *
     * @param  list<string>  $headings
     * @param  list<array{line: int, cells: list<string>}>  $rows
     * @param  array<string, int>  $mapping
     */
    public function bring(LegalEntity $company, string $kind, int $attachmentId, string $fileName, string $sha256, array $headings, array $rows, array $mapping, User $by): StrategyEvidenceImport
    {
        $import = StrategyEvidenceImport::query()->create([
            'legal_entity_id' => $company->id, 'kind' => $kind, 'ai_attachment_id' => $attachmentId, 'file_name' => mb_substr($fileName, 0, 255), 'file_sha256' => $sha256,
            'columns' => $headings, 'rows' => $rows, 'mapping' => $mapping, 'brought_by' => $by->id,
        ]);
        $this->count($company, $import, $by);

        return $import;
    }

    /**
     * @param  array<string, int>  $mapping  our column => where it stands in the file
     * @return list<string>
     */
    public function map(LegalEntity $company, StrategyEvidenceImport $import, array $mapping, User $by): array
    {
        return $this->alone($import, function (StrategyEvidenceImport $import) use ($company, $mapping, $by): array {
            if ($import->state !== StrategyEvidenceImport::READ) {
                return ['already_decided'];
            }

            foreach ($mapping as $at) {
                if (! array_key_exists($at, $import->columns)) {
                    return ['no_such_column'];
                }
            }

            $import->update(['mapping' => $mapping]);
            $this->count($company, $import, $import->broughtBy ?? $by);

            return [];
        });
    }

    /**
     * What each row says and what would become of it today, for this reader: beside the record, and beside the
     * rows above it in the same file.
     *
     * @return list<array{line: int, said: array<string, string>, state: string, problems: list<string>, known_id: int|null}>
     */
    public function looked(LegalEntity $company, StrategyEvidenceImport $import, User $reader): array
    {
        $rows = [];
        $above = [];
        $isReady = Columns::missing($import->kind, $import->mapping) === [];
        $known = $isReady && $import->kind === 'offers' ? $this->offersOf($company) : [];
        // A table with limits in it was brought by somebody who knew them. It tells them to nobody else.
        $isTheirs = (int) $import->brought_by === (int) $reader->id;
        $mayReadLimits = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW_FINANCE, (int) $company->id);
        $addresses = $isReady && $import->kind === 'assets'
            ? StrategyAsset::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->pluck('id', 'digest')->all() : [];

        foreach ($import->rows as $row) {
            $said = $this->said($row['cells'], $import->mapping);

            if ($import->kind === 'statements' && ! $isTheirs && ! $mayReadLimits && ($said['section'] ?? null) === Section::LIMITS) {
                $rows[] = ['line' => (int) $row['line'], 'said' => ['section' => Section::LIMITS], 'state' => self::WITHHELD, 'problems' => ['holds_out_of_sight'], 'known_id' => null];

                continue;
            }

            [$state, $problems, $id] = match (true) {
                ! $isReady => [self::PROBLEM, ['column_missing'], null],
                $import->kind === 'offers' => self::offer($said, $known, $reader),
                $import->kind === 'assets' => self::asset($said, $addresses),
                default => $this->statement($company, $said, $reader),
            };

            if ($import->kind !== 'offers' && in_array($state, [self::NEW, self::KNOWN], true)) {
                [$what, $says] = self::about($import->kind, $said);
                $isAbove = array_key_exists($what, $above);
                $above[$what] ??= $says;

                if ($isAbove) {
                    // Neither of two rows takes the place of the other.
                    [$state, $problems, $id] = $above[$what] == $says ? [self::KNOWN, [], $id] : [self::DIFFERS, ['row_above_says_otherwise'], null];
                }
            }

            $rows[] = ['line' => (int) $row['line'], 'said' => $said, 'state' => $state, 'problems' => $problems, 'known_id' => $id];
        }

        return $rows;
    }

    /**
     * Take in the rows that can be taken, each resting on its line of the file.
     *
     * @return array{0: array{new: int, known: int, left: int}, 1: list<string>}
     */
    public function take(LegalEntity $company, StrategyEvidenceImport $import, User $by): array
    {
        $counts = ['new' => 0, 'known' => 0, 'left' => 0];

        $problems = $this->alone($import, function (StrategyEvidenceImport $import) use ($company, $by, &$counts): array {
            if ($import->state !== StrategyEvidenceImport::READ) {
                return ['already_decided'];
            }

            if (Columns::missing($import->kind, $import->mapping) !== []) {
                return ['column_missing'];
            }

            foreach ($this->looked($company, $import, $by) as $row) {
                if (! in_array($row['state'], [self::NEW, self::KNOWN], true)) {
                    $counts['left']++;

                    continue;
                }

                $counts[$this->enter($company, $import, $row['said'], $row['line'])]++;
            }

            $import->update(['state' => StrategyEvidenceImport::TAKEN, 'taken_by' => $by->id, 'taken_at' => now(), 'counts' => $counts]);

            return [];
        });

        return [$counts, $problems];
    }

    /** @return list<string> */
    public function drop(StrategyEvidenceImport $import): array
    {
        return $this->alone($import, static function (StrategyEvidenceImport $import): array {
            if ($import->state !== StrategyEvidenceImport::READ) {
                return ['already_decided'];
            }

            // Nothing rests on the rows, so what they say is not kept.
            $import->update(['state' => StrategyEvidenceImport::DROPPED, 'rows' => []]);

            return [];
        });
    }

    /**
     * @param  array<string, string>  $said
     * @return string which of the counts it goes to
     */
    private function enter(LegalEntity $company, StrategyEvidenceImport $import, array $said, int $line): string
    {
        $today = $this->clock->today($company)->toDateString();
        $rests = [new EvidenceDraft(
            EvidenceKind::DOCUMENT, ['attachment_id' => (int) $import->ai_attachment_id, 'import_id' => (int) $import->id, 'line' => $line], Standing::OWNER_STATED,
            said: Said::of('strategy_know.rests_on.line_of_file', ['line' => $line, 'file' => $import->file_name]),
        )];
        $why = Said::of('strategy_know.found.import', ['file' => $import->file_name]);

        if ($import->kind === 'offers') {
            $known = $this->offers->known($company, ['kind' => $said['kind'] ?? 'product'] + $said);

            // Entered by somebody since the rows were looked at. What a number belongs to is never written over.
            if ($known !== null && $known->folded !== BrandBook::folded($said['name'])) {
                return 'left';
            }

            [$row, $isNew] = $this->offers->enter($company, [
                ...array_intersect_key($said, array_flip(['name', 'name_ar', 'family', 'category', 'sku', 'gtin', 'unit', 'pack'])),
                'kind' => $said['kind'] ?? 'product', 'strategy_brand_id' => $this->brand($company, $said, $rests, $why),
            ], Origin::IMPORT, null, $rests, [$why]);

            if (isset($said['price'])) {
                $this->facts->propose($company, OfferBook::price(
                    $row, ['price' => $said['price'], 'currency' => $said['currency'], 'address' => $said['address'] ?? null], Origin::IMPORT, 'file:'.$import->file_sha256, $today, $rests, $said['country'] ?? null, $why,
                ));
            }

            return $isNew ? self::NEW : self::KNOWN;
        }

        if ($import->kind === 'assets') {
            return $this->assets->enter($company, [
                ...array_diff_key($said, ['brand' => null]), 'strategy_brand_id' => $this->brand($company, $said, $rests, $why),
            ], Origin::IMPORT, null, $rests, [$why])[1] ? self::NEW : self::KNOWN;
        }

        [$key, $value] = self::meant($said);

        return $this->facts->propose($company, new FactDraft($said['section'], $key, $value, Origin::IMPORT, 'file:'.$import->file_sha256, $today, $rests, $why, needs: FactShape::needsOnceConfirmed($said['section'], [])))[1] === FactBook::NEW ? self::NEW : self::KNOWN;
    }

    /**
     * @param  array<string, string>  $said
     * @param  list<EvidenceDraft>  $rests
     */
    private function brand(LegalEntity $company, array $said, array $rests, Said $why): ?int
    {
        return isset($said['brand']) ? (int) $this->brands->enter($company, ['name' => $said['brand']], Origin::IMPORT, null, $rests, [$why])[0]->id : null;
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $mapping
     * @return array<string, string>
     */
    private function said(array $cells, array $mapping): array
    {
        $said = [];

        foreach ($mapping as $column => $at) {
            $cell = trim((string) ($cells[$at] ?? ''));

            if ($cell !== '') {
                $said[$column] = match ($column) {
                    'country', 'currency' => strtoupper($cell),
                    'kind', 'section', 'language', 'role' => str_replace(' ', '_', mb_strtolower($cell)),
                    default => $cell,
                };
            }
        }

        return $said;
    }

    /** @return array<string, array<int|string, mixed>> the offers of the company by what they are found by, to which the rows of a file are added as they are looked at */
    private function offersOf(LegalEntity $company): array
    {
        $known = ['gtin' => [], 'sku' => [], 'folded' => [], 'prices' => []];
        $known['brands'] = StrategyBrand::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->orderByDesc('id')->pluck('id', 'folded')->all();

        foreach (StrategyOffer::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->orderBy('id')->get() as $one) {
            self::add($known, $one);
        }

        return $known;
    }

    /** @param  array<string, array<int|string, mixed>>  $known */
    private static function add(array &$known, StrategyOffer $one): void
    {
        foreach (['gtin', 'sku'] as $number) {
            $one->{$number} === null ? null : $known[$number][(string) $one->{$number}] ??= $one;
        }

        $known['folded'][$one->folded][] = $one;
    }

    /**
     * @param  array<string, string>  $said
     * @param  array<string, array<int|string, mixed>>  $known
     * @return array{0: string, 1: list<string>, 2: int|null}
     */
    private static function offer(array $said, array &$known, User $reader): array
    {
        $gtin = isset($said['gtin']) ? Gtin::of($said['gtin']) : null;
        $problems = array_keys(array_filter([
            'name_missing' => ! isset($said['name']) || mb_strlen($said['name']) > 255,
            'kind_unknown' => isset($said['kind']) && ! in_array($said['kind'], StrategyOffer::KINDS, true),
            'barcode_not_right' => isset($said['gtin']) && $gtin === null,
            'too_long' => mb_strlen($said['sku'] ?? '') > 96 || mb_strlen($said['pack'] ?? '') > 96 || mb_strlen($said['unit'] ?? '') > 48 || mb_strlen($said['category'] ?? '') > 255 || mb_strlen($said['family'] ?? '') > 255 || mb_strlen($said['brand'] ?? '') > 255,
            'amount_not_read' => isset($said['price']) && preg_match('/^\d{1,12}(\.\d{1,6})?$/D', $said['price']) !== 1,
            'amount_needs_a_currency' => isset($said['price']) && ! in_array($said['currency'] ?? '', AmountsInText::inUse(), true),
            'country_unknown' => isset($said['country']) && ! CountryCodes::known($said['country']),
        ]));

        if ($problems !== []) {
            return [self::PROBLEM, $problems, null];
        }

        $folded = BrandBook::folded($said['name']);
        // A brand nobody has entered yet is another one than each of those that are there.
        $brand = isset($said['brand']) ? $known['brands'][BrandBook::folded($said['brand'])] ??= -1 - count($known['brands']) : null;
        $meant = ['kind' => $said['kind'] ?? 'product', 'sku' => $said['sku'] ?? null, 'strategy_brand_id' => $brand];
        $same = $known['gtin'][$gtin ?? ''] ?? $known['sku'][$said['sku'] ?? ''] ?? null;
        $same ??= array_values(array_filter($known['folded'][$folded] ?? [], static fn (StrategyOffer $one): bool => $one->kind === $meant['kind'] && ! OfferBook::isAnother($one, $meant, $gtin)))[0] ?? null;

        if ($same?->exists && ! $same->mayBeReadBy($reader)) {
            return [self::WITHHELD, ['holds_out_of_sight'], null];
        }

        $id = $same?->exists ? (int) $same->id : null;

        if ($same !== null && $same->folded !== $folded) {
            return [self::DIFFERS, [$id === null ? 'row_above_says_otherwise' : 'number_is_of_another'], $id];
        }

        $isNew = $same === null;
        $isNew ? self::add($known, $same = new StrategyOffer([...$meant, 'folded' => $folded, 'gtin' => $gtin])) : null;

        if (isset($said['price'])) {
            $asked = OfferBook::amount($said['price']).' '.$said['currency'];
            $above = $known['prices'][spl_object_id($same).($said['country'] ?? '')] ??= $asked;

            // Which of two prices of one file is right, the file does not say.
            if ($above !== $asked) {
                return [self::DIFFERS, ['row_above_says_otherwise'], $id];
            }
        }

        return [$isNew ? self::NEW : self::KNOWN, [], $id];
    }

    /**
     * @param  array<string, string>  $said
     * @param  array<string, int>  $known
     * @return array{0: string, 1: list<string>, 2: int|null}
     */
    private static function asset(array $said, array $known): array
    {
        $kind = $said['kind'] ?? null;
        $isAWord = in_array($kind, StrategyAsset::WORDS, true);
        [$place, $problems] = $isAWord ? AssetBook::word($said) : AssetBook::read($said['address'] ?? '', $kind);
        $problems = [...$problems, ...array_keys(array_filter([
            'kind_unknown' => $kind !== null && ! in_array($kind, StrategyAsset::KINDS, true),
            'country_unknown' => isset($said['country']) && ! CountryCodes::known($said['country']),
            'not_understood' => (isset($said['role']) && ! in_array($said['role'], [StrategyAsset::OFFICIAL, StrategyAsset::RESELLER], true)) || (isset($said['language']) && preg_match('/^[a-z]{2}$/D', $said['language']) !== 1),
            'too_long' => mb_strlen($said['name'] ?? '') > 255 || mb_strlen($said['name_ar'] ?? '') > 255 || mb_strlen($said['brand'] ?? '') > 255,
        ]))];

        return match (true) {
            $problems !== [] => [self::PROBLEM, $problems, null],
            isset($known[$place['digest'] ?? '']) => [self::KNOWN, [], (int) $known[$place['digest']]],
            default => [self::NEW, [], null],
        };
    }

    /**
     * @param  array<string, string>  $said
     * @return array{0: string, 1: list<string>, 2: int|null}
     */
    private function statement(LegalEntity $company, array $said, User $reader): array
    {
        if (! in_array($said['section'] ?? '', FactShape::SECTIONS, true)) {
            return [self::PROBLEM, ['no_such_section'], null];
        }

        [$key, $value, $problems] = self::meant($said);

        if ($problems !== []) {
            return [self::PROBLEM, $problems, null];
        }

        $there = $this->facts->at($company, $said['section'], (string) $key, null)->whereIn('state', [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED]);
        $holds = $there->firstWhere('state', StrategyProfileFact::CONFIRMED);

        return match (true) {
            $there->contains(static fn (StrategyProfileFact $one): bool => ! $one->mayBeReadBy($reader)) => [self::WITHHELD, ['holds_out_of_sight'], null],
            $holds === null => [self::NEW, [], null],
            $holds->fingerprint === FactShape::fingerprint($value) => [self::KNOWN, [], (int) $holds->id],
            default => [self::DIFFERS, ['something_holds_there'], (int) $holds->id],
        };
    }

    /**
     * What a row of a table of addresses or statements is about, and what it says of that.
     *
     * @param  array<string, string>  $said
     * @return array{0: string, 1: mixed}
     */
    private static function about(string $kind, array $said): array
    {
        if ($kind === 'assets') {
            [$place] = in_array($said['kind'] ?? null, StrategyAsset::WORDS, true) ? AssetBook::word($said) : AssetBook::read($said['address'], $said['kind'] ?? null);

            return [$place['digest'], array_diff_key($said, ['address' => null])];
        }

        [$key, $value] = self::meant($said);

        return [$said['section'].'|'.$key, FactShape::fingerprint($value)];
    }

    /**
     * @param  array<string, string>  $said
     * @return array{0: string|null, 1: string|int|array<string, mixed>|null, 2: list<string>}
     */
    private static function meant(array $said): array
    {
        if (isset($said['country']) && $said['section'] !== Section::MARKETS && ($said['key'] ?? null) !== 'country') {
            return [null, null, ['said_of_no_country']];
        }

        $names = array_intersect_key($said, array_flip(['name', 'name_ar']));
        $value = match (true) {
            $said['section'] === Section::IDENTITY && in_array($said['key'] ?? '', ['country', 'currency', 'form'], true) => $said['text'] ?? $said[$said['key']] ?? '',
            $said['section'] === Section::MARKETS => ['country' => $said['country'] ?? '', 'state' => $said['kind'] ?? 'present'],
            $said['section'] === Section::ACTIVITIES => [...$names, 'code' => $said['kind'] ?? null],
            default => array_diff_key($said, ['section' => null, 'key' => null, 'country' => null]),
        };

        return FactShape::read($said['section'], $value, $said['section'] === Section::IDENTITY ? $said['key'] ?? null : null);
    }

    private function count(LegalEntity $company, StrategyEvidenceImport $import, User $reader): void
    {
        $import->update(['counts' => [...array_fill_keys([self::NEW, self::KNOWN, self::DIFFERS, self::PROBLEM], 0), ...array_count_values(array_column($this->looked($company, $import, $reader), 'state'))]]);
    }

    /** @param  \Closure(StrategyEvidenceImport): list<string>  $work */
    private function alone(StrategyEvidenceImport $import, \Closure $work): array
    {
        return DB::transaction(static fn (): array => $work(StrategyEvidenceImport::query()->whateverItNeeds()->whereKey($import->id)->lockForUpdate()->firstOrFail()));
    }
}
