<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Tax\EnabledTaxCategories;
use App\Domain\Tax\TaxCategory;
use App\Models\Approval;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Tax;
use App\Models\TaxCategoryAssignment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How one company's tax is set up changes when a second person agrees: its registration, the lines its
 * return has, the line each of its taxes goes on, and whether its tax reports are offered.
 *
 * What was asked is kept beside what it would replace. Until somebody says yes nothing reads it, and
 * the company is set up as it was.
 */
final readonly class CompanyTaxChanges implements DecisionRule
{
    /** What a request is about: the company's settings, or the line of its return one tax goes on. */
    private const SETTINGS = 'settings';

    private const CATEGORY = 'category';

    /**
     * What waits, and which permission asks for it. A company's standing with the authority is one, and
     * how its tax is divided and shown is another.
     */
    public const ASKED_WITH = [
        'registration_state' => Permissions::TAX_MANAGE_REGISTRATIONS,
        'registered_from' => Permissions::TAX_MANAGE_REGISTRATIONS,
        'registered_until' => Permissions::TAX_MANAGE_REGISTRATIONS,
        'registration_number' => Permissions::TAX_MANAGE_REGISTRATIONS,
        'enabled_categories' => Permissions::TAX_MANAGE_SETTINGS,
        'reports_visible' => Permissions::TAX_MANAGE_SETTINGS,
    ];

    /** What answers a rule that asks whether the company is registered. */
    private const WHETHER_REGISTERED = ['registration_state', 'registered_from', 'registered_until'];

    public function __construct(
        private ApprovalGate $gate,
        private ReadableBooks $books,
        private AuditLogger $audit,
        private ReEvaluation $again,
    ) {}

    /**
     * What these answers would change, and what they would replace.
     *
     * @param  array<string, mixed>  $given
     * @return array{from: array<string, mixed>, to: array<string, mixed>}
     */
    public static function difference(CompanyTaxSetting $settings, array $given): array
    {
        [$from, $to] = [[], []];

        foreach (array_keys(array_intersect_key(self::ASKED_WITH, $given)) as $field) {
            [$now, $then] = [self::plain($field, $settings->getAttribute($field)), self::plain($field, $given[$field])];

            if ($now !== $then) {
                [$from[$field], $to[$field]] = [$now, $then];
            }
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * Ask for a change of a company's settings.
     *
     * @param  array{from: array<string, mixed>, to: array<string, mixed>}  $difference
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function ask(int $companyId, array $difference, User $by): array
    {
        return $this->raise($companyId, Company::class, $companyId, [
            'about' => self::SETTINGS, 'company_id' => $companyId, 'tax_id' => null, ...$difference,
        ], $by);
    }

    /**
     * Ask for one tax to go on another line of the return, or on none.
     *
     * @return array{0: ?Approval, 1: list<string>} nothing and no problem where it is there already
     */
    public function askForTheLine(Tax $tax, ?string $category, ?string $note, User $by): array
    {
        $from = self::lineOf($tax);
        $asked = [
            'about' => self::CATEGORY, 'company_id' => (int) $tax->company_id, 'tax_id' => (int) $tax->id, 'tax' => (string) $tax->name,
            'from' => ['category' => $from], 'to' => ['category' => $category], 'note' => $note,
        ];

        if ($from !== $category) {
            return $this->raise((int) $tax->company_id, Tax::class, (int) $tax->id, $asked, $by);
        }
        if ($category !== null) {
            // It stays on its line and only the note beside it is another.
            $this->putOnTheLine($asked, (int) $by->id, $by, []);
        }

        return [null, []];
    }

    /**
     * @param  list<int>  $companyIds
     * @return Collection<int, Approval> what waits at these companies, the latest first
     */
    public function waitingAt(array $companyIds): Collection
    {
        // A page of settings lists every company its reader holds, and a request is read under the ones they chose.
        return $this->books->opened(null, static fn (): Collection => Approval::query()->pending()->forOperation(ApprovalOperation::TAX_SETTINGS_CHANGE)
            ->whereIn('company_id', $companyIds)->with('requester:id,name')->orderByDesc('id')->get());
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $asked = (array) $request->payload;

        return $decision !== Approval::APPROVED || $this->standsAsItDid($asked) ? [] : [WaitingChange::MOVED_SINCE];
    }

    public function decided(Approval $decided, User $by): void
    {
        if (! $decided->isApproved()) {
            return;
        }

        $asked = (array) $decided->payload;
        $author = (int) $decided->requested_by;
        $with = ['approval_id' => (int) $decided->id, 'asked_by' => $author];
        $this->gate->consume(ApprovalOperation::TAX_SETTINGS_CHANGE, (int) $decided->id, $by, $asked, $asked['about'] === self::CATEGORY ? 'tax:'.$asked['tax_id'] : 'company:'.$asked['company_id']);

        if ($asked['about'] === self::CATEGORY) {
            $this->putOnTheLine($asked, $author, $by, $with);

            return;
        }

        $this->write((int) $asked['company_id'], (array) $asked['to'], $author, $by, $with);
    }

    /**
     * Write it down. Called at once only for what waits for nobody, which is the note.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $with  what the trail says besides
     */
    public function write(int $companyId, array $values, int $author, User $by, array $with = []): void
    {
        $settings = CompanyTaxSetting::query()->firstOrNew(['company_id' => $companyId], ['registration_state' => CompanyTaxSetting::UNKNOWN, 'reports_visible' => true]);
        $before = $settings->getAttributes();
        $settings->fill([...$values, 'company_id' => $companyId, 'updated_by_user_id' => $author])->save();

        $this->audit->log('tax.settings.updated', $settings, ['before' => $before, 'after' => $settings->getAttributes()], $with, $by, $companyId);

        if ($settings->wasRecentlyCreated ? $settings->registration_state !== CompanyTaxSetting::UNKNOWN : $settings->wasChanged(self::WHETHER_REGISTERED)) {
            $this->again->afterTaxSettings($companyId, $by);
        }
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  array<string, mixed>  $with
     */
    private function putOnTheLine(array $asked, int $author, User $by, array $with): void
    {
        $company = (int) $asked['company_id'];
        $category = $asked['to']['category'];

        if ($category === null) {
            TaxCategoryAssignment::query()->where('tax_id', $asked['tax_id'])->delete();
            KpiCacheVersion::bump();
            $this->audit->log('tax.category.cleared', $this->taxOf($asked), [], $with, $by, $company);

            return;
        }

        $assignment = TaxCategoryAssignment::query()->updateOrCreate(['tax_id' => $asked['tax_id']], [
            'company_id' => $company, 'category' => $category, 'note' => $asked['note'], 'assigned_by_user_id' => $author,
        ]);
        $this->audit->log('tax.category.assigned', $assignment, ['tax' => $asked['tax'], 'category' => $category], $with, $by, $company);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{0: ?Approval, 1: list<string>}
     */
    private function raise(int $companyId, string $kind, int $id, array $asked, User $by): array
    {
        return DB::transaction(function () use ($companyId, $kind, $id, $asked, $by): array {
            // Two people asking for one thing at once are taken one after the other.
            Company::query()->whereKey($companyId)->lockForUpdate()->first(['id']);

            if ($this->waitingAt([$companyId])->contains(static fn (Approval $one): bool => $one->subject_type === $kind && (int) $one->subject_id === $id)) {
                return [null, [WaitingChange::ALREADY_WAITING]];
            }

            return $this->gate->request(ApprovalOperation::TAX_SETTINGS_CHANGE, $by, $asked, companyId: $companyId, subjectType: $kind, subjectId: $id);
        });
    }

    /** @param array<string, mixed> $asked */
    private function standsAsItDid(array $asked): bool
    {
        $settings = CompanyTaxSetting::forCompany((int) $asked['company_id']);

        if ($asked['about'] === self::SETTINGS) {
            return WaitingChange::same(self::difference($settings, (array) $asked['to'])['from'], (array) $asked['from']);
        }

        $tax = $this->taxOf($asked);
        $category = $asked['to']['category'];

        return $tax !== null && self::lineOf($tax) === $asked['from']['category']
            && ($category === null || in_array($category, EnabledTaxCategories::narrow(TaxCategory::candidatesFor($tax->classification), $settings), true));
    }

    /** @param array<string, mixed> $asked */
    private function taxOf(array $asked): ?Tax
    {
        return $this->books->opened([(int) $asked['company_id']], static fn (): ?Tax => Tax::query()->find($asked['tax_id']));
    }

    private static function lineOf(Tax $tax): ?string
    {
        return TaxCategoryAssignment::query()->where('tax_id', $tax->id)->value('category');
    }

    /** One answer as it is compared and kept: a day as a day, a blank as nothing, and every line where none was left out. */
    private static function plain(string $field, mixed $value): mixed
    {
        return match (true) {
            $field === 'reports_visible' => (bool) $value,
            // No list at all means every line, which is also what the page shows for it.
            $field === 'enabled_categories' => array_values(array_intersect(TaxCategory::ALL, is_array($value) && $value !== [] ? $value : TaxCategory::ALL)),
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_string($value) => trim($value) === '' ? null : trim($value),
            default => $value,
        };
    }
}
