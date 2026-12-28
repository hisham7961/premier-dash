<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Support\PeriodName;
use App\Domain\Support\ReadOnce;
use App\Models\Company;
use App\Models\Currency;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whose books are a legal entity's, and what currency they add up in.
 *
 * Two questions every figure about an entity has to answer before it adds anything, and the
 * owner's standing instruction is that there are to be no duplicate systems. A second copy of
 * *which companies count* is a bad thing to have two of: the copies drift, one starts counting a
 * company the other excludes, and the symptom is two screens disagreeing about a business's
 * turnover with nothing in either to say why. Extracted from {@see TaxPosition}
 * when {@see DerivedFigures} needed the same two answers.
 *
 * ## Only verified links count
 *
 * A proposed link is somebody — or something — saying a company *probably* belongs to this
 * entity. Attributing turnover on a probably is how a figure becomes evidence in the wrong file,
 * and a registration threshold decided that way is an obligation asserted about the wrong
 * business. The count left out for that reason travels with every answer, because a figure over
 * three of five companies that does not say so will be read as covering all five.
 */
final class EntityBooks
{
    /** Said where a reader can ask for one company's books instead. */
    public const CHOOSE_ONE = 'choose';

    /** Said where every company's own amount stands beside the missing total. */
    public const EACH_IS_LISTED = 'listed';

    /** Said where the question is about all of the books, so that no one of them answers it. */
    public const READ_APART = 'apart';

    /** Invoices, bills and credit notes, which need their lines and their tax lines with them. */
    public const DOCUMENTS = 'documents';

    public const PAYMENTS = 'payments';

    /** The lines of every entry, which is where an expense is that no supplier invoiced. */
    public const LEDGER = 'ledger';

    public const PURCHASE_ORDERS = 'purchase_orders';

    public const SUBSCRIPTIONS = 'subscriptions';

    /** What is read from Odoo before each is whole. The first is the record itself, and its table. */
    private const READ_IN = [
        self::DOCUMENTS => ['invoices', 'invoice_items', 'invoice_taxes'],
        self::PAYMENTS => ['payments'],
        self::LEDGER => ['ledger_lines'],
        self::PURCHASE_ORDERS => ['purchase_orders', 'purchase_order_lines'],
        self::SUBSCRIPTIONS => ['sales_orders', 'subscription_plans'],
    ];

    /** The table of a record whose reading goes by another name. */
    private const KEPT_IN = [self::LEDGER => 'accounting_entry_lines'];

    private const CALLED = [
        self::DOCUMENTS => ['en' => 'Sales and purchase documents', 'ar' => 'مستندات البيع والشراء'],
        self::PAYMENTS => ['en' => 'Payments', 'ar' => 'المدفوعات'],
        self::LEDGER => ['en' => 'Accounting entries', 'ar' => 'القيود المحاسبية'],
        self::PURCHASE_ORDERS => ['en' => 'Purchase orders', 'ar' => 'أوامر الشراء'],
        self::SUBSCRIPTIONS => ['en' => 'Sales orders and subscriptions', 'ar' => 'أوامر البيع والاشتراكات'],
    ];

    /**
     * The companies whose books are this entity's, and only those.
     *
     * @return list<int>
     */
    public static function verifiedCompanies(LegalEntity $entity): array
    {
        return ReadOnce::of('companies of '.$entity->id, static fn (): array => DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', 'verified')
            ->distinct()
            ->pluck('company_id')
            ->map(intval(...))
            ->values()
            ->all());
    }

    /** One of those companies, for what their currency was worth on a day; null where there is none. */
    public static function anyOf(LegalEntity $entity): ?Company
    {
        return Company::query()->find(self::verifiedCompanies($entity)[0] ?? null);
    }

    /** Linked but not verified: counted, named as excluded, and never summed. */
    public static function proposedCompanyCount(LegalEntity $entity): int
    {
        return ReadOnce::of('how many companies are proposed for '.$entity->id, static fn (): int => DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', 'proposed')
            ->distinct()
            ->count('company_id'));
    }

    /**
     * The set of books meant: a company confirmed as this entity's, or where none is named its own. It has
     * those where it is formed and no company on Odoo is confirmed as its. Null where there is no such set.
     *
     * Whether a reader may open them is asked of `ReadableBooks::chosen()`.
     *
     * @param  int|string|null  $companyId  as a request gave it
     */
    public static function named(LegalEntity $entity, int|string|null $companyId): Company|LegalEntity|null
    {
        $companies = self::verifiedCompanies($entity);

        return match (true) {
            $companyId !== null => in_array((int) $companyId, $companies, true) ? Company::query()->find((int) $companyId) : null,
            default => $companies === [] && ! $entity->isPlanned() ? $entity : null,
        };
    }

    /** What one set of books is kept in, or null where a company never said and its entries are in several. */
    public static function currencyOf(Company|LegalEntity $whose): ?string
    {
        return $whose instanceof LegalEntity ? OwnBooks::currencyOf($whose) : strtoupper((string) $whose->currency_code);
    }

    /**
     * What a currency typed about this entity has to be: one that an Odoo account here has, or the one its
     * own books are kept in. A company that is not on Odoo may keep them in one that no account has.
     *
     * @return list<mixed>
     */
    public static function currencyRules(LegalEntity $entity): array
    {
        $own = OwnBooks::currencyOf($entity);

        return array_map(static fn (mixed $rule): mixed => $rule instanceof Closure
            ? static function (string $attribute, mixed $value, Closure $fail) use ($rule, $own): void {
                if ($own === null || mb_strtoupper((string) $value) !== $own) {
                    $rule($attribute, $value, $fail);
                }
            } : $rule, Currency::codeRules());
    }

    /**
     * How an answer names one set of books. Those an entity keeps itself have no number, and a request for
     * them names no company.
     *
     * @return array{id: ?int, name: string, name_ar: string, currency: ?string}
     */
    public static function told(Company|LegalEntity $whose): array
    {
        return [
            'id' => $whose instanceof Company ? (int) $whose->id : null,
            'name' => $whose->displayName(),
            'name_ar' => $whose->displayName('ar'),
            'currency' => self::currencyOf($whose),
        ];
    }

    /**
     * The currency a figure about this entity is stated in, or null where there is no one answer.
     *
     * The entity's own functional currency where it declares one — a legal entity files in the
     * currency of its jurisdiction, not in whichever currency its Odoo company happens to keep
     * books in. Where it declares none, the company currency of its companies, but **only if they
     * agree**: adding dinars to dirhams because both are "the company currency" is the error this
     * falls back through rather than into. An entity that is not on Odoo and brought in its own entries
     * has the one currency those are in.
     *
     * @param  list<int>  $companies
     */
    public static function currencyFor(LegalEntity $entity, array $companies): ?string
    {
        $declared = $entity->functional_currency;

        if (is_string($declared) && $declared !== '') {
            return strtoupper($declared);
        }

        if ($companies === []) {
            return OwnBooks::currencyOf($entity);
        }

        $currencies = ReadOnce::of('currencies of companies '.implode(',', $companies), static fn (): Collection => DB::table('companies')
            ->whereIn('id', $companies)
            ->distinct()
            ->pluck('currency_code')
            ->filter()
            ->map(static fn ($code): string => strtoupper((string) $code))
            ->unique()
            ->values());

        return $currencies->count() === 1 ? (string) $currencies->first() : null;
    }

    /**
     * Why there is no one currency to say something in, where {@see self::currencyFor()} names none.
     *
     * @param  list<int>  $companies
     * @return array{en: string, ar: string}
     */
    public static function whyNoCurrency(LegalEntity $entity, array $companies): array
    {
        $why = 'legal.no_one_currency.'.match (true) {
            $companies !== [] => 'of_its_companies',
            OwnBooks::areKept($entity) => 'of_its_own_entries',
            default => 'no_books',
        };

        return ['en' => (string) __($why, [], 'en'), 'ar' => (string) __($why, [], 'ar')];
    }

    /**
     * Whose exchange rates turn an amount into `$currency`, or null where there is no company.
     *
     * Odoo keeps its rates per company, so a rate asked for on nobody's behalf is found only on a
     * database that shares them. A company keeping its books in that currency comes first: its
     * rates are stated against it.
     *
     * @param  list<int>  $companies
     */
    public static function ratesOf(array $companies, string $currency): ?int
    {
        if ($companies === []) {
            return null;
        }

        $id = ReadOnce::of('whose rates of '.$currency.' among companies '.implode(',', $companies), static fn (): mixed => DB::table('companies')
            ->whereIn('id', $companies)
            ->orderByRaw('case when upper(currency_code) = ? then 0 else 1 end', [strtoupper($currency)])
            ->orderBy('sequence')
            ->orderBy('id')
            ->value('id'));

        return $id === null ? null : (int) $id;
    }

    /**
     * The Odoo accounts these companies' books come from. Figures out of two of them are never added:
     * nothing says that a record in one is not also in the other.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public static function connectionsOf(array $companies): array
    {
        return ReadOnce::of('accounts of companies '.implode(',', $companies), static fn (): array => DB::table('companies')
            ->whereIn('id', $companies)->whereNotNull('odoo_connection_id')
            ->distinct()->orderBy('odoo_connection_id')->pluck('odoo_connection_id')
            ->map(static fn ($id): int => (int) $id)->all());
    }

    /**
     * The same companies, those of each account together, for whoever may read them one after the other.
     *
     * @param  list<int>  $companies
     * @return list<list<int>>
     */
    public static function byAccount(array $companies): array
    {
        return array_values(DB::table('companies')->whereIn('id', $companies)->orderBy('odoo_connection_id')->orderBy('id')
            ->get(['id', 'odoo_connection_id'])->groupBy('odoo_connection_id')
            ->map(static fn (Collection $some): array => $some->pluck('id')->map(intval(...))->all())->all());
    }

    /**
     * Why these books come to no one amount, or null where a single Odoo account holds them all.
     *
     * Whoever would add amounts out of the books asks this first, a rule as much as a reader. How two
     * accounts are to be brought together is the owner's to decide and they have not, so nothing does
     * it in the meantime. One company is one account, and what is asked of it alone is answered.
     *
     * @param  list<int>  $companies
     * @param  string  $instead  what is left to somebody who meets this: one of the three above
     */
    public static function whyKeptApart(array $companies, string $instead = self::READ_APART): ?Metric
    {
        $accounts = count(self::connectionsOf($companies));

        if ($accounts < 2) {
            return null;
        }

        $say = static fn (string $locale): string => trans_choice('legal.books_kept_apart.why', $accounts, ['count' => $accounts], $locale)
            .' '.__('legal.books_kept_apart.'.$instead, [], $locale);

        return Metric::missing(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $say('en'), $say('ar'), ['accounts' => $accounts]);
    }

    /**
     * Why no figure of this entity's can be stated at all, or null where they can.
     *
     * What the days of a figure lack all the same is asked of {@see WindowOfBooks}.
     *
     * Said on every figure it applies to. A nought in one of them would be read as a period with
     * nothing in it, when the truth is that nobody has said whose books these are.
     *
     * @param  list<int>  $companies
     * @param  string  $instead  see {@see self::whyKeptApart()}
     * @param  string  $what  see {@see self::whyNotReadBackTo()}
     * @param  LegalEntity|null  $of  whose books these are, so that one not on Odoo is told what its own entries lack
     * @param  string  $unsaid  what that is: see {@see OwnBooks::doNotSay()}
     */
    public static function whyNothingCanBeAdded(
        array $companies,
        ?string $currency,
        string $from,
        string $instead = self::READ_APART,
        string $what = self::DOCUMENTS,
        ?LegalEntity $of = null,
        string $unsaid = OwnBooks::TAXES,
    ): ?Metric {
        return match (true) {
            $companies === [] => $of === null ? self::whyThereAreNone() : self::whyNotOnOdoo($of, $unsaid),
            ($withheld = self::whyNotReadable($companies)) !== null => $withheld,
            ($apart = self::whyKeptApart($companies, $instead)) !== null => $apart,
            $currency === null => Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'This entity states no functional currency and its companies do not agree on one, so these figures cannot be added together.',
                [],
                'لا يحدّد هذا الكيان عملة تشغيلية ولا تتفق شركاته على واحدة، فلا يمكن جمع هذه الأرقام.',
            ),
            default => self::whyNotReadBackTo($companies, $from, $what),
        };
    }

    /**
     * Why a figure that only a company on Odoo has is missing for an entity with none confirmed: its own
     * entries do not say it, or there are no books at all.
     *
     * @param  string  $unsaid  see {@see OwnBooks::doNotSay()}
     */
    public static function whyNotOnOdoo(LegalEntity $entity, string $unsaid = OwnBooks::TAXES): Metric
    {
        return match (true) {
            self::verifiedCompanies($entity) !== [] => Metric::missing(
                Unavailable::NOT_SAID_BY_OWN_ENTRIES,
                (string) __('legal_books.read_from.odoo_and_not_own', [], 'en'),
                (string) __('legal_books.read_from.odoo_and_not_own', [], 'ar'),
            ),
            OwnBooks::areKept($entity) => OwnBooks::doNotSay($unsaid),
            default => self::whyThereAreNone(),
        };
    }

    /** There are no books: no company on Odoo is confirmed as this entity's, and it brought in no entries. */
    public static function whyThereAreNone(): Metric
    {
        return Metric::missing(
            Unavailable::NO_COMPANY_IN_SCOPE,
            (string) __('legal_books.read_from.neither', [], 'en'),
            (string) __('legal_books.read_from.neither', [], 'ar'),
        );
    }

    /**
     * Why whoever is asking may not be told what these books add up to, or null where they may.
     *
     * Holding one company of an entity opens the entity, and so does being let into it directly.
     * Neither opens its other company's books. A sum of the companies the reader does hold would
     * pass for the entity's own, so the answer is the whole of it or none.
     *
     * The owner is asked nothing: their list leaves out companies they archived or took out of view,
     * and what those sold is still part of what the entity sold.
     *
     * @param  list<int>  $companies
     */
    public static function whyNotReadable(array $companies): ?Metric
    {
        $asking = app(CompanyContext::class);
        $reader = $asking->user();

        // On nobody's behalf there is nobody to withhold it from: a rule is read, a record written.
        if ($reader === null || $reader->is_owner || $asking->answersOnNobodysBehalf()
            || array_diff($companies, $asking->grantedIds()) === []) {
            return null;
        }

        return Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'These figures add up every company of this legal entity, and you do not hold all of them.',
            [],
            'تجمع هذه الأرقام دفاتر كل شركات هذا الكيان القانوني، وليست كلها ضمن صلاحيتك.',
        );
    }

    /**
     * Why a figure over days from `$from` on would leave something out, or null where it would not.
     *
     * Odoo is read newest first. Until it has been read back to the day a period starts, what is held
     * of that period adds up to less than happened, and nothing in the sum would say so.
     *
     * @param  list<int>  $companies
     * @param  string  $what  what the figure is made of: {@see self::DOCUMENTS} or another of the five above
     */
    public static function whyNotReadBackTo(array $companies, string $from, string $what = self::DOCUMENTS): ?Metric
    {
        $called = self::CALLED[$what];

        if (self::anyNeverRead($companies, $what)) {
            return Metric::unavailable(
                Unavailable::NEVER_SYNCED,
                $called['en'].' have never been read from Odoo in full for these books.',
                [],
                'لم تكتمل قط قراءة '.$called['ar'].' لهذه الدفاتر من أودو.',
            );
        }

        $heldFrom = self::readBackTo($companies, $what);

        if ($heldFrom === null || ! CarbonImmutable::parse($from, BusinessTime::zone())->startOfDay()->lessThan($heldFrom)) {
            return null;
        }

        $day = $heldFrom->toDateString();

        return Metric::unavailable(
            Unavailable::BEFORE_COVERAGE,
            $called['en'].' have only been read back to '.PeriodName::day($day, 'en').', so part of this period is missing.',
            ['held_from' => $day],
            'لم تُقرأ '.$called['ar'].' إلا رجوعاً إلى '.PeriodName::day($day, 'ar').'، فجزء من هذه الفترة ناقص.',
        );
    }

    /**
     * How far back these books have been read, or null where nothing records a limit.
     *
     * `HistoricalCoverage` in `Intelligence` applies the same rule and this module may not ask it.
     * If one changes, change both.
     *
     * @param  list<int>  $companies
     */
    public static function readBackTo(array $companies, string $what = self::DOCUMENTS): ?CarbonImmutable
    {
        if ($companies === []) {
            return null;
        }

        $days = ReadOnce::of('how far back '.$what.' of companies '.implode(',', $companies), static fn (): mixed => DB::table('sync_checkpoints as s')
            // A document needs its lines and its tax lines to have arrived with it.
            ->whereIn('s.step_key', self::READ_IN[$what])
            ->where('s.backfill_complete', false)
            ->whereNotNull('s.backfill_oldest_date')
            ->whereExists(static fn ($company) => $company
                ->from('companies as c')
                ->whereIn('c.id', $companies)
                ->whereColumn('c.odoo_connection_id', 's.odoo_connection_id')
                // A checkpoint with no company speaks for every company on its connection.
                ->where(static fn ($q) => $q->whereNull('s.company_id')->orWhereColumn('s.company_id', 'c.id')))
            ->max('s.backfill_oldest_date'));

        // In business time, as every other calendar date here is read.
        return $days === null ? null : CarbonImmutable::parse(substr((string) $days, 0, 10), BusinessTime::zone())->startOfDay();
    }

    /**
     * Whether some of these books were never read. A record that is here proves a reading, whether or
     * not anything still says when, unless a first reading is on record that has not come to its end:
     * then it is one of those that have arrived so far.
     *
     * @param  list<int>  $companies
     */
    private static function anyNeverRead(array $companies, string $what): bool
    {
        $step = self::READ_IN[$what][0];

        $onRecord = static fn ($read) => $read
            ->from('sync_checkpoints as s')
            ->where('s.step_key', $step)
            ->whereColumn('s.odoo_connection_id', 'c.odoo_connection_id')
            ->where(static fn ($q) => $q->whereNull('s.company_id')->orWhereColumn('s.company_id', 'c.id'));

        return ReadOnce::of('whether '.$what.' was ever read of companies '.implode(',', $companies), static fn (): bool => DB::table('companies as c')
            ->whereIn('c.id', $companies)
            ->where(static fn ($unproven) => $unproven
                ->whereNotExists(static fn ($held) => $held
                    ->from((self::KEPT_IN[$what] ?? $step).' as held')
                    ->whereColumn('held.company_id', 'c.id'))
                ->orWhereExists($onRecord))
            ->whereNotExists(static fn ($read) => $onRecord($read)->whereNotNull('s.last_success_at'))
            ->exists());
    }

    /**
     * The one entity whose books these are, by its number, or null where that is not settled.
     *
     * For what is filed under the entity whoever is reading. {@see entityOf()} is for a reader, and says
     * why there is no answer.
     */
    public static function ownerOf(int $companyId): ?int
    {
        $owners = self::ownersOf($companyId);

        return count($owners) === 1 ? $owners[0] : null;
    }

    /** @return list<int> every entity these are on record as the books of. More than one is not settled yet. */
    public static function ownersOf(int $companyId): array
    {
        return DB::table('legal_entity_companies')
            ->where('company_id', $companyId)
            ->where('link_state', 'verified')
            ->distinct()
            ->orderBy('legal_entity_id')
            ->pluck('legal_entity_id')
            ->map(intval(...))
            ->all();
    }

    /**
     * The companies at law that hold any of these books, each with all of its own, as far as a reader may enter them.
     *
     * @param  list<int>  $companies
     * @param  User|null  $reader  null where nobody is asking and every one of them is meant
     * @return array<int, list<int>> by the number of the company at law
     */
    public static function ofThoseWhoHold(array $companies, ?User $reader): array
    {
        $books = ReadOnce::of('the companies at law behind the books '.implode(',', $companies), static function () use ($companies): array {
            $verified = static fn () => DB::table('legal_entity_companies')->where('link_state', 'verified');
            $found = [];

            foreach ($verified()->whereIn('legal_entity_id', $verified()->whereIn('company_id', $companies)->select('legal_entity_id'))
                ->orderBy('legal_entity_id')->orderBy('company_id')->distinct()->get(['legal_entity_id', 'company_id']) as $link) {
                $found[(int) $link->legal_entity_id][] = (int) $link->company_id;
            }

            return $found;
        });

        return $reader === null ? $books : array_intersect_key($books, array_flip(LegalEntityContext::grantedTo($reader)));
    }

    /**
     * Whose books these are, or why that is not settled.
     *
     * Two entities verified on one set of books is a question about whose law applies, and taking
     * the lower id would answer it in silence.
     */
    public static function entityOf(Company $book): LegalEntity|Metric
    {
        $ids = ReadOnce::of('whose the books of company '.$book->id.' are', static fn (): array => DB::table('legal_entity_companies')
            ->where('company_id', $book->id)
            ->where('link_state', 'verified')
            ->distinct()
            ->pluck('legal_entity_id')
            ->all());

        if (count($ids) > 1) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'These books are linked to more than one legal entity, so it is not settled whose rules apply to them.',
                [],
                'هذه الدفاتر مرتبطة بأكثر من كيان قانوني، فلم يُحسم أي القواعد تنطبق عليها.',
            );
        }

        if ($ids === []) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'These books are not linked to a legal entity with a verified link, so no country\'s rules can be applied to them.',
                [],
                'هذه الدفاتر غير مرتبطة بكيان قانوني برابط موثَّق، فلا يمكن تطبيق قواعد أي دولة عليها.',
            );
        }

        // Read under the reader's own scope: the link says whose they are, not who may see it.
        return app(LegalEntityContext::class)->once('entity '.$ids[0], static fn (): ?LegalEntity => LegalEntity::query()->find($ids[0])) ?? Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'The legal entity these books belong to is not among the ones being looked at.',
            [],
            'الكيان القانوني الذي تعود إليه هذه الدفاتر ليس ضمن الكيانات المعروضة.',
        );
    }
}
