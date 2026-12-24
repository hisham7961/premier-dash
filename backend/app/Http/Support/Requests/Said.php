<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseKinds\KindsSaid;
use App\Domain\Business\ExpenseKinds\UnknownKinds;
use App\Domain\Legal\RecordPage;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Support\RecordNames;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What a request asks for, a line at a time, each with its name in both languages.
 *
 * A day goes out as a day and an amount with its currency, so that each client writes them the way it
 * writes every other one. What the request does not state has no line.
 */
final class Said
{
    /** More names than this in one line and the rest are counted. */
    private const NAMED = 12;

    /** @var list<array<string, mixed>> */
    private array $lines = [];

    /** Whether the line being written is of before the change or of after it. */
    private ?string $side = null;

    public function __construct(
        private readonly User $reader,
        private readonly RecordNames $records,
        private readonly CompanyContext $companies,
    ) {}

    /** @return list<array<string, mixed>> */
    public function lines(): array
    {
        return $this->lines;
    }

    /** @param array{en: string, ar: string}|null $words */
    public function words(string $label, ?array $words, ?string $href = null): self
    {
        return $words === null || trim($words['en']) === '' ? $this : $this->add($label, 'text', [
            'text' => ['en' => $words['en'], 'ar' => trim($words['ar']) === '' ? $words['en'] : $words['ar']],
            'href' => $href,
        ]);
    }

    /** What somebody wrote, in the language they wrote it in. */
    public function typed(string $label, mixed $text): self
    {
        $text = is_scalar($text) ? trim((string) $text) : '';

        return $text === '' ? $this : $this->add($label, 'typed', ['text' => ['en' => $text, 'ar' => $text], 'href' => null]);
    }

    /** A code of ours, in its words. */
    public function code(string $label, string $group, mixed $code): self
    {
        return is_string($code) && $code !== '' ? $this->words($label, self::word($group, $code)) : $this;
    }

    /** A code whose words another part of the centre keeps. `$list` is where, in the language files. */
    public function from(string $label, string $list, mixed $code): self
    {
        return is_string($code) && $code !== '' ? $this->words($label, self::listed($list, $code)) : $this;
    }

    /** @param array<string, mixed>|null $labels a vocabulary kept elsewhere: what `$code` is called, by language */
    public function among(string $label, ?array $labels, mixed $code): self
    {
        if (! is_string($code) || $code === '') {
            return $this;
        }

        $found = $labels[$code] ?? null;

        return $this->words($label, match (true) {
            isset($found['en'], $found['ar']) => ['en' => (string) $found['en'], 'ar' => (string) $found['ar']],
            isset($found[0], $found[1]) => ['en' => (string) $found[0], 'ar' => (string) $found[1]],
            default => ['en' => $code, 'ar' => $code],
        });
    }

    public function day(string $label, mixed $on): self
    {
        return is_string($on) && $on !== '' ? $this->add($label, 'day', ['on' => substr($on, 0, 10)]) : $this;
    }

    /** From one day to another. No last day is said to be none, because it holds from then on. */
    public function days(string $label, mixed $from, mixed $to): self
    {
        $from = is_string($from) && $from !== '' ? substr($from, 0, 10) : null;
        $to = is_string($to) && $to !== '' ? substr($to, 0, 10) : null;

        return $from === null && $to === null ? $this : $this->add($label, 'days', ['from' => $from, 'to' => $to]);
    }

    public function money(string $label, mixed $amount, mixed $currency): self
    {
        return is_scalar($amount) && is_numeric($amount) && is_string($currency) && $currency !== ''
            ? $this->add($label, 'money', ['amount' => (string) $amount, 'currency' => $currency, 'decimals' => CurrencyPrecision::for($currency)])
            : $this;
    }

    /** An amount of what the company may have to pay, for whoever may see those. The others are told that there is one. */
    public function exposure(string $label, mixed $amount, mixed $currency): self
    {
        return match (true) {
            $amount === null => $this,
            $this->reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE) => $this->money($label, $amount, $currency),
            default => $this->words($label, self::both('not_shown_to_you')),
        };
    }

    /** @return array{en: string, ar: string} that there is something this reader may not see */
    public function notShown(): array
    {
        return self::both('not_shown_to_you');
    }

    /** What somebody wrote about a matter, for whoever may read who it is with. The others are told that there is something. */
    public function aboutParties(string $label, mixed $text): self
    {
        return $text === null || $this->reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
            ? $this->typed($label, $text)
            : $this->words($label, self::both('not_shown_to_you'));
    }

    /** An account by its number and its name. One of salaries is named to whoever may see what is paid, and the others are told that there is one. */
    public function expenseAccount(string $label, mixed $id): self
    {
        return UnknownKinds::isKeptFrom($this->reader, (int) $id)
            ? $this->words($label, self::both('not_shown_to_you'))
            : $this->typed($label, KindsSaid::named((int) $id));
    }

    public function count(string $label, mixed $how): self
    {
        return is_int($how) || (is_string($how) && ctype_digit($how)) ? $this->add($label, 'count', ['count' => (int) $how]) : $this;
    }

    /** @param list<array{en: string, ar: string, href?: string|null}> $items */
    public function items(string $label, array $items): self
    {
        return $items === [] ? $this : $this->add($label, 'list', [
            'items' => array_map(static fn (array $one): array => ['en' => $one['en'], 'ar' => $one['ar'], 'href' => $one['href'] ?? null], array_slice($items, 0, self::NAMED)),
            'more' => max(0, count($items) - self::NAMED),
        ]);
    }

    /** A record by its name, or by its number for a reader who may not have the name. */
    public function record(string $label, string $kind, mixed $id): self
    {
        $named = $this->named($kind, $id === null ? [] : [(int) $id]);

        return $named === [] ? $this : $this->words($label, $named[0], $named[0]['href']);
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<array{en: string, ar: string, href: string|null}>
     */
    public function named(string $kind, array $ids): array
    {
        $ids = array_values(array_unique(array_map(intval(...), array_filter($ids, is_numeric(...)))));
        $known = $this->records->of($kind, $ids, $this->reader);
        $said = [];

        foreach ($ids as $id) {
            $row = $known[$id] ?? null;
            $title = $row['title'] ?? null;
            $said[] = [
                ...($title === null
                    ? self::both($row === null ? 'not_open' : 'numbered', ['number' => (string) $id])
                    : ['en' => (string) $title, 'ar' => (string) ($row['title_ar'] ?? $title)]),
                'href' => $row['to'] ?? null,
            ];
        }

        return $said;
    }

    /**
     * Papers of the register, each in the version that was asked about.
     *
     * @param  list<array{id: mixed, version: mixed}>  $papers
     * @return list<array{en: string, ar: string, href: string|null}>
     */
    public function papers(array $papers): array
    {
        return array_map(function (array $paper): array {
            $named = $this->named('document', [$paper['id']])[0] ?? [...self::both('paper_not_open'), 'href' => null];

            return $paper['version'] === null ? $named : [
                ...self::both('version_of', ['what' => $named, 'version' => (string) $paper['version']]), 'href' => $named['href'],
            ];
        }, $papers);
    }

    /** A company by its name, for a reader who may have it. */
    public function company(mixed $id): self
    {
        return $this->typed('company', $this->companyNamed($id));
    }

    public function companyNamed(mixed $id): ?string
    {
        $id = is_numeric($id) ? (int) $id : null;

        return $id === null || ! in_array($id, $this->companies->nameableCompanyIds(), true)
            ? null
            : Company::query()->whereKey($id)->value('name');
    }

    /**
     * Why somebody wants a decision taken back. The request holds the digest of it, and the words are on
     * the record: they are shown while they are still the ones that were signed, and those of a decision
     * about people only to whoever may read who they are.
     */
    public function because(string $label, ?string $written, mixed $digest, bool $namesPeople): self
    {
        $written = trim((string) $written);

        return $written === '' || hash('sha256', $written) !== $digest
            || ($namesPeople && ! $this->reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES))
                ? $this
                : $this->typed($label, $written);
    }

    /**
     * One thing before a change and after it, on a line each. Nothing on record is said to be that.
     *
     * @param  callable(mixed): mixed  $say  writes the value under its own label
     */
    public function moved(string $label, mixed $from, mixed $to, callable $say): self
    {
        foreach (['before' => $from, 'after' => $to] as $side => $value) {
            $this->onThe($side, fn (): mixed => $value === null || $value === [] ? $this->words($label, self::both('nothing_on_record')) : $say($value));
        }

        return $this;
    }

    /** Write a line as one of before the change, or of after it. */
    public function onThe(string $side, callable $write): self
    {
        $this->side = $side;
        $write();
        $this->side = null;

        return $this;
    }

    /** Whoever has this number among the people here. */
    public function person(string $label, mixed $id): self
    {
        return is_numeric($id) ? $this->typed($label, User::query()->whereKey((int) $id)->value('name')) : $this;
    }

    /** Where a record of ours is read, for a line about it. */
    public static function pageOf(?Model $record): ?string
    {
        return $record === null ? null : RecordPage::of(RecordPage::about($record), null);
    }

    /**
     * @param  array<string, string|array{en: string, ar: string}>  $with
     * @return array{en: string, ar: string}
     */
    public static function both(string $sentence, array $with = [], ?int $count = null): array
    {
        $said = [];

        foreach (['en', 'ar'] as $language) {
            $words = array_map(static fn (string|array $value): string => is_array($value) ? $value[$language] : $value, $with);
            $key = 'legal_requests.says.'.$sentence;
            $said[$language] = $count === null ? (string) __($key, $words, $language) : trans_choice($key, $count, $words, $language);
        }

        return $said;
    }

    /** @return array{en: string, ar: string} */
    public static function word(string $group, string $code): array
    {
        return self::listed('legal_requests.word.'.$group, $code);
    }

    /**
     * Looked up in the list and not by its path, because some codes have dots of their own.
     *
     * @return array{en: string, ar: string}
     */
    public static function listed(string $list, string $code): array
    {
        $said = [];

        foreach (['en', 'ar'] as $language) {
            $words = __($list, [], $language);
            $said[$language] = is_array($words) && is_string($words[$code] ?? null) ? $words[$code] : $code;
        }

        return $said;
    }

    /** @param array<string, mixed> $value */
    private function add(string $label, string $kind, array $value): self
    {
        $named = ['en' => (string) __('legal_requests.label.'.$label, [], 'en'), 'ar' => (string) __('legal_requests.label.'.$label, [], 'ar')];
        $this->lines[] = [
            'label' => $this->side === null ? $named : self::both($this->side.'_the_change', ['what' => $named]),
            'kind' => $kind,
            ...$value,
        ];

        return $this;
    }
}
