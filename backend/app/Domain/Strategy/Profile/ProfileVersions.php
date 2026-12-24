<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Makes the next version of a profile out of what holds now, and tells the rest of the center.
 *
 * A person does it, for what they have seen: they give back the seal of what was shown to them, and nothing
 * may be in it that they are not given to read.
 */
final readonly class ProfileVersions
{
    public function __construct(private CompanyKnowledge $knowledge, private WorkingProfile $working, private Changes $changes) {}

    /**
     * What the next version would say, and how it differs from the newest one.
     *
     * @return array{0: Knowledge, 1: list<Difference>, 2: Knowledge} the next one, the differences, and the newest
     */
    public function next(LegalEntity $company): array
    {
        $newest = $this->knowledge->of($company);
        $sections = $this->working->of($company);

        return [
            new Knowledge($company, $newest->versionId, $newest->version, Knowledge::digestOf($sections), $sections),
            Difference::between(self::sectionsOf($newest), $sections), $newest,
        ];
    }

    /** @return array{0: StrategyProfileVersion|null, 1: list<string>} */
    public function make(LegalEntity $company, string $seen, User $by, ?string $note): array
    {
        return DB::transaction(function () use ($company, $seen, $by, $note): array {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            [$next, $differences] = $this->next($company);

            if ($differences === []) {
                return [null, ['nothing_changes']];
            }

            if (! hash_equals(Difference::seal($differences), $seen)) {
                return [null, ['changed_meanwhile']];
            }

            if (array_filter($differences, static fn (Difference $one): bool => ! self::mayRead($by, $company, $one)) !== []) {
                return [null, ['holds_what_you_may_not_see']];
            }

            $version = StrategyProfileVersion::make($company, self::sectionsOf($next), $by, $note);
            $this->changes->tell($company, new Change(
                Change::PROFILE, now()->toDateTimeImmutable(), 'strategy_profile_versions', (int) $version->id,
                array_values(array_unique(array_map(static fn (Difference $one): string => $one->section, $differences))),
            ));

            return [$version, []];
        });
    }

    public static function mayRead(User $reader, LegalEntity $company, Difference $one): bool
    {
        foreach ($one->needs() as $permission) {
            if (! CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, list<Statement>> */
    public static function sectionsOf(Knowledge $of): array
    {
        return array_filter(array_combine(Section::ALL, array_map($of->section(...), Section::ALL)));
    }
}
