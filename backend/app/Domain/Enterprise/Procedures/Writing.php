<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Enterprise\Written\Versions;
use App\Domain\Enterprise\Written\Written;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Reconcile\OneAtATime;
use App\Models\EnterpriseProcedure;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of how things are done. What stands is never changed: a change is another version, and it is a draft
 * whoever wrote it, a person, an employee or a model, until somebody else said yes. A lesson or a page somebody pasted is
 * a text like any other and opens nothing.
 */
final readonly class Writing
{
    /** What a procedure may ask of its reader beside seeing how the company works. */
    public const MAY_NEED = [
        Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::ENTERPRISE_VIEW_MARKETING, Permissions::ENTERPRISE_VIEW_CUSTOMERS, Permissions::ENTERPRISE_VIEW_TREASURY, Permissions::ENTERPRISE_VIEW_SUPPLY, Permissions::ENTERPRISE_VIEW_TECHNOLOGY,
        Permissions::ENTERPRISE_VIEW_TRUST, Permissions::ENTERPRISE_KEEP_PROCEDURES, Permissions::ENTERPRISE_KEEP_CONTINUITY, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::LEGAL_VIEW, Permissions::STRATEGY_VIEW,
    ];

    public function __construct(private AuditLogger $audit, private EntityClock $clock, private Versions $versions) {}

    /**
     * @param  array{kind: string, area: ?string, process: ?string, needs: list<string>, owner_id: int, keeps_months: ?int}  $about
     * @param  array{title: string, summary: ?string, text: ?string, legal_document_id: ?int, steps: list<array{text: string, activity: ?string, is_must: bool}>, because: string}  $said
     *
     * @throws DecisionRefused
     */
    public function begin(LegalEntity $company, array $about, array $said, User $by): EnterpriseProcedure
    {
        return $this->alone($company, function () use ($company, $about, $said, $by): EnterpriseProcedure {
            $this->mayNeed($company, $about['needs'], $about['owner_id'], $by);
            $number = 1 + (int) EnterpriseProcedure::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->max('number');
            $made = EnterpriseProcedure::query()->create($about + ['legal_entity_id' => $company->id, 'number' => $number, 'recorded_by' => $by->id]);
            $this->write($company, $made, $said, $by);

            return $made->refresh();
        });
    }

    /**
     * Another version. An employee or a model may have worded it; whoever puts it here is a person, and answers for it as a writer does.
     *
     * @param  array{0: string, 1: ?string}  $with  who worded it, `person`, `employee` or `model`, and by which name
     *
     * @throws DecisionRefused
     */
    public function draft(LegalEntity $company, int $procedure, array $said, User $by, array $with = [EnterpriseProcedureVersion::PERSON, null]): EnterpriseProcedureVersion
    {
        return $this->alone($company, function () use ($company, $procedure, $said, $by, $with): EnterpriseProcedureVersion {
            $its = $this->open($company, $procedure);
            $its->versions()->where('state', EnterpriseProcedureVersion::DRAFT)->exists() && throw new DecisionRefused('a_draft_is_open', 409);

            return $this->write($company, $its, $said, $by, $with);
        });
    }

    /** @throws DecisionRefused */
    public function change(LegalEntity $company, int $procedure, int $seen, array $said, User $by): EnterpriseProcedureVersion
    {
        return $this->alone($company, function () use ($company, $procedure, $seen, $said, $by): EnterpriseProcedureVersion {
            $draft = $this->open($company, $procedure)->versions()->where('state', EnterpriseProcedureVersion::DRAFT)->lockForUpdate()->first() ?? throw new DecisionRefused('no_draft', 409);
            $draft->lock_version === $seen || throw new DecisionRefused('changed_meanwhile', 409);
            $draft->forceFill($this->said($company, $said, $by) + ['writers' => array_values(array_unique([...$draft->writers, (int) $by->id])), 'lock_version' => $seen + 1])->save();
            $this->audit->log('enterprise.procedure.changed', $draft, [], Written::named($draft), $by);

            return $draft->refresh();
        });
    }

    /**
     * Whom it is for, who answers for it and how long its words are kept. This is no text and holds from now on, for every version.
     * Once a version was agreed, one person may ask more of its readers and not less: with whom it is read somebody else agreed too.
     * To ask less is another version, which opens when somebody else says yes to it.
     *
     * @param  array{area: ?string, process: ?string, needs: list<string>, owner_id: int, keeps_months: ?int}  $about
     *
     * @throws DecisionRefused
     */
    public function about(LegalEntity $company, int $procedure, array $about, User $by): EnterpriseProcedure
    {
        return $this->alone($company, function () use ($company, $procedure, $about, $by): EnterpriseProcedure {
            $its = $this->open($company, $procedure);
            $its->versions()->where('state', EnterpriseProcedureVersion::WAITING)->exists() && throw new DecisionRefused('another_waits', 409);
            $this->mayNeed($company, $about['needs'], $about['owner_id'], $by);
            $before = $its->needs;
            $versions = EnterpriseProcedureVersion::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('enterprise_procedure_id', $its->id)->lockForUpdate()->get();
            $wasAgreed = $versions->contains('state', EnterpriseProcedureVersion::APPROVED);
            $its->fill(['needs' => $wasAgreed ? self::both($before, $about['needs']) : $about['needs']] + $about)->save();
            $versions->each(static fn (EnterpriseProcedureVersion $one) => $one->forceFill(['needs' => $wasAgreed ? self::both($one->needs, $about['needs']) : $about['needs']])->save());
            $this->audit->log('enterprise.procedure.readers_changed', $its, ['needs' => ['from' => $before, 'to' => $its->needs]], ['procedure' => (int) $its->id], $by);
            $this->askLess($company, $its, $versions->firstWhere('state', EnterpriseProcedureVersion::DRAFT), $wasAgreed && array_diff($before, $about['needs']) !== [] ? $about['needs'] : null, $by);

            return $its->refresh();
        });
    }

    /** @throws DecisionRefused */
    public function end(LegalEntity $company, int $procedure, string $lastDay, User $by): void
    {
        $this->alone($company, function () use ($company, $procedure, $lastDay, $by): void {
            $its = $this->open($company, $procedure);
            $its->versions()->where('state', EnterpriseProcedureVersion::WAITING)->exists() && throw new DecisionRefused('another_waits', 409);
            $standing = $its->versions()->inForceOn($this->clock->today($company)->toDateString())->lockForUpdate()->first() ?? throw new DecisionRefused('none_in_force', 409);
            $this->versions->endOn($company, $standing, $lastDay);
            $this->audit->log('enterprise.procedure.ended', $standing, [], Written::named($standing) + ['last_day' => $lastDay], $by);
        });
    }

    /**
     * What a draft asks of its reader once it is agreed. Where there is no draft, the last version that was agreed is written down once more for it.
     *
     * @param  ?list<string>  $then  empty where nothing is taken away
     */
    private function askLess(LegalEntity $company, EnterpriseProcedure $its, ?EnterpriseProcedureVersion $draft, ?array $then, User $by): void
    {
        if ($then === null && $draft?->needs_then === null) {
            return;
        }

        if ($draft === null) {
            $last = $its->versions()->where('state', EnterpriseProcedureVersion::APPROVED)->whereNull('forgotten_at')->first() ?? throw new DecisionRefused('says_nothing');
            $draft = $this->write($company, $its, $last->only(['title', 'summary', 'text', 'legal_document_id', 'steps']) + ['because' => (string) __('enterprise_keep.asks_less')], $by);
        }

        $draft->forceFill(['needs_then' => $then, 'writers' => array_values(array_unique([...$draft->writers, (int) $by->id])), 'lock_version' => $draft->lock_version + 1])->save();
    }

    /**
     * @param  list<string>  $some
     * @param  list<string>  $others
     * @return list<string>
     */
    private static function both(array $some, array $others): array
    {
        return array_values(array_unique([...$some, ...$others]));
    }

    private function open(LegalEntity $company, int $procedure): EnterpriseProcedure
    {
        return EnterpriseProcedure::query()->where('legal_entity_id', $company->id)->lockForUpdate()->find($procedure) ?? throw new DecisionRefused('no_such_procedure', 404);
    }

    /**
     * @param  array<string, mixed>  $said
     * @param  array{0: string, 1: ?string}  $with
     */
    private function write(LegalEntity $company, EnterpriseProcedure $its, array $said, User $by, array $with = [EnterpriseProcedureVersion::PERSON, null]): EnterpriseProcedureVersion
    {
        $made = EnterpriseProcedureVersion::query()->create($this->said($company, $said, $by) + [
            'legal_entity_id' => $company->id, 'enterprise_procedure_id' => $its->id, 'version' => 1 + (int) EnterpriseProcedureVersion::query()->whateverItNeeds()->where('enterprise_procedure_id', $its->id)->max('version'), 'state' => EnterpriseProcedureVersion::DRAFT,
            'needs' => $its->needs, 'written_by' => $by->id, 'writers' => [(int) $by->id], 'drafted_with' => $with[0], 'drafted_by_name' => $with[1],
        ]);
        $this->audit->log('enterprise.procedure.drafted', $made, [], Written::named($made) + ['with' => $with[0]], $by);

        return $made->refresh();
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    private function said(LegalEntity $company, array $said, User $by): array
    {
        $paper = $said['legal_document_id'];
        ($paper === null) !== (trim((string) $said['text']) === '') || throw new DecisionRefused($paper === null ? 'says_nothing' : 'text_or_paper');
        $paper === null || Papers::mustBeSeen($company, [$paper], $by);
        $said['text'] = $paper === null ? $said['text'] : null;

        return $said + ['folded' => PartsOfAText::folded(Words::of($said['title'], $said['summary'], $said['text'], $said['steps'])), 'text_sha256' => $said['text'] === null ? null : hash('sha256', $said['text'])];
    }

    /**
     * Nobody asks of others what they do not hold: they could not read their own any more. The one who answers for it reads it too.
     *
     * @param  list<string>  $needs
     */
    private function mayNeed(LegalEntity $company, array $needs, int $owner, User $by): void
    {
        array_diff($needs, self::MAY_NEED) === [] || throw new DecisionRefused('unknown_right');
        $answers = User::query()->where('is_active', true)->find($owner);

        foreach ([Permissions::ENTERPRISE_VIEW_OPERATIONS, ...$needs] as $right) {
            CompanyAuthority::holdsForEntity($by, $right, (int) $company->id) || throw new DecisionRefused('you_would_not_read_it');
            $answers !== null && CompanyAuthority::holdsForEntity($answers, $right, (int) $company->id) || throw new DecisionRefused('not_for_this_person');
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private function alone(LegalEntity $company, Closure $does): mixed
    {
        return DB::transaction(static function () use ($company, $does): mixed {
            OneAtATime::forAPerson((int) $company->id);

            return $does();
        });
    }
}
