<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Exchange\ExchangeRateWords;
use App\Domain\Legal\Rules\OutcomeWords;
use App\Domain\Legal\Worded;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalFormDefinition;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use App\Models\TaxTreatyVersion;
use Brick\Math\BigDecimal;

/** What is asked about the law on record: a rule, the text behind it, a pack, a treaty, an authority's form. */
final class AboutTheLaw implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::RULE_ACTIVATE => $this->rule($asked, $said),
            ApprovalOperation::RULE_MERGE => $this->merge($asked, $said),
            ApprovalOperation::COUNTRY_PACK_PUBLISH => $this->pack($asked, $said),
            ApprovalOperation::SOURCE_ACCEPT => $this->text($asked, $said),
            ApprovalOperation::SOURCE_CHANGE_ACCEPT => $this->change($asked, $said),
            ApprovalOperation::JURISDICTION_CERTIFY => $this->place($asked, $said),
            ApprovalOperation::TREATY_ACTIVATE => $this->treaty($asked, $said),
            ApprovalOperation::EXCHANGE_RATES_APPROVE => $this->exchangeRates($asked, $said),
            ApprovalOperation::FILING_FORM_ADOPT => $this->form('form', $asked, $said),
            ApprovalOperation::TAXONOMY_ADOPT => $this->form('taxonomy', $asked, $said),
            ApprovalOperation::FILING_LAYOUT_ADOPT => $this->layout($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function rule(array $asked, Said $said): void
    {
        $rule = LegalRule::query()->with('pack.jurisdiction')->find($asked['legal_rule_id'] ?? null);
        $version = LegalRuleVersion::query()->find($asked['version_id'] ?? null);

        $said->words('rule', self::titled($rule), Said::pageOf($version))
            ->words('kind', $rule === null ? null : OutcomeWords::kind((string) $rule->kind))
            ->words('what_it_says', $rule === null || ! is_array($asked['outcome'] ?? null) ? null : OutcomeWords::of((string) $rule->kind, $asked['outcome']))
            ->words('place', self::named($rule?->pack?->jurisdiction))
            ->typed('version', $asked['version_label'] ?? null)
            ->days('in_force', $asked['effective_from'] ?? null, $asked['effective_to'] ?? null)
            ->items('cites', self::texts((array) ($asked['cites'] ?? [])));
    }

    /** @param array<string, mixed> $asked */
    private function merge(array $asked, Said $said): void
    {
        $rules = LegalRule::query()->whereKey(array_filter([$asked['canonical_rule_id'] ?? null, $asked['candidate_rule_id'] ?? null]))->get()->keyBy('id');
        $kept = $rules->get((int) ($asked['canonical_rule_id'] ?? 0));
        $other = $rules->get((int) ($asked['candidate_rule_id'] ?? 0));
        $pack = CountryPack::query()->find($asked['country_pack_id'] ?? null);

        $said->words('kept', self::titled($kept), Said::pageOf($kept))
            ->words('merged', self::titled($other), Said::pageOf($other))
            ->words('pack', self::titled($pack), Said::pageOf($pack));
    }

    /** @param array<string, mixed> $asked */
    private function pack(array $asked, Said $said): void
    {
        $pack = CountryPack::query()->with('jurisdiction')->find($asked['country_pack_id'] ?? null);
        $untried = $asked['rules_without_cases'] ?? null;

        $said->words('pack', self::titled($pack), Said::pageOf($pack))
            ->words('made_for', $pack?->isSynthetic() === true ? Said::word('made_for', 'trying') : null)
            ->words('place', self::named($pack?->jurisdiction))
            ->typed('version', $asked['version_label'] ?? null)
            ->days('in_force', $asked['effective_from'] ?? null, $asked['effective_to'] ?? null)
            ->items('rules', self::rules((array) ($asked['rule_versions'] ?? [])))
            ->count('rules_without_cases', is_array($untried) ? count($untried) : $untried);
    }

    /** @param array<string, mixed> $asked */
    private function text(array $asked, Said $said): void
    {
        $source = LegalSource::query()->with(['jurisdiction', 'authority'])->find($asked['legal_source_id'] ?? null);

        $said->words('source', self::named($source), Said::pageOf($source))
            ->words('place', self::named($source?->jurisdiction))
            ->words('authority', self::named($source?->authority))
            ->typed('version', $asked['version_label'] ?? null)
            ->words('change', isset($asked['change_kind']) ? Worded::of('version_kind', (string) $asked['change_kind']) : null)
            ->days('in_force', $asked['effective_from'] ?? null, $asked['effective_to'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function change(array $asked, Said $said): void
    {
        $source = LegalSource::query()->with('jurisdiction')->find($asked['legal_source_id'] ?? null);

        $said->words('source', self::named($source), Said::pageOf(LegalSourceChange::query()->find($asked['legal_source_change_id'] ?? null)))
            ->words('place', self::named($source?->jurisdiction))
            ->words('change', isset($asked['change_kind']) ? Worded::of('change_kind', (string) $asked['change_kind']) : null)
            ->day('takes_effect', $asked['takes_effect_on'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function place(array $asked, Said $said): void
    {
        $place = Jurisdiction::query()->find($asked['jurisdiction_id'] ?? null);
        $packs = CountryPackVersion::query()->with('pack')->whereKey(array_keys((array) ($asked['pack_versions'] ?? [])))->orderBy('id')->get();

        $said->words('place', self::named($place), Said::pageOf($place))
            ->items('packs', $packs->map(static fn (CountryPackVersion $one): array => [
                ...Said::both('version_of', ['what' => self::titled($one->pack) ?? Said::both('not_known'), 'version' => (string) $one->version_label]),
                'href' => Said::pageOf($one),
            ])->all())
            ->items('texts', self::texts(array_keys((array) ($asked['source_versions'] ?? []))));
    }

    /** @param array<string, mixed> $asked */
    private function exchangeRates(array $asked, Said $said): void
    {
        $said->words('place', self::named(Jurisdiction::query()->find($asked['jurisdiction_id'] ?? null)))
            ->items('exchange_rates', array_map(static fn (array $rate): array => ExchangeRateWords::of($rate), array_values(array_filter((array) ($asked['rates'] ?? []), is_array(...)))))
            ->typed('where_in_it', $asked['source_locator'] ?? null)
            ->items('cites', self::texts([$asked['legal_source_version_id'] ?? null]));
    }

    /** @param array<string, mixed> $asked */
    private function treaty(array $asked, Said $said): void
    {
        $version = TaxTreatyVersion::query()->with('treaty')->find($asked['treaty_version_id'] ?? null);
        [$method, $article] = array_pad(array_values((array) ($asked['relief'] ?? [])), 2, null);

        $said->words('treaty', self::titled($version?->treaty), Said::pageOf($version))
            ->typed('version', $asked['version_label'] ?? null)
            ->days('in_force', $asked['effective_from'] ?? null, $asked['effective_to'] ?? null)
            ->items('rates', array_map(self::rate(...), array_values(array_filter((array) ($asked['rates'] ?? []), is_array(...)))))
            ->words('relief', match (true) {
                ! is_string($method) => null,
                (string) $article === '' => Said::word('relief', $method),
                default => Said::both('relief_article', ['relief' => Said::word('relief', $method), 'article' => (string) $article]),
            })
            ->items('cites', self::texts([$asked['legal_source_version_id'] ?? null]));
    }

    /** @param array<string, mixed> $asked */
    private function form(string $label, array $asked, Said $said): void
    {
        $title = (string) ($asked['title'] ?? $asked['code'] ?? '');

        $said->words($label, ['en' => $title, 'ar' => (string) ($asked['title_ar'] ?? $title)])
            ->words('made_for', ($asked['test_only'] ?? false) === true ? Said::word('made_for', 'trying') : null)
            ->words('authority', self::named(LegalAuthority::query()->find($asked['authority_id'] ?? null)))
            ->typed('reference', $asked['code'] ?? null)
            ->typed('version', $asked['version'] ?? null)
            ->typed('published_at', $asked['published_at'] ?? null)
            ->days('in_force', $asked['effective_from'] ?? null, $asked['effective_to'] ?? null);
    }

    /**
     * How a file is laid out, for which form, and what of the form would not be in it.
     *
     * @param  array<string, mixed>  $asked
     */
    private function layout(array $asked, Said $said): void
    {
        $form = LegalFormDefinition::query()->find($asked['form_definition_id'] ?? null);

        $this->form('layout', $asked, $said);
        $said->words('form', $form?->named(), Said::pageOf($form))
            ->code('format', 'laid_out_as', $asked['laid_out_as'] ?? null)
            ->items('without_a_place', array_values(array_filter((array) ($asked['without_a_place'] ?? []), is_array(...))));
    }

    /**
     * @param  array<string, mixed>  $rate
     * @return array{en: string, ar: string}
     */
    private static function rate(array $rate): array
    {
        $share = $rate['minimum_shareholding_percent'] ?? null;
        $said = Said::both($share === null ? 'rate' : 'rate_holding', [
            'payment' => Said::word('payment', (string) ($rate['payment_kind'] ?? '')),
            'rate' => self::plain($rate['rate_percent'] ?? null),
            'article' => (string) ($rate['article'] ?? ''),
            'share' => self::plain($share),
        ]);

        if (($rate['requires_beneficial_owner'] ?? false) !== true) {
            return $said;
        }

        $owner = Said::both('rate_owner');

        return ['en' => $said['en'].', '.$owner['en'], 'ar' => $said['ar'].'، '.$owner['ar']];
    }

    /** A figure without the noughts a column of the database puts after it. */
    public static function plain(mixed $figure): string
    {
        return is_numeric($figure) ? (string) BigDecimal::of((string) $figure)->strippedOfTrailingZeros() : (string) $figure;
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<array{en: string, ar: string, href: string|null}>
     */
    private static function texts(array $ids): array
    {
        return LegalSourceVersion::query()->with('source')->whereKey(array_filter($ids, is_numeric(...)))->orderBy('id')->get()
            ->map(static fn (LegalSourceVersion $one): array => [
                ...Said::both('version_of', ['what' => self::named($one->source) ?? Said::both('not_known'), 'version' => (string) $one->version_label]),
                'href' => Said::pageOf($one),
            ])->all();
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<array{en: string, ar: string, href: string|null}>
     */
    public static function rules(array $ids): array
    {
        return LegalRuleVersion::query()->with('rule')->whereKey(array_filter($ids, is_numeric(...)))->orderBy('id')->get()
            ->map(static fn (LegalRuleVersion $one): array => [...self::titled($one->rule) ?? Said::both('not_known'), 'href' => Said::pageOf($one)])
            ->all();
    }

    /** @return array{en: string, ar: string}|null */
    public static function titled(?object $row): ?array
    {
        return $row === null ? null : ['en' => (string) $row->title, 'ar' => (string) ($row->title_ar ?? $row->title)];
    }

    /** @return array{en: string, ar: string}|null */
    public static function named(?object $row): ?array
    {
        return $row === null ? null : ['en' => (string) $row->name, 'ar' => (string) ($row->name_ar ?? $row->name)];
    }
}
