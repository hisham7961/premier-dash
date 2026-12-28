<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Domain\Ai\Voice\Recordings;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use InvalidArgumentException;

/**
 * Whether an office has what a skill needs, looked up when it is asked. A need is met where one of its companies meets
 * it; which of them did not is told with the result.
 */
final readonly class OfficeNeeds
{
    public const BOOKS = 'books';

    public const BOOKS_IN_ODOO = 'books_in_odoo';

    public const STRATEGY = 'strategy';

    public const ENTERPRISE = 'enterprise';

    public const A_GROUP = 'a_group';

    public const RECOGNITION = 'text_recognition';

    public const VOICE = 'voice';

    /** One of the activities a company said it has; `activity:saas|hosting`. A company that said none is not refused. */
    public const ACTIVITY = 'activity:';

    public const ALL = [self::BOOKS, self::BOOKS_IN_ODOO, self::STRATEGY, self::ENTERPRISE, self::A_GROUP, self::RECOGNITION, self::VOICE];

    public function __construct(private BooksOfACompany $books, private StrategySwitch $strategy, private EnterpriseSwitch $enterprise, private LegalEntityContext $entities) {}

    /**
     * @param  list<string>  $needs
     * @return list<string> those that are not met
     */
    public function missing(array $needs, WorkforceOffice $office): array
    {
        return array_values(array_filter($needs, fn (string $need): bool => ! ReadOnce::of('for '.($this->entities->user()?->id ?? 'nobody').' the office '.$office->id.' has '.$need, fn (): bool => $this->has($need, $office))));
    }

    /**
     * Whether somebody in this office can ever be tried on it. One that only a group has would hold an employee of one
     * company back for good, and one that reads the connectivity center everybody where that is off. Who works there
     * already is told of it by the studio once the center is on.
     */
    public function couldBeHad(?SkillDefinition $skill, WorkforceOffice $office): bool
    {
        return $skill === null || (($office->isOfAGroup() || ! $skill->isOnlyForAGroup()) && (! in_array(self::ENTERPRISE, $skill->needs, true) || $this->enterprise->among($office->companyIds()) !== []));
    }

    private function has(string $need, WorkforceOffice $office): bool
    {
        return match (true) {
            $need === self::BOOKS => $this->any($office, fn (LegalEntity $company): bool => ($books = $this->books->of($company))->inOdoo !== [] || $books->keptHere),
            $need === self::BOOKS_IN_ODOO => $this->any($office, fn (LegalEntity $company): bool => $this->books->of($company)->inOdoo !== []),
            $need === self::STRATEGY => $this->any($office, fn (LegalEntity $company): bool => $this->strategy->isOnFor($company)),
            $need === self::ENTERPRISE => $this->any($office, fn (LegalEntity $company): bool => $this->enterprise->isOnFor((int) $company->id)),
            $need === self::A_GROUP => $office->isOfAGroup(),
            $need === self::RECOGNITION => app(TextRecognition::class)->available(),
            $need === self::VOICE => app(Recordings::class)->available(),
            str_starts_with($need, self::ACTIVITY) => $this->any($office, fn (LegalEntity $company): bool => $this->does($company, explode('|', substr($need, strlen(self::ACTIVITY))))),
            default => throw new InvalidArgumentException("Nobody knows how to look for '{$need}'."),
        };
    }

    /** @param  \Closure(LegalEntity): bool  $asks */
    private function any(WorkforceOffice $office, \Closure $asks): bool
    {
        return LegalEntity::query()->whereKey($office->companyIds())->orderBy('id')->get()->contains(fn (LegalEntity $company): bool => $this->entities->user() === null
            ? $asks($company)
            : (bool) $this->entities->runOverThese($this->entities->user(), [(int) $company->id], static fn (): bool => $asks($company)));
    }

    /** @param  list<string>  $activities */
    private function does(LegalEntity $company, array $activities): bool
    {
        $said = BusinessProfile::forCompanies($this->books->of($company)->companyIds());

        return ! $said->isConfigured() || $said->enabled()->pluck('key')->intersect($activities)->isNotEmpty();
    }
}
