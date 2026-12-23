<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The forms a company may take in a place, and what the approved rules ask of each.
 *
 * What a rule leaves out is listed as not said. A form whose limit on ownership from abroad nobody
 * wrote down is not a form without one, and somebody choosing between two forms has to see which of
 * the two it is.
 */
final readonly class FormsOfCompany
{
    /** What a form may ask, in the order somebody setting a company up wants to know it. */
    public const LIMITS = [
        'most_held_from_abroad', 'needs_a_local_partner', 'least_owners', 'most_owners',
        'least_capital', 'needs_a_resident_manager', 'licence_first',
    ];

    /** Whether an intended share from abroad fits a form. */
    public const FITS = 'fits';

    public const ABOVE_THE_LIMIT = 'above_the_limit';

    public const WANTS_A_LOCAL_PARTNER = 'wants_a_local_partner';

    public const NOT_SAID = 'not_said';

    /** @var list<string> */
    public const ANSWERS = [self::FITS, self::ABOVE_THE_LIMIT, self::WANTS_A_LOCAL_PARTNER, self::NOT_SAID];

    public function __construct(private LawOfAPlace $law = new LawOfAPlace) {}

    /**
     * The forms the rules in force describe, those of the place itself first and then those of what
     * it lies in. A form both of them speak of is there twice, because a company answers to both.
     *
     * @return array{forms: list<array<string, mixed>>, unsettled: list<array{rule_id: int, title: string, title_ar: string}>}
     */
    public function in(int $jurisdictionId, string $on): array
    {
        $found = $this->law->governingOn($jurisdictionId, $on, [RuleOutcome::ENTITY_FORM]);
        $places = Jurisdiction::query()->whereKey(LawOfAPlace::reaching($jurisdictionId))->get(['id', 'name', 'name_ar'])->keyBy('id');

        return [
            'forms' => array_map(static function (array $pair) use ($places, $jurisdictionId): array {
                [$rule, $version] = $pair;
                $version->loadMissing(['packVersion.pack', 'sourceVersions.source']);
                $of = (int) ($version->packVersion?->pack?->jurisdiction_id ?? $jurisdictionId);

                return self::described($rule, $version, $of) + [
                    'place' => $places->get($of)?->only(['id', 'name', 'name_ar']),
                    'rule' => RuleCitation::of($rule, $version, $of),
                    'sources' => RuleCitation::texts($version),
                ];
            }, $found['governing']),
            'unsettled' => array_map(
                static fn (array $contested): array => array_intersect_key($contested, array_flip(['rule_id', 'title', 'title_ar'])),
                $found['ambiguous'],
            ),
        ];
    }

    /**
     * What the rules in force in each of these places call the forms they describe, for asking
     * whether any of them speaks of a form on record.
     *
     * @param  list<int>  $jurisdictionIds
     * @return array{named: array<int, list<array{code: string, name: string, name_ar: string}>>, settled: bool} by place, and whether no two versions claim the day
     */
    public static function namedIn(array $jurisdictionIds, string $on): array
    {
        $found = (new RulesInForce)->governingOn($jurisdictionIds, $on, [RuleOutcome::ENTITY_FORM]);
        $named = [];

        foreach ($found['governing'] as [$rule, $version]) {
            $named[(int) $version->packVersion?->pack?->jurisdiction_id][] = self::called($rule, $version);
        }

        return ['named' => $named, 'settled' => $found['ambiguous'] === []];
    }

    /**
     * Every form that a rule on file describes, in force or still being written, with the country whose
     * law it is. For whoever writes a rule that speaks of one: the two may well be written together.
     *
     * One that only an invented rule describes says so. No other rule than an invented one may name it.
     *
     * @return list<array{code: string, name: string, name_ar: string, country: string, is_invented: bool}>
     */
    public static function onFile(): array
    {
        $found = [];

        $versions = LegalRuleVersion::query()
            ->whereNotIn('status', [LegalRuleVersion::UNAVAILABLE, LegalRuleVersion::UNSUPPORTED])
            ->whereHas('rule', static fn (Builder $rule) => $rule->where('kind', RuleOutcome::ENTITY_FORM))
            ->with(['rule', 'packVersion.pack.jurisdiction'])
            // The version in force names a form, and where none is, the latest one written.
            ->orderByRaw('case when status = ? then 0 else 1 end', [LegalRuleVersion::ACTIVE])->orderByDesc('id')
            ->get();

        foreach ($versions as $version) {
            $form = self::called($version->rule, $version) + [
                'country' => mb_strtoupper((string) $version->packVersion?->pack?->jurisdiction?->country_code),
                'is_invented' => $version->packVersion?->pack?->isSynthetic() ?? false,
            ];
            $key = $form['country'].'|'.$form['code'];

            if ($form['code'] !== '' && $form['country'] !== '' && (! isset($found[$key]) || ($found[$key]['is_invented'] && ! $form['is_invented']))) {
                $found[$key] = $form;
            }
        }

        ksort($found);

        return array_values($found);
    }

    /**
     * What the rules on file call a form, for reading out a rule that names it by its code. Where the
     * laws of two countries use one code for forms of two names, the code is what they agree on.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function nameOf(string $code): ?array
    {
        return once(static function () use ($code): ?array {
            $named = array_values(array_unique(array_map(
                static fn (array $form): array => ['en' => $form['name'], 'ar' => $form['name_ar']],
                array_filter(self::onFile(), static fn (array $form): bool => $form['code'] === $code),
            ), SORT_REGULAR));

            return count($named) === 1 ? $named[0] : null;
        });
    }

    /**
     * The forms one version of a pack describes, whether or not it is in force yet.
     *
     * @param  Collection<int, LegalRuleVersion>  $rules  what the version carries
     * @return list<array<string, mixed>>
     */
    public static function writtenIn(Collection $rules, int $jurisdictionId): array
    {
        return $rules
            ->filter(static fn (LegalRuleVersion $one): bool => $one->rule?->kind === RuleOutcome::ENTITY_FORM)
            ->map(static fn (LegalRuleVersion $one): array => [
                ...self::described($one->rule, $one, $jurisdictionId),
                'version_id' => (int) $one->id,
                'cites' => $one->citations->count(),
            ])
            ->sortBy('code')->values()->all();
    }

    /**
     * Each form once, for a box that offers them. The nearest rule names it.
     *
     * @param  list<array<string, mixed>>  $forms  as {@see self::in()} describes them
     * @return list<array{code: string, name: string, name_ar: string}>
     */
    public static function offered(array $forms): array
    {
        $named = [];

        foreach ($forms as $form) {
            $named[$form['code']] ??= ['code' => $form['code'], 'name' => $form['name'], 'name_ar' => $form['name_ar']];
        }

        return array_values($named);
    }

    /**
     * The forms a company's own record could mean, by the code or by either name.
     *
     * What is on record was typed by a person before anybody wrote the rule down, so its case and the
     * spaces around it say nothing. Anything else that differs is another form.
     *
     * @param  list<array<string, mixed>>  $forms  as {@see self::in()} describes them
     * @return list<array<string, mixed>>
     */
    public static function meantBy(?string $onRecord, array $forms): array
    {
        $plain = static fn (?string $words): string => mb_strtolower(trim((string) $words));
        $asked = $plain($onRecord);

        return $asked === '' ? [] : array_values(array_filter(
            $forms,
            static fn (array $form): bool => in_array($asked, array_map($plain, [$form['code'], $form['name'], $form['name_ar']]), true),
        ));
    }

    /**
     * Whether owners from abroad could hold this much of a company of this form.
     *
     * Only what the rule says is measured. A rule that says nothing about ownership from abroad
     * answers nothing here, and one that asks for a partner from the place rules out holding the
     * whole of it whatever else it leaves unsaid.
     *
     * @param  array<string, mixed>  $form  as {@see self::in()} describes it
     */
    public static function fits(array $form, string $heldFromAbroad): string
    {
        $wanted = BigDecimal::of($heldFromAbroad);
        $most = $form['says']['most_held_from_abroad'] ?? null;

        return match (true) {
            $most !== null && $wanted->isGreaterThan(BigDecimal::of((string) $most)) => self::ABOVE_THE_LIMIT,
            ($form['says']['needs_a_local_partner'] ?? null) === true && $wanted->isGreaterThanOrEqualTo(100) => self::WANTS_A_LOCAL_PARTNER,
            $most === null => self::NOT_SAID,
            default => self::FITS,
        };
    }

    /** @return array{code: string, name: string, name_ar: string} */
    private static function called(?LegalRule $rule, LegalRuleVersion $version): array
    {
        $says = (array) ($version->outcome ?? []);

        return [
            'code' => (string) ($says['form'] ?? ''),
            'name' => (string) ($says['called'] ?? $rule?->title ?? ''),
            'name_ar' => (string) ($says['called_ar'] ?? $rule?->title_ar ?? ''),
        ];
    }

    /** @return array<string, mixed> */
    private static function described(?LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        $says = (array) ($version->outcome ?? []);
        $told = array_column(RuleWords::outcome(RuleOutcome::ENTITY_FORM, $says), null, 'field');
        $fields = RuleOutcome::fieldsFor(RuleOutcome::ENTITY_FORM);
        $always = array_key_first((array) ($version->expression ?? [])) === RuleExpression::ALWAYS;
        $standing = RuleSheet::standing($version);

        return [
            'jurisdiction_id' => $jurisdictionId,
            ...self::called($rule, $version),
            'standing' => ['code' => $standing, ...RuleWords::say('status.'.$standing)],
            'limits' => array_values(array_filter(array_map(
                static fn (string $field): ?array => $told[$field] ?? null,
                self::LIMITS,
            ))),
            'not_said' => array_values(array_map(
                static fn (string $field): array => ['field' => $field, ...RuleWords::field($field, (string) $fields[$field]['type'])],
                array_filter(self::LIMITS, static fn (string $field): bool => ! isset($told[$field])),
            )),
            // As they were approved, for something that works with them and does not read them out.
            'says' => array_intersect_key($says, array_flip([...self::LIMITS, 'unit'])),
            // Where the form is only open to some, what decides it. The limits hold for those alone.
            'only_where' => $always ? null : RuleWords::condition($version->expression, (array) ($version->inputs ?? [])),
        ];
    }
}
