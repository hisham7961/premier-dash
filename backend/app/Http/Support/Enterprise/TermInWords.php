<?php

declare(strict_types=1);

namespace App\Http\Support\Enterprise;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Terms\Agreed;
use App\Domain\Enterprise\Terms\Aside;
use App\Domain\Enterprise\Terms\Body;
use App\Domain\Enterprise\Terms\Credits;
use App\Domain\Enterprise\Terms\Drafts;
use App\Domain\Enterprise\Terms\PriceTable;
use App\Domain\Enterprise\Terms\Reading\Passaged;
use App\Domain\Enterprise\Terms\Terms;
use App\Domain\Enterprise\Terms\Worked;
use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Intelligence\Agreements\Period;
use App\Domain\Intelligence\Agreements\Step;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Workspace\ContractReading;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\EnterpriseTerm;
use App\Models\EnterpriseTermCredit;
use App\Models\LegalDocument;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** A term as the pages read it. It is given to nobody before the reader was held against its contract. */
final class TermInWords
{
    /** So many lines of a reckoning go with a page; how many there are is told beside them. */
    private const int LINES = 200;

    /** @return array<string, mixed> */
    public static function short(EnterpriseTerm $one): array
    {
        $isAsked = $one->isDraft() && $one->approval?->isPending() === true;

        return [
            'id' => (int) $one->id, 'kind' => self::word('kinds', $one->kind), 'state' => $isAsked ? self::word('states', 'asked') : self::word('states', $one->state), 'of' => $one->isOfSupply() ? 'supply' : 'commerce', 'partner' => $one->agreedWith() === '-' ? null : $one->agreedWith(),
            'paper' => $one->paper === null ? null : self::paper($one->paper), 'section' => $one->cited_section, 'from' => $one->holds_from?->toDateString(), 'last_day' => $one->holds_from === null ? null : Terms::lastDay($one), 'body' => (object) $one->body, 'lacks' => $one->isDraft() ? array_map(self::field(...), Drafts::lacks($one)) : [],
            'read_how' => self::word('read_how', $one->read_how), 'version' => $one->lock_version, 'approval_id' => $isAsked ? $one->approval_id : null,
        ];
    }

    /** @return array<string, mixed> with its passage, for a page of its own */
    public static function whole(EnterpriseTerm $one, User $reader): array
    {
        $words = Passaged::wordsOf($one);
        // Another term is named to whoever may read that one as well.
        $newer = EnterpriseTerm::query()->where('replaces_id', $one->id)->whereIn('state', EnterpriseTerm::SPEAK)->first();
        $shown = static fn (?EnterpriseTerm $its): ?int => $its !== null && Terms::isShown($its, $reader) ? (int) $its->id : null;

        return [
            ...self::short($one), 'supplier' => $one->supplier === null ? ($one->supplier_key === null ? null : ['value' => $one->supplier_key, 'title' => $one->partner]) : ['value' => (int) $one->supplier->id, 'title' => $one->supplier->name], 'source' => $one->connectSource === null ? null : ['value' => (int) $one->connectSource->id, 'title' => $one->connectSource->name, 'services' => self::servicesOf($one->connectSource)],
            'service' => $one->service_key, 'partner_name' => $one->supplier_key === null ? $one->partner : null, 'owes' => $one->owes === null ? null : self::word('owes', $one->owes), 'to' => $one->holds_to?->toDateString(), 'notice_days' => $one->notice_days, 'claim_days' => $one->claim_days,
            'fields' => self::forms([$one->kind])[$one->kind], 'passage' => ['words' => $words, 'line' => $one->cited_line, 'page' => $one->cited_page, 'section' => $one->cited_section],
            'not_in_passage' => Drafts::notInThePassage($one), 'open' => array_map(self::field(...), Body::open($one->kind, $one->body)), 'prices' => $one->kind === EnterpriseTerm::PRICE_LIST ? PriceTable::count($one) : null,
            'read_by' => $one->readBy?->name, 'read_at' => $one->read_at?->toIso8601String(), 'verified_by' => $one->verifiedBy?->name, 'verified_at' => $one->verified_at?->toIso8601String(),
            'replaces' => $shown($one->replaces), 'replaced_by' => $shown($newer), 'credit_tax' => self::word('choices.tax', Credits::taxOf($one)),
        ];
    }

    /** @return array{id: int, title: string, link: ?string} */
    public static function paper(LegalDocument $one): array
    {
        return ['id' => (int) $one->id, 'title' => (string) (app()->getLocale() === 'ar' ? $one->title_ar ?? $one->title : $one->title ?? $one->title_ar), 'link' => RecordPage::about($one)];
    }

    /** @return array{code: string, said: string} why a contract, or all of its words, are not given here */
    public static function whyNotRead(string $why): array
    {
        return ['code' => $why, 'said' => ContractReading::WHY[$why][app()->getLocale() === 'ar' ? 'ar' : 'en'] ?? (string) __('enterprise_terms.problems.'.$why)];
    }

    /**
     * @param  list<string>  $all
     * @return list<array{value: string, title: Said}>
     */
    public static function choices(string $what, array $all): array
    {
        return array_map(static fn (string $one): array => self::word($what, $one), $all);
    }

    /** @param  list<string>  $kinds  @return array<string, list<array{key: string, title: Said, type: string, choices: list<mixed>|null, is_needed: bool, help: ?Said}>> by kind, the fields its form has */
    public static function forms(array $kinds = EnterpriseTerm::KINDS): array
    {
        $forms = [];

        foreach ($kinds as $kind) {
            foreach (Body::fields($kind) as $key => $field) {
                $forms[$kind][] = ['key' => $key, 'title' => Said::of("enterprise_terms.fields.{$key}"), 'type' => is_array($field['type']) ? 'choice' : $field['type'], 'choices' => is_array($field['type']) ? self::choices("choices.{$key}", $field['type']) : null, 'is_needed' => $field['is_needed']];
            }
        }

        return $forms;
    }

    /** @return list<array{value: string, title: string}> what a source watches, for the terms that say how much it has to be up */
    public static function servicesOf(ConnectSource $source): array
    {
        return DB::table('fabric_service_checks')->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id)->whereNull('gone_at')->groupBy('service_key')->orderBy('service_key')->limit(200)
            ->selectRaw('service_key, max(name) as name')->get()->map(static fn (object $one): array => ['value' => $one->service_key, 'title' => $one->name ?? $one->service_key])->all();
    }

    /** @return array<string, mixed> */
    public static function reckoned(Worked $its): array
    {
        return ['why' => $its->why === null ? null : self::word('why', $its->why), 'periods' => array_map(static fn (Period $one): array => self::period($one, $its->told->bargain), array_reverse($its->periods()))];
    }

    /** @return array<string, mixed> */
    public static function aside(Aside $one): array
    {
        return [
            'key' => $one->key, 'kind' => self::word('beside', $one->kind), 'said' => $one->said(), 'could_ask' => Said::of('enterprise_terms.could_ask.'.$one->kind), 'on' => $one->on, 'worth' => $one->figure(), 'ask_until' => $one->askUntil(), 'link' => $one->link,
            'follows_from' => $one->besides === null ? null : ['id' => (int) $one->besides->id, 'title' => Agreed::where($one->besides)],
        ];
    }

    /** @return array<string, mixed> */
    public static function credit(EnterpriseTermCredit $one): array
    {
        return ['id' => (int) $one->id, 'on' => $one->on_day->toDateString(), 'for' => $one->for_day->toDateString(), 'amount' => Metric::ok(Money::fromDatabase($one->amount, trim($one->currency))), 'number' => $one->number, 'tax' => self::word('choices.tax', $one->tax), 'is_of_the_books' => $one->origin !== null];
    }

    /** A step in words. @return array{from: string, gives: Said} */
    public static function step(Step $one, Bargain $its): array
    {
        return ['from' => $one->from, 'gives' => match (true) {
            $one->percent !== null => Said::of('enterprise_terms.gives.percent', ['n' => $one->percent]), $one->each !== null => Said::of('enterprise_terms.gives.each', ['n' => $one->each, 'currency' => (string) $its->currency]), default => Said::of('enterprise_terms.gives.sum', ['n' => (string) $one->sum, 'currency' => (string) $its->currency]),
        }];
    }

    /** @return array{key: string, title: Said} */
    private static function field(string $key): array
    {
        return ['key' => $key, 'title' => Said::of("enterprise_terms.fields.{$key}")];
    }

    /** @return array<string, mixed> */
    private static function period(Period $one, Bargain $its): array
    {
        $money = static fn (?Money $much): ?Metric => $much === null ? null : Metric::ok($much->rounded());
        $amount = static fn (?string $much): ?Metric => $much === null || $its->currency === null ? null : Metric::ok(Money::of($much, $its->currency)->rounded());
        $plain = static fn (BigDecimal|string|null $much): ?string => $much === null ? null : (string) BigDecimal::of($much)->strippedOfTrailingZeros();
        $out = [];

        foreach ($one->out as $line) {
            $out[$line['why']] ??= ['why' => self::word('out', $line['why']), 'number' => 0, 'lines' => []];
            $out[$line['why']]['number']++;
            count($out[$line['why']]['lines']) < self::LINES && $out[$line['why']]['lines'][] = ['number' => $line['line']->number, 'on' => $line['line']->on, 'name' => $line['line']->name, 'link' => $line['line']->link];
        }

        return [
            'from' => $one->stretch->from, 'to' => $one->stretch->to, 'measure' => $its->measure, 'amount' => $its->currency === null ? null : $amount((string) $one->amount), 'pieces' => $plain($one->pieces), 'worked_out' => $money($one->earned), 'credited' => $money($one->credited), 'open' => $money($one->open), 'beyond' => $money($one->beyond),
            'step' => $one->reached?->step === null ? null : self::step($one->reached->step, $its), 'next' => $one->reached?->next === null ? null : self::step($one->reached->next, $its),
            'missing' => $its->measure === Bargain::AMOUNT ? $amount($one->reached?->missing === null ? null : (string) $one->reached->missing) : null, 'missing_pieces' => $its->measure === Bargain::PIECES ? $plain($one->reached?->missing) : null,
            'then' => $one->reached?->thenEarned === null ? null : $amount((string) $one->reached->thenEarned), 'least' => $its->least, 'short' => $one->short === null ? null : ($its->measure === Bargain::AMOUNT ? $amount((string) $one->short) : null), 'short_pieces' => $one->short === null || $its->measure === Bargain::AMOUNT ? null : $plain($one->short),
            'because' => array_map(static fn (string $why): Said => Said::of('enterprise_terms.because.'.$why), $one->because), 'orders' => count(array_unique(array_map(static fn (array $its): string => $its['line']->order, $one->rests))),
            'rests' => array_map(static fn (array $its): array => ['number' => $its['line']->number, 'on' => $its['line']->on, 'name' => $its['line']->name, 'is_back' => $its['line']->isBack, 'pieces' => $plain($its['pieces']), 'amount' => $amount($its['amount']), 'link' => $its['line']->link], array_slice($one->rests, 0, self::LINES)),
            'rests_number' => count($one->rests), 'out' => array_values($out),
        ];
    }

    /** @return array{value: string, title: Said} */
    private static function word(string $what, string $one): array
    {
        return ['value' => $one, 'title' => Said::of("enterprise_terms.{$what}.{$one}")];
    }
}
