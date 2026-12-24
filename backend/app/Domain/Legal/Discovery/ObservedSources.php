<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\SourceRegistry;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person does with a source that was found: takes it up, sets it aside, or puts it back.
 *
 * To take it up is to say what it is, as if one had entered it. It is a proposal then and goes the way of every
 * proposal: somebody accepts it, somebody allows its reading, and a rule stands on it only when it is approved.
 */
final readonly class ObservedSources
{
    public const TAKEN_UP = 'legal.observed_source.taken_up';

    public const SET_ASIDE = 'legal.observed_source.set_aside';

    public const PUT_BACK = 'legal.observed_source.put_back';

    /** What the person who takes it up says of it. The place and the address were found and stay. */
    public const SAID = ['name', 'name_ar', 'kind', 'trust_tier', 'original_language', 'authority_id', 'document_identifier', 'terms_note', 'staleness_days', 'text_is_permitted'];

    public function __construct(private SourceRegistry $registry, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $said
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function takeUp(LegalSource $source, User $by, array $said): array
    {
        return $this->during($source, LegalSource::OBSERVED, function (LegalSource $row) use ($by, $said): array {
            $said = array_intersect_key($said, array_flip(self::SAID));
            $problems = $this->registry->problemsWith([...$said, 'country_code' => $row->country_code], $row);

            if ($problems !== []) {
                return [null, $problems];
            }

            $row->forceFill([...$said, 'review_state' => LegalSource::PROPOSED, 'created_by' => $by->id])->save();
            $row->observation?->forceFill(['taken_up_by' => $by->id, 'taken_up_at' => now()])->save();
            $this->audit->log(self::TAKEN_UP, $row, ['review_state' => LegalSource::OBSERVED], ['review_state' => LegalSource::PROPOSED, 'fields' => array_keys($said)], $by);

            return [$row, []];
        });
    }

    /** @return array{0: ?LegalSource, 1: list<string>} */
    public function setAside(LegalSource $source, User $by, string $why): array
    {
        if (trim($why) === '') {
            return [null, ['missing:reason']];
        }

        return $this->during($source, LegalSource::OBSERVED, function (LegalSource $row) use ($by, $why): array {
            $row->forceFill(['review_state' => LegalSource::REJECTED, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => trim($why)])->save();
            $this->audit->log(self::SET_ASIDE, $row, ['review_state' => LegalSource::OBSERVED], ['review_state' => LegalSource::REJECTED], $by);

            return [$row, []];
        });
    }

    /** Only what was set aside before anybody took it up. A refused proposal had its review. */
    public function putBack(LegalSource $source, User $by): array
    {
        return $this->during($source, LegalSource::REJECTED, function (LegalSource $row) use ($by): array {
            if ($row->observation === null || $row->observation->taken_up_at !== null) {
                return [null, ['not_observed']];
            }

            $row->forceFill(['review_state' => LegalSource::OBSERVED, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null])->save();
            $row->observation->forceFill(['next_look_at' => now()])->save();
            $this->audit->log(self::PUT_BACK, $row, ['review_state' => LegalSource::REJECTED], ['review_state' => LegalSource::OBSERVED], $by);

            return [$row, []];
        });
    }

    /**
     * @param  callable(LegalSource): array{0: ?LegalSource, 1: list<string>}  $act
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    private function during(LegalSource $source, string $state, callable $act): array
    {
        return DB::transaction(static function () use ($source, $state, $act): array {
            $row = LegalSource::query()->lockForUpdate()->find($source->id);

            return $row?->review_state === $state ? $act($row) : [null, ['not_observed']];
        });
    }

    /** How many wait for somebody to look at them. */
    public function count(): int
    {
        return LegalSource::query()->where('review_state', LegalSource::OBSERVED)->count();
    }
}
