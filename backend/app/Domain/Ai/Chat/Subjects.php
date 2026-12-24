<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Legal\Workspace\ContractReading;
use App\Domain\Legal\Workspace\DocumentReading;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Models\AiMessageSource;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Collection;

/**
 * Turning "the reader is on the product screen for id 412" into something the server believes.
 *
 * The client sends a kind, an id, and the filter it was reading under. None of that is taken
 * at face value. The kind has to be one this list names. The record is fetched through the same model
 * the module uses, so the global company scope applies and a record outside the reader's
 * companies simply is not found. The permission that guards the module is checked here too,
 * because a company grant is not a permission: a reader may have the company and still not be
 * allowed to open its customers.
 *
 * The label is then read off the record. The client's own caption is never used, so a question
 * cannot arrive with somebody else's customer name attached to a record this reader may see.
 *
 * Refusal is uniform. "No such kind", "not your company" and "not your permission" all come
 * back as the same sentence, because a message that distinguishes them lets anyone walk the id
 * space and learn which records exist.
 */
final class Subjects
{
    /** Which permission each kind's own module sits behind. */
    private const GUARDS = [
        AskedAbout::PRODUCT => Permissions::PRODUCTS_VIEW,
        AskedAbout::CUSTOMER => Permissions::SALES_VIEW_CUSTOMERS,
        AskedAbout::SUPPLIER => Permissions::PURCHASES_VIEW,
        AskedAbout::ORDER => Permissions::SALES_VIEW_ORDER_DETAIL,
        AskedAbout::INVOICE => Permissions::FINANCE_VIEW,
        AskedAbout::DASHBOARD => Permissions::DASHBOARD_VIEW,
        AskedAbout::REPORT => Permissions::REPORTS_VIEW,
        // A metric carries its own permission in the registry, which is narrower than any
        // module's: gross margin is behind finance.view_profit wherever it is read.
        AskedAbout::METRIC => Permissions::DASHBOARD_VIEW,
        AskedAbout::LEGAL_ENTITY => Permissions::LEGAL_VIEW,
        AskedAbout::AGREEMENT => Permissions::LEGAL_VIEW,
        AskedAbout::STRATEGY_COMPANY => Permissions::STRATEGY_USE_AI,
    ];

    private const MAX_RANGE_DAYS = 1830;

    public function __construct(private readonly ContractReading $contracts, private readonly DocumentReading $documents) {}

    /**
     * Whether this reader could ask about this kind at all.
     *
     * Used by the capabilities endpoint so a client never draws an "Analyse this" button on a
     * module the reader cannot open. It is a courtesy, not the check: `resolve()` runs the
     * same test again on every question, because a client is free to send whatever it likes
     * and permissions can change between one request and the next.
     */
    public static function readableBy(User $user, string $kind): bool
    {
        return isset(self::GUARDS[$kind]) && $user->hasPermission(self::GUARDS[$kind]);
    }

    /**
     * @param  array<string, mixed>  $raw  the `context` object as it arrived
     *
     * @throws SubjectRefused when the reader cannot open what they say they are looking at
     */
    public function resolve(array $raw, User $user, CompanyContext $companies): AskedAbout
    {
        $kind = is_string($raw['kind'] ?? null) ? $raw['kind'] : '';

        if (! in_array($kind, AskedAbout::kinds(), true)) {
            throw new SubjectRefused('unknown kind');
        }

        if (! $user->hasPermission(self::GUARDS[$kind])) {
            throw new SubjectRefused('not permitted');
        }

        $id = isset($raw['id']) && $raw['id'] !== '' ? (string) $raw['id'] : null;
        [$label, $reference] = $this->identify($kind, $id, $user);
        $entity = match ($kind) {
            AskedAbout::LEGAL_ENTITY, AskedAbout::STRATEGY_COMPANY => (int) $id,
            AskedAbout::AGREEMENT => (int) $this->contracts->find((int) $id)?->legal_entity_id,
            default => null,
        };

        return new AskedAbout(
            kind: $kind,
            id: $id,
            label: $label,
            reference: $reference,
            // Not the companies the client asked for: the ones the middleware already
            // resolved from this reader's own grants, for this request. And of those only the ones
            // behind the legal entity, where it is one's record: the others are somebody else.
            companyIds: $entity === null ? $companies->ids() : array_values(array_intersect($companies->ids(), CompanyAuthority::companiesBehind($entity))),
            range: $this->range($raw),
            currency: $this->currency($raw),
            taxPresentation: $this->tax($raw),
            names: $id === null ? [] : $this->namedIn($kind, $id),
            legalEntityId: $entity,
        );
    }

    /**
     * Everybody a record names besides its own label: a contract's other side, whom the reader will
     * call by name in the question however carefully the label does not.
     *
     * @return list<array{kind: string, id: int|string, name: ?string}>
     */
    public function namedIn(string $kind, string $id): array
    {
        $arabic = app()->getLocale() === 'ar';

        if (in_array($kind, [AskedAbout::LEGAL_ENTITY, AskedAbout::STRATEGY_COMPANY], true)) {
            // Both spellings, because a reader writes whichever their keyboard is in.
            return LegalGround::identities(LegalEntity::query()->whereKey((int) $id)->get(), $arabic);
        }

        $contract = $kind === AskedAbout::AGREEMENT ? $this->contracts->find((int) $id) : null;

        return $contract === null ? [] : $this->documents->namedIn($contract, $arabic);
    }

    /**
     * Everybody the legal records behind an answer concern: the entity each belongs to, and whoever a
     * paper among them names. The answer calls them by name, and the citation does not.
     *
     * @param  Collection<int, AiMessageSource>  $cited
     * @return list<array{kind: string, id: int|string, name: ?string}>
     */
    public function namedBehind(Collection $cited): array
    {
        $entities = $cited->pluck('legal_entity_id')->filter()->unique()->values()->all();
        $papers = $cited->where('kind', 'legal_document')->pluck('record_id')->filter()->map(intval(...))->unique()->values()->all();

        return [
            ...($entities === [] ? [] : LegalGround::identities(LegalEntity::query()->whereKey($entities)->orderBy('id')->get(), app()->getLocale() === 'ar')),
            ...$this->documents->partiesOf($papers),
        ];
    }

    /**
     * The record's own name, or a refusal.
     *
     * @return array{string, ?string} label and reference
     */
    private function identify(string $kind, ?string $id, User $user): array
    {
        if ($kind === AskedAbout::DASHBOARD) {
            // The one subject with no record behind it: the reader is looking at their own
            // dashboard, whatever that resolves to today.
            return ['the dashboard', null];
        }

        if ($id === null) {
            throw new SubjectRefused('no id');
        }

        return match ($kind) {
            AskedAbout::METRIC => $this->metric($id, $user),
            AskedAbout::REPORT => $this->report($id, $user),
            AskedAbout::PRODUCT => $this->product($id),
            AskedAbout::CUSTOMER => $this->partner($id, customer: true),
            AskedAbout::SUPPLIER => $this->partner($id, customer: false),
            AskedAbout::ORDER => $this->order($id),
            AskedAbout::INVOICE => $this->invoice($id),
            AskedAbout::LEGAL_ENTITY => $this->legalEntity($id),
            AskedAbout::AGREEMENT => $this->agreement($id),
            AskedAbout::STRATEGY_COMPANY => $this->companyOfTheCenter($id, $user),
            default => throw new SubjectRefused('unknown kind'),
        };
    }

    /** @return array{string, ?string} */
    private function metric(string $id, User $user): array
    {
        // readableBy() refuses a ratio whose components the reader may not see, which is the
        // behaviour the modules already have: gross margin is gross profit in another shape.
        if (MetricRegistry::readableBy($user, [$id]) === []) {
            throw new SubjectRefused('no such metric');
        }

        $metric = MetricRegistry::get($id);

        return [$metric->label, $metric->id];
    }

    /** @return array{string, ?string} */
    private function report(string $id, User $user): array
    {
        if (! ReportCatalogue::has($id) || ! array_key_exists($id, ReportCatalogue::permitted($user))) {
            throw new SubjectRefused('no such report');
        }

        return [ReportCatalogue::get($id)->label, $id];
    }

    /** @return array{string, ?string} */
    private function product(string $id): array
    {
        $product = Product::query()->find($this->numeric($id));

        if ($product === null) {
            throw new SubjectRefused('no such product');
        }

        return [(string) $product->name, $product->default_code === null ? null : (string) $product->default_code];
    }

    /** @return array{string, ?string} */
    private function partner(string $id, bool $customer): array
    {
        $partner = Partner::query()
            ->when($customer, static fn ($q) => $q->where('is_customer', true))
            ->when(! $customer, static fn ($q) => $q->where('is_supplier', true))
            ->find($this->numeric($id));

        if ($partner === null) {
            throw new SubjectRefused('no such partner');
        }

        return [(string) ($partner->display_name ?: $partner->name), null];
    }

    /** @return array{string, ?string} */
    private function order(string $id): array
    {
        $order = SalesOrder::query()->find($this->numeric($id));

        if ($order === null) {
            throw new SubjectRefused('no such order');
        }

        return [(string) $order->partner_name, (string) $order->name];
    }

    /** @return array{string, ?string} */
    private function invoice(string $id): array
    {
        $invoice = Invoice::query()->find($this->numeric($id));

        if ($invoice === null) {
            throw new SubjectRefused('no such invoice');
        }

        return [(string) $invoice->partner_name, (string) $invoice->name];
    }

    /** @return array{string, ?string} */
    private function legalEntity(string $id): array
    {
        $entity = LegalEntity::query()->find($this->numeric($id));

        if ($entity === null) {
            throw new SubjectRefused('no such legal entity');
        }

        return [$entity->displayName(), null];
    }

    /**
     * As the center itself is entered: whoever holds every book of the company, and only while the center is on for it.
     *
     * @return array{string, ?string}
     */
    private function companyOfTheCenter(string $id, User $user): array
    {
        $number = $this->numeric($id);

        if (! $user->hasPermission(Permissions::STRATEGY_VIEW) || CompaniesInReach::whyNot($user, $number) !== null || ! app(StrategySwitch::class)->isOnFor($number)) {
            throw new SubjectRefused('no such company in the center');
        }

        return $this->legalEntity($id);
    }

    /**
     * By its number, never by its title: whoever filed it typed that, and it names the other side as
     * often as not. A paper the reader may not open, and one that is privileged, are no subject.
     *
     * @return array{string, ?string}
     */
    private function agreement(string $id): array
    {
        $document = $this->contracts->find($this->numeric($id));

        if ($document === null || in_array($this->contracts->refusal($document), [ContractReading::PRIVILEGED, ContractReading::NOT_A_CONTRACT], true)) {
            throw new SubjectRefused('no such contract');
        }

        return ['#'.$document->id, 'document_id '.$document->id];
    }

    private function numeric(string $id): int
    {
        if (! ctype_digit($id)) {
            throw new SubjectRefused('not an id');
        }

        return (int) $id;
    }

    /** @param array<string, mixed> $raw */
    private function range(array $raw): DateRange
    {
        $window = is_array($raw['range'] ?? null) ? $raw['range'] : [];
        $preset = is_string($window['preset'] ?? null) ? $window['preset'] : 'last_30_days';

        if ($preset !== 'custom') {
            if (! in_array($preset, DateRange::presets(), true)) {
                throw new SubjectRefused('no such period');
            }

            return DateRange::preset($preset);
        }

        try {
            $range = DateRange::of(
                CarbonImmutable::parse((string) ($window['start'] ?? '')),
                CarbonImmutable::parse((string) ($window['end'] ?? '')),
                'custom',
            );
        } catch (InvalidFormatException) {
            throw new SubjectRefused('unreadable period');
        }

        if ($range->days() > self::MAX_RANGE_DAYS) {
            // The same ceiling the analytics endpoints use. A question about a decade is a
            // question nothing can answer inside a request.
            throw new SubjectRefused('period too long');
        }

        return $range;
    }

    /** @param array<string, mixed> $raw */
    private function currency(array $raw): ?string
    {
        $code = $raw['currency'] ?? null;

        if (! is_string($code) || $code === '') {
            return null;
        }

        if (! preg_match('/^[A-Za-z]{3}$/', $code)) {
            throw new SubjectRefused('not a currency');
        }

        return strtoupper($code);
    }

    /** @param array<string, mixed> $raw */
    private function tax(array $raw): string
    {
        $mode = $raw['tax'] ?? TaxPresentation::EXCLUDING;

        if (! is_string($mode) || ! TaxPresentation::valid($mode)) {
            throw new SubjectRefused('no such tax basis');
        }

        return $mode;
    }
}
