<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Ports\CompanyRegisters;
use App\Domain\Support\CanonicalJson;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which contact in the books of one company is another company of the group.
 *
 * By what somebody settled for the group, by what the legal register records about the contact, or by
 * its tax number and its name, which are compared here and not in the database so that a dot, a space
 * or a capital makes no difference. Where those leave exactly one company it is that one, and its
 * documents are dealings inside the group. Where they leave more than one, or contradict each other,
 * the contact may be a company of the group and nobody knows which: it is kept apart, and a person
 * says once what it is.
 *
 * All companies of the group are asked, whichever of them a report is of. Leaving one out would make
 * a contact that fits two look as if it fitted one.
 */
final class KnownPartners
{
    /** The number is one company's and the name another's. */
    public const APART = 'number_and_name_point_apart';

    /** The words of the name are a company's, and the legal form is not. */
    public const NEAR_NAME = 'near_name';

    /** The name is a company's, and the contact carries a tax number that company does not have. */
    public const ANOTHER_NUMBER = 'another_tax_number';

    /** Shorter than this, the words of a name turn up inside every other. */
    private const SHORTEST_BASE = 3;

    /** Contacts read in one go. */
    private const AT_ONCE = 2000;

    /** @var array<int, array{known: array<int, array<int, int>>, open: array<int, array<int, array<string, mixed>>>, nobody: array<int, array<int, true>>}> by group */
    private array $read = [];

    public function __construct(private readonly CompanyRegisters $registers, private readonly Governing $governing) {}

    /**
     * @param  list<int>  $companyIds  whose books, and which companies the contacts may turn out to be
     * @return array<int, array<int, int>> company => the number Odoo gives a contact there => the company it is
     */
    public function among(int $groupId, array $companyIds): array
    {
        $known = $this->of($groupId)['known'];
        $found = [];

        foreach ($companyIds as $company) {
            $found[$company] = array_filter($known[$company] ?? [], static fn (int $is): bool => in_array($is, $companyIds, true));
        }

        return $found;
    }

    /**
     * The contacts that may be one of these companies, where nothing says which.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array<int, array{partner: int, name: string, may_be: list<int>, signs: list<string>, numbers: list<int>}>> company => the number Odoo gives the contact there => what is known of it
     */
    public function open(int $groupId, array $companyIds): array
    {
        $open = $this->of($groupId)['open'];
        $found = [];

        foreach ($companyIds as $company) {
            $found[$company] = [];

            foreach ($open[$company] ?? [] as $number => $contact) {
                $mayBe = array_values(array_intersect($contact['may_be'], $companyIds));

                if ($mayBe !== []) {
                    $found[$company][$number] = ['may_be' => $mayBe] + $contact;
                }
            }
        }

        return $found;
    }

    /**
     * Both in one: what every contact stands for in the books of each of these companies.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array<int, int|list<int>>> company => the number Odoo gives a contact there => the company it is, or the ones it may be
     */
    public function standFor(int $groupId, array $companyIds): array
    {
        $contacts = $this->among($groupId, $companyIds);

        foreach ($this->open($groupId, $companyIds) as $company => $some) {
            foreach ($some as $contact) {
                $contacts[$company] += array_fill_keys($contact['numbers'], $contact['may_be']);
            }
        }

        return $contacts;
    }

    /**
     * All that is known of a few contacts, without reading every other one: which company of the group
     * each is or may be, and of which it is known that they are none.
     *
     * @param  list<int>  $numbers  as Odoo gives them, whichever account they are of
     * @return array{known: array<int, array<int, int>>, open: array<int, array<int, array<string, mixed>>>, nobody: array<int, array<int, true>>} each by the company in whose books the contact is, and its number
     */
    public function these(int $groupId, array $numbers): array
    {
        return $this->read[$groupId] ?? $this->resolved($groupId, $numbers);
    }

    /**
     * The companies in whose books no contact was recognised as another of these. Either they have no
     * dealings with each other, or their contacts carry neither the name nor the number.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function silent(int $groupId, array $companyIds): array
    {
        [$known, $open] = [$this->among($groupId, $companyIds), $this->open($groupId, $companyIds)];

        return array_values(array_filter($companyIds, static fn (int $company): bool => $known[$company] === [] && $open[$company] === []));
    }

    /** After somebody settled a contact, and before anything is worked out: what was read is read again. */
    public function forget(): void
    {
        $this->read = [];
    }

    /** Of the contact as it was read: with another name or tax number it is another contact, and what was settled about it no longer holds. */
    public static function digestOf(?string $name, ?string $vat): string
    {
        return CanonicalJson::digest(['name' => BusinessName::plain($name), 'number' => Duplicates::number($vat)]);
    }

    /** @return array{known: array<int, array<int, int>>, open: array<int, array<int, array<string, mixed>>>, nobody: array<int, array<int, true>>} */
    private function of(int $groupId): array
    {
        return $this->read[$groupId] ??= $this->resolved($groupId);
    }

    /**
     * @param  list<int>|null  $only  the contacts to read, or null for all there are
     * @return array{known: array<int, array<int, int>>, open: array<int, array<int, array<string, mixed>>>, nobody: array<int, array<int, true>>}
     */
    private function resolved(int $groupId, ?array $only = null): array
    {
        $listed = DB::table('consolidation_group_companies')->where('consolidation_group_id', $groupId)->pluck('company_id')->map(intval(...))->all();
        $all = DB::table('companies')->whereIn('id', $listed)->orderBy('id')->get(['id', 'odoo_connection_id', 'name', 'legal_name', 'vat'])->keyBy('id')->all();
        // Of a company that is kept twice one set of books counts, and whatever points to the other points to it.
        $copies = $this->governing->copies($groupId);
        $companies = array_diff_key($all, $copies);
        $signs = self::signs($all, $copies);
        $in = [];

        foreach ($companies as $company) {
            $in[(int) $company->odoo_connection_id][] = (int) $company->id;
        }

        $known = $open = $nobody = array_fill_keys(array_keys($companies), []);
        [$settled, $recorded] = [$this->settled($groupId, $copies), $this->recorded(array_keys($companies), array_keys($all), $copies)];

        foreach ($this->contacts(array_keys($in), $signs, [...array_keys($settled), ...array_keys($recorded)], $only) as $contact) {
            [$is, $why] = self::pointedTo($contact, $signs);
            [$number, $partner, $digest] = [(int) $contact->odoo_id, (int) $contact->id, self::digestOf($contact->name, $contact->vat)];
            $said = $settled[$partner] ?? null;
            // What was said of a contact that has had another name or number since settles nothing.
            $isSettled = $said !== null && hash_equals($said['digest'], $digest);

            foreach ($in[(int) $contact->odoo_connection_id] as $company) {
                if ($contact->company_id !== null && (int) $contact->company_id !== $company) {
                    continue;
                }

                $one = $isSettled ? $said['is'] : ($recorded[$partner][$company] ?? null);

                if ($isSettled || $one !== null) {
                    // In its own books a company is a contact of its own, and no dealing with it is one inside the group.
                    $one === null || $one === $company ? $nobody[$company][$number] = true : $known[$company][$number] = $one;

                    continue;
                }

                $others = array_values(array_diff($is, [$company]));

                match (true) {
                    $is === [] => null,
                    $others === [] => $nobody[$company][$number] = true,
                    $why === [] && count($is) === 1 => $known[$company][$number] = $others[0],
                    default => $open[$company][$number] = [
                        'partner' => $partner, 'name' => (string) $contact->name, 'may_be' => $others,
                        'signs' => $why !== [] ? $why : self::signsOf($contact, $is, $signs), 'numbers' => [$number],
                    ],
                };
            }
        }

        return $only === null ? $this->withTheirPeople($in, $known, $open) + ['nobody' => $nobody] : ['known' => $known, 'open' => $open, 'nobody' => $nobody];
    }

    /**
     * What each company of the group can be recognised by.
     *
     * @param  array<int, object>  $companies
     * @param  array<int, int>  $copies  a copy => the one that counts
     * @return array{numbers: array<string, list<int>>, plain: array<string, list<int>>, names: array<int, list<BusinessName>>, own: array<int, list<string>>, bases: list<string>}
     */
    private static function signs(array $companies, array $copies): array
    {
        $signs = ['numbers' => [], 'plain' => [], 'names' => [], 'own' => [], 'bases' => []];
        $once = static fn (array $some, int $id): array => array_values(array_unique([...$some, $id]));

        foreach ($companies as $company) {
            $id = $copies[(int) $company->id] ?? (int) $company->id;
            $number = Duplicates::number($company->vat);

            if ($number !== '') {
                $signs['own'][$id][] = $number;
                $signs['numbers'][$number] = $once($signs['numbers'][$number] ?? [], $id);
            }

            foreach (array_unique(array_filter([$company->name, $company->legal_name])) as $name) {
                $name = BusinessName::of($name);

                if ($name->plain === '') {
                    continue;
                }

                $signs['names'][$id][] = $name;
                $signs['plain'][$name->plain] = $once($signs['plain'][$name->plain] ?? [], $id);

                if (mb_strlen($name->base) >= self::SHORTEST_BASE) {
                    $signs['bases'][$name->base] = $name->base;
                }
            }
        }

        return $signs;
    }

    /**
     * The companies a contact is pointed to, itself among them where these are its own books, and what
     * is in the way of saying that it is the one.
     *
     * @param  array<string, mixed>  $signs
     * @return array{0: list<int>, 1: list<string>}
     */
    private static function pointedTo(object $contact, array $signs): array
    {
        $number = Duplicates::number($contact->vat);
        $byNumber = $signs['numbers'][$number] ?? [];
        [$byName, $near] = self::byName((string) $contact->name, $signs);

        if ($byNumber !== []) {
            $both = array_values(array_intersect($byNumber, $byName)) ?: array_values(array_intersect($byNumber, $near));

            return match (true) {
                $both !== [] => [$both, []],
                $byName !== [] => [array_values(array_unique([...$byNumber, ...$byName])), [self::APART]],
                default => [$byNumber, []],
            };
        }

        $against = static fn (int $company): bool => $number !== '' && isset($signs['own'][$company])
            && array_filter($signs['own'][$company], static fn (string $own): bool => self::isOneNumber($number, $own)) === [];

        if ($byName !== []) {
            $agree = array_values(array_filter($byName, static fn (int $company): bool => ! $against($company)));

            return $agree === [] ? [$byName, [self::ANOTHER_NUMBER]] : [$agree, []];
        }

        $near = array_values(array_filter($near, static fn (int $company): bool => ! $against($company)));

        return [$near, $near === [] ? [] : [self::NEAR_NAME]];
    }

    /**
     * @param  array<string, mixed>  $signs
     * @return array{0: list<int>, 1: list<int>} the companies that have this name, and the ones that nearly do
     */
    private static function byName(string $name, array $signs): array
    {
        $plain = BusinessName::plain($name);

        if ($plain === '') {
            return [[], []];
        }

        if (isset($signs['plain'][$plain])) {
            return [$signs['plain'][$plain], []];
        }

        $holds = false;

        foreach ($signs['bases'] as $base) {
            $holds = $holds || str_contains($plain, $base);
        }

        if (! $holds) {
            return [[], []];
        }

        $said = BusinessName::of($name);
        $same = $near = [];

        foreach ($signs['names'] as $company => $names) {
            foreach ($names as $one) {
                if ($said->is($one)) {
                    $same[] = $company;
                } elseif ($said->isNear($one)) {
                    $near[] = $company;
                }
            }
        }

        return [array_values(array_unique($same)), array_values(array_unique($near))];
    }

    /** One number with the letters of a country before it and once without them is one number. */
    private static function isOneNumber(string $one, string $other): bool
    {
        $without = static fn (string $number): string => (string) preg_replace('/^[A-Z]{2}(?=\d)/', '', $number);

        return $without($one) === $without($other);
    }

    /**
     * @param  list<int>  $is
     * @param  array<string, mixed>  $signs
     * @return list<string>
     */
    private static function signsOf(object $contact, array $is, array $signs): array
    {
        $number = Duplicates::number($contact->vat);

        return array_values(array_filter([
            array_intersect($signs['numbers'][$number] ?? [], $is) !== [] ? Duplicates::SAME_TAX_NUMBER : null,
            array_intersect(self::byName((string) $contact->name, $signs)[0], $is) !== [] ? Duplicates::SAME_NAME : null,
        ]));
    }

    /**
     * Every contact these accounts hold that could be a company of the group, once each. Read from end
     * to end, because which letters are equal is not a question to a database whose language is not known.
     *
     * @param  list<int>  $connections
     * @param  array<string, mixed>  $signs
     * @param  list<int>  $spokenOf  contacts somebody said something about
     * @param  list<int>|null  $only
     * @return iterable<object>
     */
    private function contacts(array $connections, array $signs, array $spokenOf, ?array $only): iterable
    {
        $isSpokenOf = array_flip($spokenOf);

        foreach (self::kept($connections)
            ->when($only !== null, static fn (Builder $these): Builder => $these->whereIn('odoo_id', $only))
            ->where(static fn (Builder $own): Builder => $own->whereNull('commercial_partner_odoo_id')->orWhereColumn('commercial_partner_odoo_id', 'odoo_id')->orWhereIn('id', $spokenOf))
            ->select(['id', 'odoo_id', 'odoo_connection_id', 'company_id', 'name', 'vat'])
            ->lazyById(self::AT_ONCE) as $contact) {
            if (isset($isSpokenOf[(int) $contact->id]) || self::pointedTo($contact, $signs)[0] !== []) {
                yield $contact;
            }
        }
    }

    /**
     * People and addresses kept under a contact stand for it.
     *
     * @param  array<int, list<int>>  $in  Odoo account => the companies kept in it
     * @param  array<int, array<int, int>>  $known
     * @param  array<int, array<int, array<string, mixed>>>  $open
     * @return array{known: array<int, array<int, int>>, open: array<int, array<int, array<string, mixed>>>}
     */
    private function withTheirPeople(array $in, array $known, array $open): array
    {
        foreach ($in as $connection => $companies) {
            $of = array_values(array_unique(array_merge(...array_map(static fn (int $company): array => [...array_keys($known[$company]), ...array_keys($open[$company])], $companies))));

            foreach (array_chunk($of, 500) as $some) {
                foreach (self::kept([$connection])->whereIn('commercial_partner_odoo_id', $some)->whereColumn('commercial_partner_odoo_id', '<>', 'odoo_id')
                    ->orderBy('id')->get(['odoo_id', 'commercial_partner_odoo_id']) as $person) {
                    foreach ($companies as $company) {
                        if (isset($known[$company][(int) $person->commercial_partner_odoo_id])) {
                            $known[$company][(int) $person->odoo_id] = $known[$company][(int) $person->commercial_partner_odoo_id];
                        } elseif (isset($open[$company][(int) $person->commercial_partner_odoo_id])) {
                            $open[$company][(int) $person->commercial_partner_odoo_id]['numbers'][] = (int) $person->odoo_id;
                        }
                    }
                }
            }
        }

        return ['known' => $known, 'open' => $open];
    }

    /** @param  list<int>  $connections */
    private static function kept(array $connections): Builder
    {
        return DB::table('partners')->whereIn('odoo_connection_id', $connections)->whereNull('removed_at');
    }

    /**
     * @param  array<int, int>  $copies
     * @return array<int, array{is: int|null, digest: string}> contact => what somebody settled about it for this group
     */
    private function settled(int $groupId, array $copies): array
    {
        $counted = static fn (?int $company): ?int => $copies[$company ?? 0] ?? $company;

        return DB::table('consolidation_contacts')->where('consolidation_group_id', $groupId)->get(['partner_id', 'is_company_id', 'contact_digest'])
            ->mapWithKeys(static fn (object $one): array => [
                (int) $one->partner_id => ['is' => $counted($one->is_company_id === null ? null : (int) $one->is_company_id), 'digest' => (string) $one->contact_digest],
            ])->all();
    }

    /**
     * What the legal register says about contacts of these companies.
     *
     * Asked of the companies that count first: a contact that fits one of them and its copy fits one company.
     *
     * @param  list<int>  $counted
     * @param  list<int>  $all
     * @param  array<int, int>  $copies
     * @return array<int, array<int, int>> contact => company => the company it is
     */
    private function recorded(array $counted, array $all, array $copies): array
    {
        $said = [];

        foreach ($copies === [] ? [$counted] : [$counted, $all] as $companies) {
            foreach ($this->registers->relatedPartners($companies) as $one) {
                $said[$one['partner']][$one['company']] ??= $copies[$one['is']] ?? $one['is'];
            }
        }

        return $said;
    }
}
