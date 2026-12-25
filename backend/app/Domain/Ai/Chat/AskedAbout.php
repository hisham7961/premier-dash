<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\TaxPresentation;

/**
 * What the reader was looking at when they asked.
 *
 * §33 asks for "Analyze this product" and "Explain this sales decline" to exist *inside* the
 * modules, and §42 for the assistant to open as a panel beside the screen rather than only as
 * a page of its own. Both mean the same thing underneath: the question arrives with a subject
 * and the scope that subject was being read under.
 *
 * Every field here has already been resolved and checked on the server. The client sends a
 * kind and an id; `Subjects` turns that into a record it has confirmed the reader may open,
 * under companies it has intersected with the reader's own grants. Nothing in this object came
 * out of the request untouched, and nothing in it came from the model at all:
 *
 *     *"Reauthorize every invocation on the server. Do not trust model-supplied user IDs or
 *     company access claims."*
 *
 * The `label` is read from the record, not from the request, so a client cannot caption
 * somebody else's customer onto this reader's question.
 *
 * It is re-resolved on every ask rather than stored once on the conversation. A reader whose
 * access to a company is withdrawn mid-conversation stops being able to ask about its records
 * on the next question, not at the next sign-in.
 */
final class AskedAbout
{
    public const PRODUCT = 'product';

    public const CUSTOMER = 'customer';

    public const SUPPLIER = 'supplier';

    public const ORDER = 'order';

    public const INVOICE = 'invoice';

    public const DASHBOARD = 'dashboard';

    public const METRIC = 'metric';

    public const REPORT = 'report';

    /** One of the owner's own legal entities, asked about from its page or from the workspace. */
    public const LEGAL_ENTITY = 'legal_entity';

    /** A paper filed as a contract. */
    public const AGREEMENT = 'agreement';

    /** A company as the strategic center sees it, asked about from the meeting or a page of the center. */
    public const STRATEGY_COMPANY = 'strategy_company';

    /**
     * The kinds a legal record is behind. What the law says of them has no tax basis and no
     * currency to be shown in, so the sentence above the question claims neither.
     */
    public const OF_A_LEGAL_PERSON = [self::LEGAL_ENTITY, self::AGREEMENT, self::STRATEGY_COMPANY];

    /** Those of them the legal centre opens. The strategic center has a permission of its own. */
    public const LEGAL = [self::LEGAL_ENTITY, self::AGREEMENT];

    /** An employee of the workforce center, spoken with about its work. */
    public const EMPLOYEE = 'workforce_employee';

    /** The assistant that works for one person, spoken with by that person alone. */
    public const ASSISTANT = 'workforce_assistant';

    /** A meeting of an office that runs now, and what is said in it. */
    public const MEETING = 'workforce_meeting';

    /** Whoever and whatever of an office a conversation is had with. `Colleagues` says who may, not this list. */
    public const OF_AN_OFFICE = [self::EMPLOYEE, self::ASSISTANT, self::MEETING];

    /** @return list<string> what a page of the product is about and a question can be asked of */
    public static function kinds(): array
    {
        return [
            self::PRODUCT, self::CUSTOMER, self::SUPPLIER, self::ORDER,
            self::INVOICE, self::DASHBOARD, self::METRIC, self::REPORT,
            self::LEGAL_ENTITY, self::AGREEMENT, self::STRATEGY_COMPANY,
        ];
    }

    /**
     * @param  string  $id  the record's own identifier, as a string because a metric is named
     *                      `gross_profit` and a customer is numbered
     * @param  list<int>  $companyIds  the scope this was read under, already intersected with
     *                                 the reader's grants
     * @param  list<array{kind: string, id: int|string, name: ?string}>  $names  whoever else the
     *                                                                           record names, for the minimiser to learn; never stored
     * @param  ?int  $legalEntityId  the legal entity it belongs to, where it is a legal record
     * @param  ?string  $task  the task whose specialist has to answer, where the application asks for one by
     *                         name; never read from a request
     * @param  list<int>  $legalEntityIds  every legal entity it belongs to, where it is of an office
     * @param  list<string>|null  $ceiling  the most that may be read for the answer, where that is less than the reader may
     */
    public function __construct(
        public readonly string $kind,
        public readonly ?string $id,
        public readonly string $label,
        public readonly ?string $reference,
        public readonly array $companyIds,
        public readonly DateRange $range,
        public readonly ?string $currency,
        public readonly string $taxPresentation = TaxPresentation::EXCLUDING,
        public readonly array $names = [],
        public readonly ?int $legalEntityId = null,
        public readonly ?string $task = null,
        public readonly array $legalEntityIds = [],
        public readonly ?array $ceiling = null,
    ) {}

    public function isOfAnOffice(): bool
    {
        return in_array($this->kind, self::OF_AN_OFFICE, true);
    }

    /** @return list<int> the legal entities a turn about it closes with */
    public function belongsTo(): array
    {
        return $this->legalEntityId === null ? $this->legalEntityIds : [$this->legalEntityId];
    }

    /** The same subject, to be answered by the specialist of one task. */
    public function forTask(string $task): self
    {
        return new self(
            $this->kind, $this->id, $this->label, $this->reference, $this->companyIds, $this->range,
            $this->currency, $this->taxPresentation, $this->names, $this->legalEntityId, $task, $this->legalEntityIds, $this->ceiling,
        );
    }

    /**
     * What the model is told, before it asks for anything.
     *
     * Application-authored prose over application-resolved values, in the same channel the
     * attachment manifest uses. The reader's own words are the question that follows it; this
     * sentence is the product saying which screen the question came from.
     *
     * It is a hint, not a boundary. A model that ignores it and asks about something else
     * still goes through the registry, which re-authorises every call against the reader's own
     * companies and permissions — this text cannot widen what the answer may reach.
     */
    public function manifest(bool $arabic = false): string
    {
        $noun = self::nouns()[$this->kind][$arabic ? 'ar' : 'en'];
        $tax = TaxPresentation::labels()[$this->taxPresentation][$arabic ? 'ar' : 'en'];
        $named = $this->reference === null ? $this->label : $this->label.' ('.$this->reference.')';

        if (in_array($this->kind, [...self::OF_A_LEGAL_PERSON, ...self::OF_AN_OFFICE], true)) {
            return $arabic
                ? 'القارئ يسأل من داخل صفحة '.$noun.': «'.$named.'».'."\n".'أجب عن هذا الشيء تحديداً ما لم يطلب غير ذلك.'
                : 'The reader is asking from the page of the '.$noun.': "'.$named.'".'."\n".'Answer about that one unless they ask for something else.';
        }

        $period = $this->range->start->toDateString().' to '.$this->range->end->toDateString();
        $periodAr = 'من '.$this->range->start->toDateString().' إلى '.$this->range->end->toDateString();

        if ($arabic) {
            return 'القارئ يسأل من داخل شاشة '.$noun.': «'.$named.'».'
                ."\n".'الفترة المعروضة أمامه '.$periodAr.'، وأساس الضريبة '.$tax.'، '
                .($this->currency === null ? 'والعملة هي عملة كل شركة.' : 'والعملة '.$this->currency.'.')
                ."\n".'أجب عن هذا الشيء تحديداً ما لم يطلب غير ذلك، وبالفترة نفسها.';
        }

        return 'The reader is asking from the '.$noun.' screen for: "'.$named.'".'
            ."\n".'The period on their screen is '.$period.', the tax basis is '.$tax.', '
            .($this->currency === null ? 'and each company is shown in its own currency.' : 'and the currency is '.$this->currency.'.')
            ."\n".'Answer about that subject, over that period, unless they ask for something else.';
    }

    /**
     * What is stored on the question and drawn as chips above the answer.
     *
     * @return array{kind: string, id: ?string, label: string, reference: ?string, range: ?array{preset: string, start: string, end: string}, currency: ?string, tax: ?string, company_ids: list<int>}
     */
    public function toArray(): array
    {
        // The filters of the page behind are no part of a question about the law, and the name the
        // tools know a contract by is for them and not for a reader.
        $isLegal = in_array($this->kind, self::OF_A_LEGAL_PERSON, true);

        return [
            'kind' => $this->kind,
            'id' => $this->id,
            'label' => $this->label,
            'reference' => $isLegal ? null : $this->reference,
            'range' => $isLegal ? null : [
                'preset' => $this->range->preset,
                'start' => $this->range->start->toDateString(),
                'end' => $this->range->end->toDateString(),
            ],
            'currency' => $isLegal ? null : $this->currency,
            'tax' => $isLegal ? null : $this->taxPresentation,
            'company_ids' => $this->companyIds,
        ];
    }

    /**
     * The word for each kind, in both languages. Used in the manifest and by the clients for
     * the chip, so the two say the same thing.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function nouns(): array
    {
        return [
            self::PRODUCT => ['en' => 'product', 'ar' => 'المنتج'],
            self::CUSTOMER => ['en' => 'customer', 'ar' => 'العميل'],
            self::SUPPLIER => ['en' => 'supplier', 'ar' => 'المورّد'],
            self::ORDER => ['en' => 'sales order', 'ar' => 'طلب البيع'],
            self::INVOICE => ['en' => 'invoice', 'ar' => 'الفاتورة'],
            self::DASHBOARD => ['en' => 'dashboard', 'ar' => 'لوحة المعلومات'],
            self::METRIC => ['en' => 'metric', 'ar' => 'المؤشر'],
            self::REPORT => ['en' => 'report', 'ar' => 'التقرير'],
            self::LEGAL_ENTITY => ['en' => 'legal entity', 'ar' => 'الكيان القانوني'],
            self::AGREEMENT => ['en' => 'contract', 'ar' => 'العقد'],
            self::STRATEGY_COMPANY => ['en' => 'company in the strategic center', 'ar' => 'الشركة في المركز الاستراتيجي'],
            self::EMPLOYEE => ['en' => 'AI employee', 'ar' => 'الموظف بالذكاء الاصطناعي'],
            self::ASSISTANT => ['en' => 'personal assistant', 'ar' => 'المساعد الشخصي'],
            self::MEETING => ['en' => 'meeting', 'ar' => 'الاجتماع'],
        ];
    }
}
