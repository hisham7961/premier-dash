<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Support\ReadOnce;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One jurisdiction in V4 §6's registry: a country, a federal level, a state, an emirate, a free
 * zone, a municipality.
 *
 * **Not company-scoped, and that is a decision rather than an omission.** §29: "Public legal
 * knowledge may be shared without company facts." This row says that Wyoming exists and which
 * country it belongs to. It never says who is registered there — that is `legal_entity_facts` and
 * `legal_entity_registrations`, both of which are scoped. §29 again: "Jurisdiction filter is not an
 * authorization grant."
 *
 * `LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` holds the boundary from the
 * other side: it asserts this table has no column naming a company, a connection or a user, so that
 * the exemption cannot be quietly widened by adding one.
 */
class Jurisdiction extends Model
{
    use HasFactory;

    public const COVERAGE_UNKNOWN = 'unknown';

    /** §6's own list, with `unknown` for a row nobody has researched yet. */
    public const COVERAGE = [
        'unknown', 'researched', 'draft', 'verified', 'reviewed',
        'active', 'superseded', 'unavailable', 'unsupported',
    ];

    /**
     * The levels §6 names. `country` and `federal` are both here and are not synonyms: a US federal
     * obligation and a Wyoming obligation are siblings beneath `US`, not one beneath the other.
     */
    public const LEVELS = [
        'country', 'federal', 'state', 'province', 'emirate', 'governorate',
        'region', 'free_zone', 'municipality', 'local', 'economic_bloc',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'fiscal_year_start_month' => 'integer',
            'fiscal_year_start_day' => 'integer',
            'weekend_days' => 'array',
            'switched_off_at' => 'immutable_datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function switchedOffBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'switched_off_by')->withTrashed();
    }

    /**
     * Places that are in use: not switched off themselves, and not inside one that is.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNotIn('id', self::idsSwitchedOff());
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function authorities(): HasMany
    {
        return $this->hasMany(LegalAuthority::class, 'jurisdiction_id');
    }

    /**
     * This jurisdiction and every ancestor, nearest first.
     *
     * Walked rather than recursive-CTE'd because the registry is shallow by construction — country,
     * level, sub-level, zone is four — and a bounded loop is readable where a CTE is not. The bound
     * is explicit, and it is a backstop rather than the control: `jurisdictions_not_own_parent`
     * stops the one-step cycle in the database, `JurisdictionRegistry::parentProblems()` refuses a
     * longer one before it can be written, and `JurisdictionRegistryTest` holds both. The `$seen`
     * guard here is what keeps a cycle that arrived some other way from hanging a request instead
     * of answering one.
     *
     * @return list<self>
     */
    public function lineage(int $limit = 12): array
    {
        $chain = [];
        $node = $this;
        $seen = [];

        while ($node !== null && count($chain) < $limit) {
            if (isset($seen[$node->id])) {
                break;
            }

            $seen[$node->id] = true;
            $chain[] = $node;
            // Asked for by name: a place read as one of a list has not had its parent loaded.
            $node = $node->loadMissing('parent')->parent;
        }

        return $chain;
    }

    /**
     * This place and every place inside it, by id: a country, its emirates and their free zones.
     *
     * What a reader who chooses a country means by it. A case recorded in Dubai is a case in the
     * United Arab Emirates, and a list of the country that left it out would say there is none.
     *
     * @return list<int>
     */
    public static function idsWithin(int ...$places): array
    {
        $inside = self::query()->whereNotNull('parent_id')->get(['id', 'parent_id'])->groupBy('parent_id');
        $found = array_fill_keys($places, true);
        $next = $places;

        while ($next !== []) {
            foreach ($inside->get(array_shift($next)) ?? [] as $child) {
                if (! isset($found[(int) $child->id])) {
                    $found[(int) $child->id] = true;
                    $next[] = (int) $child->id;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * Every place somebody switched off, with all that lies inside it. Whoever switches off a country
     * means its emirates and their free zones as well.
     *
     * @return list<int>
     */
    public static function idsSwitchedOff(): array
    {
        return ReadOnce::of('places switched off', static function (): array {
            $off = self::query()->where('is_active', false)->pluck('id')->map(intval(...))->all();

            return $off === [] ? [] : self::idsWithin(...$off);
        });
    }

    /** The place whose switch keeps this one off: itself, or the nearest it lies in. Null where it is in use. */
    public function switchedOffWith(): ?self
    {
        foreach ($this->lineage() as $place) {
            if ($place->is_active === false) {
                return $place;
            }
        }

        return null;
    }

    /** The display name for the current locale, falling back to the English one. */
    public function displayName(string $locale = 'en'): string
    {
        return $locale === 'ar' && $this->name_ar ? (string) $this->name_ar : (string) $this->name;
    }

    /**
     * Whether anything authoritative is known about this jurisdiction.
     *
     * §4: "No coverage means unknown, not 100% compliance." Every screen that shows a compliance
     * figure for a jurisdiction asks this first, and shows `unknown` rather than a score when it is
     * false.
     */
    public function hasCoverage(): bool
    {
        return in_array($this->coverage_status, ['verified', 'reviewed', 'active'], true);
    }
}
