<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * §6's data-driven jurisdiction registry: the Country Builder's own records.
 *
 * Refusals come back as a list of problem keys beside a null row, the shape
 * {@see LegalEntityDirectory} and {@see SourceRegistry} already use, so a form can show every
 * problem at once and an import can report every bad row instead of stopping at the first.
 *
 * ## Nothing here is company-scoped, and nothing here may become so
 *
 * §29: "Public legal knowledge may be shared without company facts." A row saying Wyoming exists is
 * not a fact about anybody's business, and §29 adds the sentence that matters most here:
 * "Jurisdiction filter is not an authorization grant." So the permission on the route is the whole
 * control, and `LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` asserts that no
 * column naming a company, a connection or a user creeps into either table.
 *
 * ## `coverage_status` is not settable from here, by design
 *
 * §6 asks that each rule and topic be tracked "as researched, draft, verified, reviewed, active,
 * superseded, unavailable or unsupported", and §4 adds: "No coverage means unknown, not 100%
 * compliance." A field that says how much is known about a country must be moved by the thing that
 * knows it — a published, sourced, approved Country Compliance Pack — and not by whoever typed the
 * country's name in. Every row created here is `unknown`, and {@see self::update()} will not change
 * it however the payload is written. M2 moves it, through the pack's own approval.
 *
 * ## No country-specific branches
 *
 * §6: "No country-specific hardcoded business branches." Nothing in this class mentions a country.
 * The levels are a closed vocabulary and the hierarchy is data, so adding Oman is adding rows.
 */
final class JurisdictionRegistry
{
    /**
     * The one level whose children are sovereign countries of their own.
     *
     * Everywhere else a child is inside its parent, so their country codes must agree. A bloc is the
     * exception by definition: the GCC's children are six countries with six codes. The bloc row's
     * own `country_code` is NOT NULL in the schema and carries its seat, which is a compromise worth
     * naming rather than hiding — it is why the check below exempts the parent's side and not the
     * child's.
     */
    public const BLOC = 'economic_bloc';

    /** The longest reason for switching a place off, which is the width of the column. */
    public const LONGEST_REASON = 500;

    /**
     * What is wrong with a proposed jurisdiction, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, ?Jurisdiction $existing = null): array
    {
        $problems = [];

        $code = trim((string) ($attributes['code'] ?? $existing?->code ?? ''));

        if ($code === '') {
            $problems[] = 'missing:code';
        } elseif (mb_strlen($code) > 48) {
            $problems[] = 'too_long:code';
        } elseif (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $code) !== 1) {
            // A code is an identifier people type into a URL and a rule pack. A space or a slash in
            // one is a routing bug waiting to be found by somebody else.
            $problems[] = 'malformed:code';
        } else {
            $clash = Jurisdiction::query()
                ->where('code', '=', mb_strtoupper($code))
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
                ->exists();

            if ($clash) {
                $problems[] = 'already_taken:code';
            }
        }

        $level = (string) ($attributes['level'] ?? $existing?->level ?? '');

        if ($level === '') {
            $problems[] = 'missing:level';
        } elseif (! in_array($level, Jurisdiction::LEVELS, true)) {
            $problems[] = 'unknown:level';
        }

        $country = trim((string) ($attributes['country_code'] ?? $existing?->country_code ?? ''));

        if ($country === '') {
            $problems[] = 'missing:country_code';
        } elseif (preg_match('/^[A-Za-z]{2}$/', $country) !== 1) {
            $problems[] = 'not_a_country_code:country_code';
        }

        // Both names, always. §3 and §6 make the centre bilingual, and a jurisdiction with no Arabic
        // name renders as English inside an Arabic sentence — which is the one place a reader cannot
        // tell a missing translation from a deliberate one. The column is nullable for rows that
        // predate this check; there are none, and this is why there will be none.
        foreach (['name' => 255, 'name_ar' => 255] as $field => $length) {
            $value = trim((string) ($attributes[$field] ?? $existing?->{$field} ?? ''));

            if ($value === '') {
                $problems[] = 'missing:'.$field;
            } elseif (mb_strlen($value) > $length) {
                $problems[] = 'too_long:'.$field;
            }
        }

        $problems = array_merge($problems, $this->parentProblems($attributes, $existing, $country, $level));
        $problems = array_merge($problems, $this->calendarProblems($attributes, $existing));

        $currency = $attributes['currency_code'] ?? null;

        if ($currency !== null && trim((string) $currency) !== ''
            && preg_match('/^[A-Za-z]{3}$/', trim((string) $currency)) !== 1) {
            // Shape only, never membership in `currencies`. §6 names Syria and Iraq as research
            // targets, and refusing a jurisdiction because this installation does not happen to
            // track its currency would block the very countries the specification asks for.
            $problems[] = 'not_a_currency_code:currency_code';
        }

        $timezone = $attributes['timezone'] ?? null;

        if ($timezone !== null && trim((string) $timezone) !== ''
            && ! in_array(trim((string) $timezone), timezone_identifiers_list(), true)) {
            // A deadline is computed in this zone. An invented one would move every due date in the
            // jurisdiction by hours, silently, which is exactly the fabricated deadline §1 forbids.
            $problems[] = 'not_a_timezone:timezone';
        }

        // §6 again: coverage is not somebody's opinion typed into a form.
        if (array_key_exists('coverage_status', $attributes)) {
            $problems[] = 'coverage_is_not_set_by_hand';
        }

        // Every company there stops being given new duties from it, so it is said why.
        if (array_key_exists('is_active', $attributes) && ! $attributes['is_active'] && ($existing === null || $existing->is_active)) {
            $because = trim((string) ($attributes['switched_off_because'] ?? ''));

            if ($because === '') {
                $problems[] = 'missing:switched_off_because';
            } elseif (mb_strlen($because) > self::LONGEST_REASON) {
                $problems[] = 'too_long:switched_off_because';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Create a jurisdiction. Its coverage starts, and stays, `unknown`.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?Jurisdiction, 1: list<string>}
     */
    public function create(array $attributes, User $by): array
    {
        $problems = $this->problemsWith($attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $row = Jurisdiction::query()->create($this->writable($attributes) + [
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ...self::inUse((bool) ($attributes['is_active'] ?? true), $attributes, $by),
            'created_by' => $by->id,
        ]);

        return [$row, []];
    }

    /**
     * Change a jurisdiction's own description, or whether it is in use.
     *
     * A place that is switched off keeps its law, its texts and every duty on record. What stops is
     * that its rules are put to companies, by `ObligationEngine` in `Domain\Legal\Obligations`.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?Jurisdiction, 1: list<string>}
     */
    public function update(Jurisdiction $jurisdiction, array $attributes, ?User $by = null): array
    {
        $problems = $this->problemsWith($attributes, $jurisdiction);

        if ($problems !== []) {
            return [null, $problems];
        }

        $changes = $this->writable($attributes, $jurisdiction);

        // Said again of one that is off already, it leaves the day, the name and the reason as they are.
        if (array_key_exists('is_active', $attributes) && (bool) $attributes['is_active'] !== (bool) $jurisdiction->is_active) {
            $changes += self::inUse((bool) $attributes['is_active'], $attributes, $by);
        }

        $jurisdiction->forceFill($changes)->save();

        return [$jurisdiction->fresh(), []];
    }

    /**
     * Remove a jurisdiction, if nothing depends on it.
     *
     * The count is taken here and the delete runs in the same transaction, so a row inserted between
     * the two cannot slip through: {@see JurisdictionRetention::assertSafeToDelete()} runs again on
     * the model's `deleting` event inside this transaction and raises if it does.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function remove(Jurisdiction $jurisdiction): array
    {
        if (JurisdictionRetention::isHeldUp($jurisdiction)) {
            return [false, ['jurisdiction_is_in_use']];
        }

        DB::transaction(static function () use ($jurisdiction): void {
            $jurisdiction->delete();
        });

        return [true, []];
    }

    // ── Authorities ──────────────────────────────────────────────────────────────────

    /**
     * What is wrong with a proposed authority, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function authorityProblemsWith(
        array $attributes,
        ?LegalAuthority $existing = null,
    ): array {
        $problems = [];

        $jurisdictionId = $attributes['jurisdiction_id'] ?? $existing?->jurisdiction_id;

        if ($jurisdictionId === null) {
            $problems[] = 'missing:jurisdiction_id';
        } elseif (Jurisdiction::query()->whereKey($jurisdictionId)->doesntExist()) {
            $problems[] = 'unknown:jurisdiction';
        }

        $code = trim((string) ($attributes['code'] ?? $existing?->code ?? ''));

        if ($code === '') {
            $problems[] = 'missing:code';
        } elseif (mb_strlen($code) > 64) {
            $problems[] = 'too_long:code';
        } elseif (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $code) !== 1) {
            $problems[] = 'malformed:code';
        } elseif ($jurisdictionId !== null) {
            $clash = LegalAuthority::query()
                ->where('jurisdiction_id', '=', $jurisdictionId)
                ->where('code', '=', mb_strtoupper($code))
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
                ->exists();

            if ($clash) {
                // The database holds this too, as `unique (jurisdiction_id, code)`. Reported here as
                // well, because a constraint violation is not a message anybody can act on.
                $problems[] = 'already_taken:code';
            }
        }

        $kind = (string) ($attributes['kind'] ?? $existing?->kind ?? '');

        if ($kind === '') {
            $problems[] = 'missing:kind';
        } elseif (! in_array($kind, LegalAuthority::KINDS, true)) {
            $problems[] = 'unknown:kind';
        }

        foreach (['name', 'name_ar'] as $field) {
            $value = trim((string) ($attributes[$field] ?? $existing?->{$field} ?? ''));

            if ($value === '') {
                $problems[] = 'missing:'.$field;
            } elseif (mb_strlen($value) > 255) {
                $problems[] = 'too_long:'.$field;
            }
        }

        $website = $attributes['website'] ?? null;

        if ($website !== null && trim((string) $website) !== ''
            && ! PublicUrl::isFollowable((string) $website)) {
            // The same strictness a source's URL gets, from the same helper. An authority's website
            // is the same kind of claim — "this is where to look" — and letting the looser of two
            // checks decide would make the stricter one decorative.
            $problems[] = 'not_a_url:website';
        }

        $text = array_key_exists('legal_source_version_id', $attributes) ? $attributes['legal_source_version_id'] : $existing?->legal_source_version_id;

        // One it already names is not named anew by somebody who corrects its website.
        if (($attributes['legal_source_version_id'] ?? null) !== null && (int) $attributes['legal_source_version_id'] !== $existing?->legal_source_version_id) {
            $named = LegalSourceVersion::query()->whereKey($attributes['legal_source_version_id'])->first();

            if ($named === null) {
                $problems[] = 'unknown:legal_source_version_id';
            } elseif (! in_array((string) $named->status, LegalSourceVersion::CITABLE, true)) {
                $problems[] = 'the_text_is_not_accepted:legal_source_version_id';
            }
        }

        $where = array_key_exists('source_locator', $attributes) ? $attributes['source_locator'] : $existing?->source_locator;

        if (trim((string) $where) !== '' && $text === null) {
            $problems[] = 'a_place_in_a_text_names_the_text:source_locator';
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalAuthority, 1: list<string>}
     */
    public function createAuthority(array $attributes, User $by): array
    {
        $problems = $this->authorityProblemsWith($attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $row = LegalAuthority::query()->create($this->writableAuthority($attributes) + [
            'jurisdiction_id' => $attributes['jurisdiction_id'],
            'created_by' => $by->id,
        ]);

        return [$row, []];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalAuthority, 1: list<string>}
     */
    public function updateAuthority(LegalAuthority $authority, array $attributes): array
    {
        $problems = $this->authorityProblemsWith($attributes, $authority);

        if ($problems !== []) {
            return [null, $problems];
        }

        $authority->forceFill($this->writableAuthority($attributes, $authority))->save();

        return [$authority->fresh(), []];
    }

    /** @return array{0: bool, 1: list<string>} */
    public function removeAuthority(LegalAuthority $authority): array
    {
        if (JurisdictionRetention::authorityIsHeldUp($authority)) {
            return [false, ['authority_is_in_use']];
        }

        DB::transaction(static function () use ($authority): void {
            $authority->delete();
        });

        return [true, []];
    }

    // ── Internals ────────────────────────────────────────────────────────────────────

    /**
     * The parent's problems: that it exists, that it is not this row, that it is not beneath this
     * row, and that its country agrees.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function parentProblems(
        array $attributes,
        ?Jurisdiction $existing,
        string $country,
        string $level,
    ): array {
        if (! array_key_exists('parent_id', $attributes)) {
            return [];
        }

        $parentId = $attributes['parent_id'];

        if ($parentId === null) {
            return [];
        }

        $parent = Jurisdiction::query()->whereKey($parentId)->first();

        if ($parent === null) {
            return ['unknown:parent'];
        }

        if ($existing !== null && (int) $parent->id === (int) $existing->id) {
            // `jurisdictions_not_own_parent` holds this in the database as well.
            return ['cannot_be_its_own_parent'];
        }

        // A cycle longer than one step: A's parent becomes B while B is already beneath A. The
        // database's CHECK cannot see this — it compares two columns of one row — and `lineage()`
        // would walk it forever were it not bounded. Refusing it here is what keeps the registry a
        // tree, which every ancestor walk in V4 assumes it is.
        if ($existing !== null) {
            foreach ($parent->lineage() as $ancestor) {
                if ((int) $ancestor->id === (int) $existing->id) {
                    return ['cannot_be_beneath_itself'];
                }
            }
        }

        $problems = [];

        if ($level === self::BLOC) {
            // A bloc inside a country is not a bloc.
            $problems[] = 'a_bloc_has_no_parent';
        }

        if ($parent->level !== self::BLOC
            && $country !== ''
            && mb_strtoupper($country) !== mb_strtoupper((string) $parent->country_code)) {
            // An emirate of the UAE is in the UAE. The one exception is a bloc parent, whose
            // children are sovereign countries with codes of their own.
            $problems[] = 'country_does_not_match_parent';
        }

        return $problems;
    }

    /**
     * A fiscal year starts on a day of a month, or on neither.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function calendarProblems(array $attributes, ?Jurisdiction $existing): array
    {
        // One that was sent empty is being taken off, so the half that stays behind is refused too.
        [$month, $day] = array_map(
            static fn (string $half): mixed => array_key_exists($half, $attributes) ? $attributes[$half] : $existing?->{$half},
            ['fiscal_year_start_month', 'fiscal_year_start_day'],
        );

        if ($month === null && $day === null) {
            // Unresearched. §6 tracks what is not yet known as not yet known, and a null here is
            // honest where a 1 would be a guess that M3 would compute deadlines from.
            return [];
        }

        if ($month === null || $day === null) {
            return ['a_fiscal_year_start_needs_both_a_month_and_a_day'];
        }

        $month = (int) $month;
        $day = (int) $day;

        if ($month < 1 || $month > 12) {
            return ['out_of_range:fiscal_year_start_month'];
        }

        if ($day < 1 || $day > 31) {
            return ['out_of_range:fiscal_year_start_day'];
        }

        // The ranges above are what the database checks, and they let 31 February through. A fiscal
        // year also has to start on a date that exists in every year, so February is capped at 28:
        // a start of 29 February would have no 29 February to start on in three years out of four.
        if (! checkdate($month, $day, 2001)) {
            return ['not_a_date_every_year:fiscal_year_start_day'];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{is_active: bool, switched_off_at: mixed, switched_off_by: ?int, switched_off_because: ?string}
     */
    private static function inUse(bool $isInUse, array $attributes, ?User $by): array
    {
        return $isInUse
            ? ['is_active' => true, 'switched_off_at' => null, 'switched_off_by' => null, 'switched_off_because' => null]
            : [
                'is_active' => false,
                'switched_off_at' => now(),
                'switched_off_by' => $by === null ? null : (int) $by->id,
                'switched_off_because' => trim((string) $attributes['switched_off_because']),
            ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes, ?Jurisdiction $existing = null): array
    {
        $out = [];

        if (array_key_exists('code', $attributes) || $existing === null) {
            $out['code'] = mb_strtoupper(trim((string) $attributes['code']));
        }

        if (array_key_exists('country_code', $attributes) || $existing === null) {
            $out['country_code'] = mb_strtoupper(trim((string) $attributes['country_code']));
        }

        foreach (['level', 'parent_id'] as $field) {
            if (array_key_exists($field, $attributes) || $existing === null) {
                $out[$field] = $attributes[$field] ?? null;
            }
        }

        foreach (['name', 'name_ar'] as $field) {
            if (array_key_exists($field, $attributes) || $existing === null) {
                $out[$field] = trim((string) $attributes[$field]);
            }
        }

        if (array_key_exists('currency_code', $attributes)) {
            $value = trim((string) $attributes['currency_code']);
            $out['currency_code'] = $value === '' ? null : mb_strtoupper($value);
        }

        if (array_key_exists('timezone', $attributes)) {
            $value = trim((string) $attributes['timezone']);
            $out['timezone'] = $value === '' ? null : $value;
        }

        foreach (['fiscal_year_start_month', 'fiscal_year_start_day'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $out[$field] = $attributes[$field] === null ? null : (int) $attributes[$field];
            }
        }

        if (array_key_exists('notes', $attributes)) {
            $value = trim((string) $attributes['notes']);
            $out['notes'] = $value === '' ? null : $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writableAuthority(array $attributes, ?LegalAuthority $existing = null): array
    {
        $out = [];

        if (array_key_exists('code', $attributes) || $existing === null) {
            $out['code'] = mb_strtoupper(trim((string) $attributes['code']));
        }

        if (array_key_exists('kind', $attributes) || $existing === null) {
            $out['kind'] = $attributes['kind'];
        }

        foreach (['name', 'name_ar'] as $field) {
            if (array_key_exists($field, $attributes) || $existing === null) {
                $out[$field] = trim((string) $attributes[$field]);
            }
        }

        foreach (['website', 'notes', 'source_locator'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $value = trim((string) $attributes[$field]);
                $out[$field] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('legal_source_version_id', $attributes)) {
            $out['legal_source_version_id'] = $attributes['legal_source_version_id'];
        }

        // Moving an authority between jurisdictions is a real correction — a registrar reassigned
        // from a country to one of its emirates — and the unique code is re-checked above against
        // the jurisdiction it is moving to.
        if (array_key_exists('jurisdiction_id', $attributes) && $existing !== null) {
            $out['jurisdiction_id'] = $attributes['jurisdiction_id'];
        }

        return $out;
    }
}
