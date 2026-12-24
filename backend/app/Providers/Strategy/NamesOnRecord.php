<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\Contracts\ContractPlaces;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Strategy\Ports\KnowsWhoIsNamed;
use App\Domain\Support\Reading\NameInText;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalAuthority;
use App\Models\LegalCase;
use App\Models\LegalContractTextVersion;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\ProductAdverseEvent;
use App\Models\ProductComplianceRecord;
use App\Models\ProductParty;
use App\Models\PurchaseOrder;
use App\Models\RelatedParty;
use App\Models\SalesOrder;
use App\Models\SalesTarget;
use App\Models\User;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The names in the compliance center, in the orders and among those who work here, held against words that are to leave.
 *
 * Several of them are encrypted, so they are read and compared here one after the other. Nothing is kept of it.
 */
final readonly class NamesOnRecord implements KnowsWhoIsNamed
{
    /** The fields of a register that name a person, and those that name whoever is on the other side. */
    private const PERSON = ['person_name'];

    private const OTHER_SIDE = ['parties', 'party_name', 'other_party', 'counterparty'];

    private const FACTS_OF_PEOPLE = [LegalFactKey::DIRECTOR, LegalFactKey::SHAREHOLDER, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, LegalFactKey::ASSIGNED_ADVISOR];

    private const FACTS_OF_OTHERS = [LegalFactKey::DOCUMENT_PARTY, LegalFactKey::RELATED_PARTY];

    /** A shorter name is found inside half of all sentences. */
    private const SHORTEST = 4;

    private const AT_ONCE = 500;

    public function __construct(private LegalEntityContext $entities, private CompanyContext $companies) {}

    public function isNamedIn(LegalEntity $company, string $text, array $open = [], array $common = []): bool
    {
        $isOne = static fn (string $form): bool => str_contains($form, ' ') || (mb_strlen($form) >= self::SHORTEST && ! in_array($form, $common, true));

        return $this->isAPersonNamedIn($company, $text, $open)
            || $this->within($company, fn (): bool => self::isAnyIn($company, $this->others($company), $text, [...$open, ...self::authorities()], $isOne));
    }

    /** A first name alone is the name of many, so it takes two words to name a person. */
    public function isAPersonNamedIn(LegalEntity $company, string $text, array $open = []): bool
    {
        return $text !== '' && $this->within($company, fn (): bool => self::isAnyIn($company, $this->people($company), $text, $open, static fn (string $form): bool => str_contains($form, ' ')));
    }

    /** @param  \Closure(): bool  $ask */
    private function within(LegalEntity $company, \Closure $ask): bool
    {
        return $this->entities->runOnly((int) $company->id, fn (): bool => $this->companies->runOver(CompanyAuthority::companiesBehind((int) $company->id), $ask));
    }

    /**
     * @param  iterable<mixed>  $names
     * @param  list<string>  $open
     * @param  \Closure(string): bool  $isOne  whether a form of a name names somebody
     */
    private static function isAnyIn(LegalEntity $company, iterable $names, string $text, array $open, \Closure $isOne): bool
    {
        // A contract names both sides, and one of them is the company itself. Whether that may be said is for its profile to say.
        $itself = array_merge([], ...array_map(NameInText::formsOf(...), array_filter([$company->name, $company->name_ar, $company->short_name])));

        foreach ($names as $name) {
            foreach (is_string($name) ? NameInText::formsOf($name) : [] as $form) {
                if ($isOne($form) && ! in_array($form, $itself, true) && NameInText::stands($text, $form, $open)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> an authority may be the other side of a case, and everybody asks about authorities */
    private static function authorities(): array
    {
        return array_merge([], ...LegalAuthority::query()->get(['name', 'name_ar'])
            ->map(static fn (LegalAuthority $one): array => array_map(NameInText::folded(...), array_values(array_filter([$one->name, $one->name_ar]))))->all());
    }

    /** @return Generator<int, mixed> */
    private function people(LegalEntity $company): Generator
    {
        yield from User::query()->pluck('name');
        yield from SalesOrder::query()->whereNotNull('salesperson_name')->distinct()->pluck('salesperson_name');
        yield from PurchaseOrder::query()->whereNotNull('user_name')->distinct()->pluck('user_name');
        yield from SalesTarget::query()->whereIn('company_id', CompanyAuthority::companiesBehind((int) $company->id))->whereNotNull('salesperson_name')->distinct()->pluck('salesperson_name');
        yield from self::facts($company, self::FACTS_OF_PEOPLE);
        yield from self::registers($company, self::PERSON);

        foreach (self::of(ProductAdverseEvent::query(), $company)->whereNotNull('reporter_name')->select(['id', 'reporter_name'])->lazyById(self::AT_ONCE) as $told) {
            yield $told->reporter_name;
        }
    }

    /** @return Generator<int, mixed> */
    private function others(LegalEntity $company): Generator
    {
        yield from self::of(LegalCase::query(), $company)->whereNotNull('counterparty')->distinct()->pluck('counterparty');
        yield from self::of(RelatedParty::query(), $company)->distinct()->pluck('name');
        yield from self::of(ProductParty::query(), $company)->distinct()->pluck('name');
        yield from self::of(ProductComplianceRecord::query(), $company)->whereNotNull('holder_name')->distinct()->pluck('holder_name');
        yield from self::facts($company, self::FACTS_OF_OTHERS);
        yield from self::registers($company, self::OTHER_SIDE);

        foreach (self::of(ComplianceRequirement::query(), $company)->whereNotNull('counterparty')->select(['id', 'counterparty'])->lazyById(self::AT_ONCE) as $asked) {
            yield $asked->counterparty;
        }

        foreach (self::of(LegalContractTextVersion::query(), $company)->whereJsonContains('filled', [['place' => ContractPlaces::OTHER_PARTY]])->select(['id', 'filled'])->lazyById(self::AT_ONCE) as $draft) {
            foreach ((array) $draft->filled as $place) {
                yield from is_array($place) && ($place['place'] ?? null) === ContractPlaces::OTHER_PARTY ? [$place['en'] ?? null, $place['ar'] ?? null] : [];
            }
        }
    }

    /**
     * @param  list<string>  $keys
     * @return iterable<mixed>
     */
    private static function facts(LegalEntity $company, array $keys): iterable
    {
        return self::of(LegalEntityFact::query(), $company)->whereIn('fact_key', $keys)->selectRaw("distinct value->>'name' as called")->pluck('called');
    }

    /**
     * What the registers hold in these fields, out of the kinds that have them.
     *
     * @param  list<string>  $fields
     * @return Generator<int, mixed>
     */
    private static function registers(LegalEntity $company, array $fields): Generator
    {
        $kinds = array_keys(array_filter(RecordKindRegistry::all(), static fn (RecordKind $kind): bool => array_any($fields, static fn (string $one): bool => $kind->field($one)?->personal === true)));

        foreach (self::of(ComplianceRecord::query(), $company)->whereIn('kind', $kinds)->whereNotNull('personal_data')->select(['id', 'personal_data'])->lazyById(self::AT_ONCE) as $entry) {
            foreach ($fields as $field) {
                foreach ((array) ($entry->personal_data[$field] ?? []) as $name) {
                    yield $name;
                }
            }
        }
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $rows
     * @return Builder<T>
     */
    private static function of(Builder $rows, LegalEntity $company): Builder
    {
        return $rows->where('legal_entity_id', $company->id);
    }
}
