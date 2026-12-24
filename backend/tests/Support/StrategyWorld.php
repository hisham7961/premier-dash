<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\NobodyAnswers;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\User;
use App\Models\UserLegalEntityAccess;

/**
 * The companies the strategic center is tried on. All of it is invented.
 *
 * - `$ours`: one company in Odoo, KWD.
 * - `$twoBooks`: one legal person with a company in each of two Odoo accounts, AED and SAR.
 * - `$ownBooks`: no company in Odoo.
 * - `$planned`: not founded yet.
 * - `$theirs`: another owner's, in the second account. It has the name of ours, and its company has the
 *   number in Odoo that ours has not.
 *
 * `$insider` holds everything of the first four and all permissions named in `openTheStrategy()`. The center is on for the
 * installation and for all five.
 */
trait StrategyWorld
{
    use LinksALegalEntity;
    use SignsInAfresh;

    private LegalEntity $ours;

    private LegalEntity $twoBooks;

    private LegalEntity $ownBooks;

    private LegalEntity $planned;

    private LegalEntity $theirs;

    /** @var array<string, Company> `ours`, `gulf`, `riyadh`, `theirs` */
    private array $books = [];

    /** @var array<string, MirroredBooks> */
    private array $mirrors = [];

    private User $owner;

    private User $insider;

    /** @param  list<string>  $permissions  what the insider holds beside opening the center */
    private function openTheStrategy(array $permissions = []): void
    {
        $this->seedPermissions();
        [, $ours, $gulf, , $riyadh, $theirs] = $this->seedTwoConnections();
        $this->books = ['ours' => $ours, 'gulf' => $gulf, 'riyadh' => $riyadh, 'theirs' => $theirs];

        $this->ours = $this->legalEntity($ours, ['name' => 'Rosalie Trading', 'name_ar' => 'روزالي للتجارة']);
        $this->twoBooks = $this->legalEntity($gulf, ['name' => 'Gulf Harbour', 'name_ar' => 'ميناء الخليج']);
        $this->linkCompany($this->twoBooks, $riyadh);
        $this->ownBooks = $this->legalEntity(null, ['name' => 'Quiet Studio', 'name_ar' => 'الاستوديو الهادئ']);
        $this->planned = $this->legalEntity(null, ['name' => 'Not Founded Yet', 'name_ar' => 'لم تؤسس بعد', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft']);
        $this->theirs = $this->legalEntity($theirs, ['name' => 'Rosalie Trading', 'name_ar' => 'روزالي للتجارة']);

        if (app(BooksOfACompany::class) instanceof NobodyAnswers) {
            $this->app->bind(BooksOfACompany::class, BooksOfTheWorld::class);
        }

        $this->owner = $this->userWith([], [], true);
        $this->insider = $this->letInto(
            $this->userWith([P::STRATEGY_VIEW, ...$permissions], [$ours->id, $gulf->id, $riyadh->id]),
            $this->ownBooks,
            $this->planned,
        );

        $this->turnTheCenter(true);

        foreach ([$this->ours, $this->twoBooks, $this->ownBooks, $this->planned, $this->theirs] as $company) {
            $this->turnFor($company, true);
        }
    }

    /**
     * The books of one company in Odoo, `ours`, `gulf`, `riyadh` or `theirs`, to write documents and orders in, said to be
     * read from beginning to end. The two accounts give their records the same numbers: what ours has in the first
     * is riyadh's in the second, and what gulf has is theirs.
     */
    private function mirror(string $which): MirroredBooks
    {
        return $this->mirrors[$which] ??= (new MirroredBooks($this->books[$which], in_array($which, ['ours', 'riyadh'], true) ? 1000 : 5000))->readEverything();
    }

    /** Give somebody companies that no company in Odoo leads to. */
    private function letInto(User $person, LegalEntity ...$companies): User
    {
        foreach ($companies as $company) {
            UserLegalEntityAccess::query()->create([
                'user_id' => $person->id, 'legal_entity_id' => $company->id, 'granted_by' => $this->owner->id, 'kind' => UserLegalEntityAccess::COLLEAGUE,
            ]);
        }

        return $person->refresh();
    }

    private function turnTheCenter(bool $on): void
    {
        AppSetting::set('strategy.center', ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'strategy');
    }

    private function turnFor(LegalEntity $company, bool $on): void
    {
        StrategyCompany::query()->withoutLegalEntityScope()->updateOrCreate(
            ['legal_entity_id' => $company->id],
            ['is_on' => $on, 'turned_at' => now(), 'turned_by' => $this->owner->id],
        );
    }

    /** Work about one company with nobody at the screen. */
    private function unattended(LegalEntity $company, \Closure $work): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $company->id, $work);
    }

    /** What somebody would read, over everything they were given. */
    private function readingAs(User $person, \Closure $work): mixed
    {
        return app(LegalEntityContext::class)->runOverGranted($person, $work);
    }
}
