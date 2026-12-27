<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Life\Moves;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Life\Proof;
use App\Domain\Connect\Life\Spending;
use App\Domain\Connect\Life\StorageDesk;
use App\Domain\Connect\Life\Versions;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Enterprise\Connecting\BuilderTold;
use App\Domain\Enterprise\Connecting\StepsOfConnecting;
use App\Models\ConnectAccount;
use App\Models\ConnectBudget;
use App\Models\ConnectChange;
use App\Models\ConnectEvidence;
use App\Models\User;
use Brick\Math\BigDecimal;

/** What stands around an account, as somebody reads it who decides what becomes of it. */
final readonly class LifeOfAnAccount
{
    public function __construct(private AccountDesk $desk, private Proof $proof, private Moves $moves, private Versions $versions, private Spending $spending, private StorageDesk $storages, private StepsOfConnecting $steps, private BuilderTold $words) {}

    /** @return array<string, mixed> */
    public function of(ConnectAccount $account, User $reader): array
    {
        $manifest = $this->manifestOf($account);
        $retired = $this->desk->retired($account);
        $mayConnect = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_CONNECT, (int) $account->legal_entity_id);
        $mayAllow = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_APPROVE_CONNECTORS, (int) $account->legal_entity_id);
        $newer = $account->isOver() ? null : $this->versions->newer($account);
        $tested = $this->lastTested($account, $manifest);
        $isOpen = $mayConnect && ! $account->isOver();
        $proofs = ConnectEvidence::query()->where('connect_account_id', $account->id)->with('confirmer:id,name')->orderByDesc('id')->limit(20)->get();

        return [
            'id' => (int) $account->id, 'state' => $account->state, 'lock_version' => (int) $account->lock_version, 'proven_at' => $account->proven_at,
            // From a name to an account that is read: what is done, what that proves, and what comes next.
            'steps' => $this->steps->of($account, $manifest),
            'version' => ['runs_on' => $account->manifest_version, 'before' => $account->version_before, 'newer' => $newer?->version],
            'rights_beyond' => $mayConnect ? $this->moves->beyond($account) : [],
            'tested' => $tested === null ? null : ['change' => (int) $tested->id, 'at' => $tested->at, 'dataset' => $tested->facts['dataset'], 'rows' => $tested->facts['rows']],
            'proofs' => $proofs->map(static fn (ConnectEvidence $one): array => ['kind' => $one->kind, 'dataset' => $one->dataset, 'version' => $one->manifest_version, 'rows' => $one->rows, 'at' => $one->seen_at, 'by' => $one->confirmer?->name, 'is_of_this_version' => $one->manifest_digest === $manifest?->digest()])->all(),
            'connector_retired' => $retired === null ? null : ['why' => $retired->told['retired']['en'], 'why_ar' => $retired->told['retired']['ar'], 'goes_on_with' => $retired->leadsTo()],
            'storages' => $mayConnect ? $this->storages->of($account) : [],
            'budget' => $manifest === null ? null : $this->budget($account),
            'at_the_provider' => $this->whatIsLeftToDoThere($account),
            'may' => array_keys(array_filter([
                ...array_fill_keys($mayConnect ? self::movesOf($account, $manifest) : [], true),
                'decide_storage' => $isOpen && $this->storages->of($account) !== [],
                'move_version' => $isOpen && $newer !== null,
                'confirm_proof' => $isOpen && $tested !== null && $this->proof->whyNotSaidBy($reader, $account, $tested) === null,
                'allow_rights' => $mayAllow && $account->state_why === 'right_beyond',
                'take_diagnosis' => $mayConnect,
            ])),
        ];
    }

    /**
     * What may be done with it where it stands, for whoever may connect. Asked once more, with the row held, when it is done.
     *
     * @return list<string>
     */
    public static function movesOf(ConnectAccount $account, ?Manifest $manifest): array
    {
        $isGiven = in_array($account->state, [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE], true);
        $isTyped = $manifest !== null && $manifest->secrets() !== [];

        return array_keys(array_filter([
            'test' => $isGiven,
            'activate' => $account->state === ConnectAccount::TESTED && $account->proven_at !== null,
            'pause' => in_array($account->state, [ConnectAccount::TESTED, ConnectAccount::ACTIVE], true),
            'resume' => $account->state === ConnectAccount::PAUSED,
            'rotate' => $isTyped && ($isGiven || $account->state === ConnectAccount::PAUSED),
            'renew' => $account->state === ConnectAccount::NEEDS_AUTHORITY && ($isTyped || isset($manifest?->auth['consent'])),
            'back_version' => ! $account->isOver() && $account->version_before !== null,
            'set_budget' => ! $account->isOver() && ($manifest?->costs() ?? []) !== [],
            'disconnect' => ! $account->isOver(),
            'retire' => ! $account->isOver() && $manifest?->whyRetired() !== null,
        ]));
    }

    /**
     * What a page showed. The rows themselves only where the source is of the company that holds the account and the reader
     * may see facts of that kind; otherwise how many they are.
     *
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public function page(ConnectAccount $account, array $page, User $reader): array
    {
        // In the words the pages of written connectors have for a page that was tried.
        $told = $this->words->preview($page);
        $told = ['dataset' => $page['dataset'], 'dataset_label' => $told['dataset']['label']] + $told;

        return $this->proof->isShownTo($reader, $account, $page['source'], $page['dataset']) ? $told : ['rows' => [], 'refused' => [], 'rows_not_shown' => true] + $told;
    }

    /** @return array<string, mixed> */
    public function budget(ConnectAccount $account): array
    {
        $costs = $this->manifestOf($account)?->costs() ?? [];
        $all = ConnectBudget::query()->where('connect_account_id', $account->id)->with(['proposer:id,name', 'approver:id,name'])->orderByDesc('id')->limit(10)->get();
        $now = $this->spending->inForce($account);
        $currency = $costs['each']['currency'] ?? ($now === null ? null : trim($now->currency));
        $spent = $currency === null ? null : $this->spending->thisMonth($account, $currency);
        $told = static fn (ConnectBudget $one): array => ['id' => (int) $one->id, 'state' => $one->state, 'amount' => (string) $one->amount, 'currency' => trim($one->currency), 'why' => $one->why, 'proposed_by' => $one->proposer?->name, 'proposed_at' => $one->proposed_at, 'approved_by' => $one->approver?->name, 'approved_at' => $one->approved_at, 'approval_id' => $one->approval_id, 'ended_at' => $one->ended_at];

        return [
            'costs' => $costs !== [], 'price' => $costs['each'] ?? null, 'says' => $costs['en'] ?? null, 'says_ar' => $costs['ar'] ?? null,
            'in_force' => $now === null ? null : $told($now), 'waits' => ($waits = $all->firstWhere('state', ConnectBudget::PROPOSED)) === null ? null : $told($waits), 'before' => $all->whereNotIn('state', [ConnectBudget::PROPOSED, ConnectBudget::APPROVED])->map($told)->values()->all(),
            // Worked out here from the price a question has, and never what the provider bills.
            'this_month' => $currency === null ? null : ['worked_out' => true, 'currency' => $currency, 'questions' => (int) ($spent->questions ?? 0), 'spent' => self::asWritten($spent->amount ?? 0), 'left' => $now === null ? null : self::asWritten(BigDecimal::of($now->amount)->minus($spent->amount ?? 0))],
        ];
    }

    /** @return array{en: string, ar: string} that the right is ended there as well, which nobody but a person can do */
    public function whatIsLeftToDoThere(ConnectAccount $account): array
    {
        $how = $this->manifestOf($account)?->auth['how'] ?? [];
        $names = $this->manifestOf($account)?->names ?? ['en' => $account->provider, 'ar' => $account->provider];
        $said = static fn (string $language): string => trim(__('enterprise_wire.life.at_the_provider', ['provider' => $names[$language] ?? $account->provider], $language).' '.(isset($how[$language]) ? __('enterprise_wire.life.it_was_given', ['how' => $how[$language]], $language) : ''));

        return ['en' => $said('en'), 'ar' => $said('ar')];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function because(string $problem): array
    {
        $word = NotSo::word($problem);

        return ['code' => $problem, 'en' => (string) __("enterprise_wire.problems.{$word}", locale: 'en'), 'ar' => (string) __("enterprise_wire.problems.{$word}", locale: 'ar')];
    }

    /** The last page somebody asked for of the account as it is now, as long as it can still be said that it was right. */
    private function lastTested(ConnectAccount $account, ?Manifest $manifest): ?ConnectChange
    {
        $last = ConnectChange::query()->where('connect_account_id', $account->id)->where('what', 'tested')->orderByDesc('id')->first();

        return $manifest !== null && $last !== null && $this->proof->whyOver($account, $last) === null ? $last : null;
    }

    /** An account whose connector is gone still has to be ended by somebody. */
    private function manifestOf(ConnectAccount $account): ?Manifest
    {
        try {
            return $this->desk->manifestOf($account);
        } catch (NotSo) {
            return null;
        }
    }

    /** A question may cost a part of a cent: the places it has are said, and two at the least. */
    private static function asWritten(BigDecimal|string|int $amount): string
    {
        $bare = BigDecimal::of($amount)->strippedOfTrailingZeros();

        return (string) $bare->toScale(max(2, $bare->getScale()));
    }
}
