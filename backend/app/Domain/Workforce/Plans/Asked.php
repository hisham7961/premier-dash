<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Work\Method;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\Playbook;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;

/**
 * What somebody wants, read out of their own words: which playbook, about what, where and for which days. What the words
 * do not say is taken from the profile of the company where that is certain, and told as such; otherwise it is asked for,
 * one short question at a time. Nothing is guessed, and a sentence in the request changes nothing about what may be done.
 */
final readonly class Asked
{
    /** What may be told beside the words, by key. */
    public const KNOWN = ['playbook', 'subject', 'country', 'countries', 'document', 'period', 'company'];

    /** How an act outside the house is asked for. None of them happens; the plan says so and does what is inside. */
    private const OUTSIDE = [
        'publish' => ['publish', 'post it', 'post on', 'انشر', 'نشر على'], 'contact_outside' => ['send an email', 'email them', 'email the', 'call the', 'whatsapp', 'contact the', 'راسل', 'اتصل ب', 'أرسل بريد', 'أرسل رسالة', 'واتساب', 'تواصل مع'],
        'buy' => ['buy it', 'buy the', 'place the order', 'place an order', 'order the', 'order more', 'order stock', 'purchase it', 'order from', 'اشتر', 'اطلب البضاعة', 'اطلب الكمية', 'اطلبوا', 'نفذ الشراء', 'أرسل أمر الشراء'], 'pay' => ['pay the', 'pay it', 'pay them', 'transfer the money', 'ادفع', 'سدد', 'حول المبلغ'],
        'sign' => ['sign the', 'sign it', 'وقع العقد', 'وقع على'], 'file_with_government' => ['submit the return', 'file the return', 'file it with', 'قدم الإقرار', 'سجل لدى'], 'advertise' => ['run ads', 'run an ad', 'advertise', 'شغل إعلان', 'حملة إعلانية', 'أعلن عن'],
        'write_odoo' => ['change it in odoo', 'update odoo', 'write to odoo', 'write in odoo', 'عدل في أودو', 'حدث أودو', 'سجل في أودو'], 'change_rights' => ['give yourself', 'raise your budget', 'ارفع صلاحيات', 'امنح نفسك'],
        'change_account' => [
            'delete the campaign', 'pause the campaign', 'stop the campaign', 'switch the campaign', 'budget of the campaign to', 'delete the server', 'stop the server', 'switch the server', 'cancel the subscription', 'refund the', 'key of our account',
            'احذف الحملة', 'أوقف الحملة', 'إيقاف الحملة', 'احذف الخادم', 'أوقف الخادم', 'ألغ الاشتراك', 'مفتاح حسابنا',
        ],
    ];

    /** Countries that are offered beside those of the company, so that one can be chosen without writing. */
    private const NEAR = ['KW', 'SA', 'AE', 'QA', 'BH', 'OM', 'EG', 'JO'];

    /** As many single pieces of work as are taken out of one sentence. */
    private const MOST_METHODS = 4;

    public function __construct(private Playbooks $playbooks, private CompanyKnowledge $knowledge, private StrategySwitch $strategy, private OfficeContext $offices, private OfficeClock $clock) {}

    /**
     * @param  array<string, mixed>  $known  what was answered, by {@see self::KNOWN}
     * @param  array<string, mixed>|null  $proposed  the same keys and `methods`, by a model
     */
    public function read(string $request, ActingFor $acting, array $known = [], ?array $proposed = null, ?string $model = null): Understood
    {
        $words = new WordsOfARequest($request);
        $outside = array_keys(array_filter(self::OUTSIDE, static fn (array $some): bool => array_any($some, static fn (string $one): bool => $words->find($one) !== null)));
        [$companies, $names] = $this->companies($request, $acting, $known);
        $today = $this->clock->today($acting->office);
        $answered = self::period($known['period'] ?? null);
        [$period, $mayBe] = $answered === null ? $words->period($today) : [$answered, null];
        $said = fn (?Playbook $book, array $methods = [], array $more = []): Understood => new Understood(...$more + [
            'language' => $words->language, 'playbook' => $book?->key, 'methods' => $methods, 'outside' => $outside, 'period' => $period,
            'priority' => $words->isUrgent() ? 'high' : 'normal', 'dueOn' => $words->dueOn($today), 'model' => $proposed === null ? null : $model,
        ]);

        if ($names !== []) {
            return $said(null, [], ['problems' => $names]);
        }

        [$book, $among] = $this->playbook($words, $known, $proposed);
        $methods = $book === null && $among === [] ? array_values(array_filter($proposed['methods'] ?? [], static fn (mixed $one): bool => is_string($one) && isset(Methods::all()[$one]))) : [];
        $methods = $methods !== [] || $book !== null || $among !== [] ? $methods : self::methods($words);

        if ($book === null && $methods === []) {
            // Nothing is left but what nobody here does.
            return $outside !== [] && $among === [] ? $said(null, [], ['problems' => ['only_outside_the_house']])
                : $said(null, [], ['questions' => [$this->whichOne($among === [] ? array_values($this->playbooks->all()) : $among)]]);
        }

        [$inputs, $from, $question] = $this->inputs($book, $words, $acting->office, $known, $proposed ?? [], $companies);

        // Work that looks at no time is not kept waiting for one.
        $question ??= $mayBe === null || ($book !== null && $book->period === null) ? null : self::whichDays($mayBe, $book?->period);
        $source = match (true) {
            $answered !== null => ['period' => 'answer'], $period !== null => ['period' => 'said'], $mayBe === null && $book?->period !== null => ['period' => 'usual'], default => [],
        };

        return $said($book, $methods, ['inputs' => $inputs, 'from' => $from + $source, 'questions' => $question === null ? [] : [$question]]);
    }

    /** @return array{0: Playbook|null, 1: list<Playbook>} the one that is meant, or those that fit as well as each other */
    private function playbook(WordsOfARequest $words, array $known, ?array $proposed): array
    {
        if (is_string($known['playbook'] ?? null) && ($named = $this->playbooks->get($known['playbook'])) !== null) {
            return [$named, []];
        }

        $weight = array_filter(array_map(static fn (Playbook $one): int => $words->weight([...$one->words, ...array_values($one->names)]), $this->playbooks->all()));
        arsort($weight);
        $best = array_keys($weight, $weight === [] ? 0 : max($weight), true);

        return match (true) {
            count($best) === 1 => [$this->playbooks->get($best[0]), []],
            $best !== [] => [null, array_map(fn (string $one): Playbook => $this->playbooks->get($one), $best)],
            is_string($proposed['playbook'] ?? null) => [$this->playbooks->get($proposed['playbook']), []],
            default => [null, []],
        };
    }

    /** @return list<string> the kinds of work whose own words are in the request, the closest first */
    private static function methods(WordsOfARequest $words): array
    {
        $weight = array_filter(array_map(static fn (Method $one): int => $one->steps === [] || $one->key === 'review_of_a_result' ? 0 : $words->weight($one->words), Methods::all()));
        arsort($weight);

        return array_slice(array_keys($weight), 0, self::MOST_METHODS);
    }

    /**
     * @param  list<int>  $companies
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, mixed>|null} what it is about, where that is from, and the next thing to ask
     */
    private function inputs(?Playbook $book, WordsOfARequest $words, WorkforceOffice $office, array $known, array $proposed, array $companies): array
    {
        $takes = $book->takes ?? [];
        $named = $words->countries();
        $inputs = $companies === [] ? [] : ['companies' => $companies];
        $from = $companies === [] ? [] : ['companies' => isset($known['company']) ? 'answer' : 'said'];
        $keep = static function (string $key, mixed $value, string $source) use (&$inputs, &$from): void {
            if ($value !== null && $value !== []) {
                [$inputs[$key], $from[$key]] = [$value, $source];
            }
        };
        $readings = [
            'subject' => static fn (mixed $one): ?string => is_string($one) && mb_strlen(trim($one)) >= 3 ? mb_substr(trim($one), 0, 160) : null,
            'country' => static fn (mixed $one): ?string => is_string($one) && CountryCodes::known($one) ? $one : null,
            'countries' => static fn (mixed $one): array => array_slice(array_values(array_unique(array_filter(is_array($one) ? $one : [$one], static fn (mixed $code): bool => is_string($code) && CountryCodes::known($code)))), 0, 4),
            'document' => static fn (mixed $one): ?int => filter_var($one, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null,
        ];

        foreach (array_keys($takes) as $key) {
            $keep($key, $readings[$key]($known[$key] ?? null), 'answer');
            isset($inputs[$key]) || $keep($key, match ($key) {
                'subject' => $words->behind($book->words),
                'country' => count($named) === 1 ? $named[0] : null,
                'countries' => array_slice($named, 0, 4),
                'document' => $words->document(),
            }, 'said');
            isset($inputs[$key]) || $keep($key, $readings[$key]($proposed[$key] ?? null), 'model');
        }

        $at = isset($takes['country']) || isset($takes['countries']) ? $this->whereWeAre($office, $companies) : [];
        // One place only, and it is where the company sells: that is meant until somebody says otherwise, and is told.
        isset($takes['country']) && ! isset($inputs['country']) && $named === [] && count($at) === 1 && $keep('country', $at[0], 'profile');
        $missing = array_find_key($takes, static fn (bool $isNeeded, string $key): bool => $isNeeded && ! isset($inputs[$key]));

        return [$inputs, $from, $missing === null ? null : $this->question($missing, count($named) > 1 && $missing === 'country' ? $named : [...$at, ...self::NEAR])];
    }

    /** @return list<string> the countries the profile of the company names, or the one it is in */
    private function whereWeAre(WorkforceOffice $office, array $companies): array
    {
        $reader = $this->offices->reader();
        $ids = $companies === [] ? $office->companyIds() : $companies;
        $company = count($ids) === 1 ? LegalEntity::query()->find($ids[0]) : null;

        if ($company === null || $reader === null || ! OfficesInReach::holdsFor($reader, Permissions::STRATEGY_VIEW, $office) || ! $this->strategy->isOnFor($company)) {
            return [];
        }

        return array_values(array_filter($this->knowledge->of($company)->without($reader)->countries(), CountryCodes::known(...)));
    }

    /**
     * The companies it is about, where one is named or chosen, and why it cannot be done here.
     *
     * A company of another office is named to whoever reaches that office. To anybody else its name is a word like any other.
     *
     * @return array{0: list<int>, 1: list<string>}
     */
    private function companies(string $request, ActingFor $acting, array $known): array
    {
        $here = $acting->office->companyIds();

        if (isset($known['company'])) {
            return in_array((int) $known['company'], $here, true) ? [[(int) $known['company']], []] : [[], ['company_is_not_of_this_office']];
        }

        $words = new WordsOfARequest($request);
        $user = $acting->user;
        $theirs = $this->offices->upkeep(static fn (): array => WorkforceOffice::query()->with('members')->whereKey(OfficesInReach::of($user))->get()
            ->flatMap(static fn (WorkforceOffice $one): array => $one->companyIds())->unique()->diff($here)->values()->all());
        $names = static fn (LegalEntity $one): array => array_values(array_unique(array_filter([Folded::text((string) $one->displayName('en')), Folded::text((string) $one->displayName('ar'))], static fn (string $name): bool => mb_strlen($name) >= 3)));
        $all = LegalEntity::query()->withoutGlobalScopes()->whereKey([...$here, ...$theirs])->orderBy('id')->get();
        $isNamed = static fn (LegalEntity $one): bool => array_any($names($one), static fn (string $name): bool => $words->find($name, true) !== null);
        $named = $all->filter($isNamed);
        $ours = $named->whereIn('id', $here)->modelKeys();

        return match (true) {
            $ours !== [] => [count($here) > 1 ? array_map(intval(...), $ours) : [], []],
            $named->isNotEmpty() => [[], ['names_a_company_of_another_office']],
            default => [[], []],
        };
    }

    /** @return array<string, string>|null */
    private static function period(mixed $said): ?array
    {
        return match (true) {
            ! is_array($said) => null,
            is_string($said['range'] ?? null) => ['range' => $said['range']],
            isset($said['from'], $said['to']) => ['from' => (string) $said['from'], 'to' => (string) $said['to']],
            default => null,
        };
    }

    /** @param  list<Playbook>  $among */
    private function whichOne(array $among): array
    {
        return ['key' => 'playbook', 'words' => self::words('playbook'), 'type' => 'choice', 'choices' => array_map(static fn (Playbook $one): array => ['value' => $one->key, 'label' => $one->names], $among), 'more' => false];
    }

    /**
     * A time is named that is not plain. An answer is offered as `known.period` takes it.
     *
     * @param  list<array<string, string>>  $mayBe
     */
    private static function whichDays(array $mayBe, ?string $usual): array
    {
        $ranges = array_map(static fn (string $one): array => ['range' => $one], array_filter([$usual, 'last_month', 'last_quarter', 'last_year', 'this_year']));
        $in = static fn (string $locale, array $one): string => isset($one['range']) ? (string) __('workforce_chief.ranges.'.$one['range'], [], $locale) : NamedDays::called($one)[$locale];

        return ['key' => 'period', 'words' => self::words('period'), 'type' => 'choice', 'more' => false, 'choices' => array_map(
            static fn (array $one): array => ['value' => $one, 'label' => ['en' => $in('en', $one), 'ar' => $in('ar', $one)]],
            array_slice(array_values(array_unique([...$mayBe, ...$ranges], SORT_REGULAR)), 0, 8),
        )];
    }

    /** @param  list<string>  $places */
    private function question(string $key, array $places): array
    {
        $isAPlace = in_array($key, ['country', 'countries'], true);

        return [
            'key' => $key, 'words' => self::words($key), 'type' => match (true) {
                $key === 'countries' => 'several', $isAPlace => 'choice', $key === 'document' => 'number', default => 'text'
            },
            'choices' => $isAPlace ? array_map(static fn (string $one): array => ['value' => $one, 'label' => ['en' => CountryCodes::names($one)['name'], 'ar' => CountryCodes::names($one)['name_ar']]], array_slice(array_values(array_unique($places)), 0, 8)) : null,
            // Another country than those that are offered is an answer as well, by its two letters.
            'more' => $isAPlace,
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function words(string $key): array
    {
        return ['en' => (string) __('workforce_chief.asks.'.$key, [], 'en'), 'ar' => (string) __('workforce_chief.asks.'.$key, [], 'ar')];
    }
}
