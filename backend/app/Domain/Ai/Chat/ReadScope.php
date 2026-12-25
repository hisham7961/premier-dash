<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Models\AiAttachment;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\User;

/**
 * What a reader may see of their own history, right now.
 *
 * V3 §42: *"Revalidate current permissions when retrieving historical content."* Not the
 * permissions the answer was written under — the ones the reader holds at the moment they open
 * the conversation. A stored turn is therefore re-authorised on every read against four
 * things, and a turn has to pass every one:
 *
 * 1. **the company scope** — every company the turn covers is in the reader's scope now;
 * 2. **the connection scope** — every Odoo connection behind those companies is still one the
 *    reader may read;
 * 3. **the legal entities** — every one an answer about legal records could have spoken of. A
 *    legal entity can have no company at all, and can be reached by name and for a time, so the
 *    first two say nothing about it;
 * 4. **the permissions the answer rested on** — every permission the tools behind it required
 *    is still held, for every company the answer covers. One given for a named company opens an
 *    answer about that company and none about another.
 *
 * And a legal answer is no way around a paper: one that speaks of a paper marked privileged since
 * goes with it, for everybody without the key to such papers.
 *
 * The permissions are the ones that fail quietly. A reader who
 * keeps all their companies and loses `finance.view_profit` passes the company check on every
 * turn, so a conversation about margins stayed open to them indefinitely: the figures were
 * gone from the dashboard and still sitting in the assistant's history. A permission is not a
 * menu, and a conversation is not an exemption from it.
 *
 * Why the reason for withholding is returned but not shown: a turn is withheld with one
 * sentence whatever the reason, deliberately, because a wording that distinguished *you lost
 * the company* from *you lost the permission* would tell the reader which of the two happened,
 * and in a conversation whose subject they can no longer see that is itself a disclosure. The
 * reason exists so the server can count the kinds, and the owner's own screens can say how many
 * turns are withheld and why.
 */
final readonly class ReadScope
{
    public const COMPANY = 'company';

    public const CONNECTION = 'connection';

    public const LEGAL_ENTITY = 'legal_entity';

    public const PERMISSION = 'permission';

    public const PAPER = 'paper';

    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $connectionIds
     * @param  list<int>  $legalEntityIds
     * @param  list<string>  $permissions  what is held for every company
     * @param  array<string, list<int>>  $byCompany  what is held for named companies alone
     * @param  array<string, list<int>>  $byEntity  what is held for named legal persons alone
     */
    private function __construct(
        public array $companyIds,
        public array $connectionIds,
        public array $legalEntityIds,
        public array $permissions,
        public array $byCompany,
        public bool $isOwner,
        public array $byEntity = [],
        private ?User $reader = null,
    ) {}

    /**
     * The scope a request is being read under.
     *
     * Built from the resolved company context rather than from the reader's grants, because a
     * reader who has switched the selector to one company is reading that company's
     * conversation: §42 asks that a change of company *"prevent accidental reuse of the
     * previous company's financial figures"*, and a history that stayed fully visible across a
     * switch is precisely that reuse, one scroll away.
     */
    public static function for(User $reader, CompanyContext $companies): self
    {
        return new self(
            array_values($companies->ids()),
            array_values($companies->connectionIds()),
            app(LegalEntityContext::class)->ids(),
            $reader->actsAsOwner() ? [] : $reader->grantedPermissionKeys(),
            $reader->companyPermissions(),
            $reader->actsAsOwner(),
            $reader->entityPermissions(),
            $reader,
        );
    }

    /**
     * Everything this person holds today, whichever company is picked at the top of the page.
     *
     * For a history that belongs to one legal entity and is read as such. What is on show elsewhere
     * says nothing about who may read it; what they hold does.
     */
    public static function heldBy(User $reader, CompanyContext $companies): self
    {
        $held = $companies->grantedIds();

        return new self(
            $held,
            Company::query()->whereKey($held)->distinct()->pluck('odoo_connection_id')->map(intval(...))->values()->all(),
            app(LegalEntityContext::class)->grantedIds(),
            $reader->actsAsOwner() ? [] : $reader->grantedPermissionKeys(),
            $reader->companyPermissions(),
            $reader->actsAsOwner(),
            $reader->entityPermissions(),
            $reader,
        );
    }

    /**
     * Whether there is anybody's record this reader could ask about.
     *
     * A company from Odoo, or a legal entity, which can have none: somebody may have been let into nothing
     * but a company abroad, or one that is still planned.
     */
    public function coversAnybody(): bool
    {
        return $this->companyIds !== []
            || ($this->legalEntityIds !== [] && ($this->holds(Permissions::LEGAL_VIEW, [], $this->legalEntityIds) || $this->mayAskOnStrategy()));
    }

    /** Whether the strategic center of any company in view is open to them for a question. */
    private function mayAskOnStrategy(): bool
    {
        foreach (app(StrategySwitch::class)->among($this->legalEntityIds) as $entity) {
            if ($this->holds(Permissions::STRATEGY_VIEW, [], [$entity]) && $this->holds(Permissions::STRATEGY_USE_AI, [], [$entity])) {
                return true;
            }
        }

        return false;
    }

    /** Readable now? */
    public function permits(AiMessage $message): bool
    {
        return $this->refusedFor($message) === null;
    }

    /**
     * Why this turn cannot be shown, or null when it can.
     *
     * Checked in the order the scopes nest — company, then connection, then legal entity, then
     * permission — so that a turn failing more than one is reported under the widest, which is the one the
     * reader would have to regain first.
     */
    public function refusedFor(AiMessage $message): ?string
    {
        $companies = $message->companyIds();
        $entities = $message->legalEntityIds();

        // Null means the turn predates the column: its companies are the evidence, and they
        // have just been checked. An empty array means a turn that touched no connection —
        // a refusal, or an answer that called no tool — and nothing to check.
        return $this->refuses($companies, $message->connectionIds() ?? [], $entities ?? [], [])
            // Null means nobody recorded whom the answer could have spoken of. That is no evidence that
            // it spoke of nobody, so an answer that needed the legal centre is not shown on it.
            ?? ($entities === null && $message->restsOnRecordsOfACompany() ? self::LEGAL_ENTITY : null)
            ?? $this->refuses($companies, [], $entities ?? [], $message->requiredPermissions())
            ?? ($this->areOpen($message->strategicCenters()) ? null : self::LEGAL_ENTITY)
            ?? (self::opens($message->legalPapers()) ? null : self::PAPER);
    }

    /**
     * What is told of a strategic center is told of the whole company, whichever of its books were on show then.
     *
     * @param  list<int>  $entityIds
     */
    private function areOpen(array $entityIds): bool
    {
        return $entityIds === [] || ($this->reader !== null
            && array_diff($entityIds, app(StrategySwitch::class)->among($entityIds)) === []
            && array_diff($entityIds, CompanyAuthority::whereStrategyIsOpen($this->reader)) === []);
    }

    /**
     * May this reader still have a file they put on a conversation?
     *
     * It was brought in under companies and closes with them. Once it has been put to a question it
     * closes with the question too, and one put to several stays while any of them can be read.
     */
    public function permitsFile(AiAttachment $file): bool
    {
        $questions = $file->loadMissing('messages.sources')->messages;

        return $file->stillReadableBy($this->companyIds)
            && ($questions->isEmpty() || $questions->contains($this->permits(...)));
    }

    /**
     * Whether each of these papers can be opened by whoever is asking. One marked privileged is hidden by the
     * query itself. One that arrived under a company they have lost since is as closed here as in the archive,
     * whichever company was on show when they asked.
     *
     * @param  list<int>  $papers
     */
    public static function opens(array $papers): bool
    {
        return $papers === []
            || LegalDocument::query()->stillReachedWith(app(CompanyContext::class)->grantedIds())->whereKey($papers)->count() === count($papers);
    }

    /**
     * The same question about anything that was stored with the scope it rests on.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $connectionIds
     * @param  list<int>  $legalEntityIds
     * @param  list<string>  $permissions
     */
    public function refuses(array $companyIds, array $connectionIds, array $legalEntityIds, array $permissions): ?string
    {
        return match (true) {
            array_diff($companyIds, $this->companyIds) !== [] => self::COMPANY,
            array_diff($connectionIds, $this->connectionIds) !== [] => self::CONNECTION,
            array_diff($legalEntityIds, $this->legalEntityIds) !== [] => self::LEGAL_ENTITY,
            array_filter(self::today($permissions), fn (string $permission): bool => ! $this->holds($permission, $companyIds, $legalEntityIds)) !== [] => self::PERMISSION,
            default => null,
        };
    }

    /**
     * Does the reader hold this permission right now, for everything the answer is about?
     *
     * A legal entity is every company behind it. With nothing named there is nothing one given for a
     * named company could be about, and it opens nothing.
     *
     * One written down with a company opened the part of that company alone, and is asked for that one:
     * {@see CompanyAuthority::whatOpened()}.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     */
    public function holds(string $permission, array $companyIds = [], array $legalEntityIds = []): bool
    {
        if (! app(AuthorityCeiling::class)->allows($permission)) {
            return false;
        }

        if ($this->isOwner || in_array($permission, $this->permissions, true)) {
            return true;
        }

        [$permission, $company] = [...explode(CompanyAuthority::FOR_ONE, $permission, 2), null];

        if ($company !== null) {
            return in_array($permission, $this->permissions, true) || in_array((int) $company, $this->byCompany[$permission] ?? [], true);
        }

        $given = $this->byCompany[$permission] ?? [];
        $whole = array_values(array_intersect($legalEntityIds, $this->byEntity[$permission] ?? []));

        // Whoever holds it for a legal person holds it for the books behind that person.
        $companyIds = $whole === [] ? $companyIds : array_diff($companyIds, ...array_map(CompanyAuthority::companiesBehind(...), $whole));

        if (($given === [] && $whole === []) || ($companyIds === [] && $legalEntityIds === []) || array_diff($companyIds, $given) !== []) {
            return false;
        }

        foreach (array_diff($legalEntityIds, $whole) as $entity) {
            $behind = CompanyAuthority::companiesBehind($entity);

            // An entity with no company behind it is under nobody's company but its own.
            if ($behind === [] || array_diff($behind, $given) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * What was asked for when an answer was kept, and what the same figures ask for today. Amounts of tax
     * have a permission of their own, which an earlier answer does not name.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private static function today(array $permissions): array
    {
        return array_values(array_unique(array_merge(...array_map(self::figuresNeed(...), array_values($permissions)))));
    }

    /** @return list<string> each with the company the first was written down with */
    private static function figuresNeed(string $written): array
    {
        [$permission, $company] = [...explode(CompanyAuthority::FOR_ONE, $written, 2), null];

        return array_map(static fn (string $one): string => $company === null ? $one : $one.CompanyAuthority::FOR_ONE.$company, Permissions::figuresNeed($permission));
    }
}
