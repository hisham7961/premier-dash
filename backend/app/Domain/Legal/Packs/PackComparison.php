<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * What separates two versions of a pack, rule by rule and in words.
 *
 * It compares what each version says and never where each one stands: a rule that was approved in the
 * meantime says what it said before, and a reader asking what changed in the law is not told about
 * the paperwork.
 */
final class PackComparison
{
    public const ADDED = 'added';

    public const CHANGED = 'changed';

    public const SAME = 'same';

    /** The version before had it and this one does not. The pack stops saying anything about it. */
    public const REMOVED = 'removed';

    /** @var list<string> */
    public const CHANGES = [self::ADDED, self::CHANGED, self::REMOVED, self::SAME];

    private const LOADS = ['rule:id,country_pack_id,key,kind,title,title_ar', 'citations.sourceVersion.source:id,name,name_ar'];

    /**
     * @return list<array<string, mixed>> what changed first, and what stayed the same after it
     */
    public static function between(?CountryPackVersion $was, CountryPackVersion $now): array
    {
        $before = $was === null ? collect() : self::rulesOf($was);
        $after = self::rulesOf($now);
        $rows = [];

        foreach ($after as $rule => $version) {
            $earlier = $before->get($rule);
            $differs = $earlier === null ? [] : self::differences($earlier, $version);

            $rows[] = self::row($version, $earlier, match (true) {
                $earlier === null => self::ADDED,
                $differs !== [] => self::CHANGED,
                default => self::SAME,
            }, $differs);
        }

        foreach ($before->diffKeys($after) as $gone) {
            $rows[] = self::row(null, $gone, self::REMOVED, []);
        }

        $order = array_flip(self::CHANGES);
        usort($rows, static fn (array $one, array $other): int => [$order[$one['change']['code']], $one['key']] <=> [$order[$other['change']['code']], $other['key']]);

        return $rows;
    }

    /**
     * The version of each rule a pack version carries, by rule. The last one written, where a rule was
     * written twice under one version.
     *
     * @return Collection<int, LegalRuleVersion>
     */
    public static function rulesOf(CountryPackVersion $version): Collection
    {
        return LegalRuleVersion::query()
            ->where('country_pack_version_id', $version->id)
            ->with(self::LOADS)
            ->orderBy('id')
            ->get()
            ->keyBy('legal_rule_id');
    }

    /**
     * Everything two versions of one rule say differently.
     *
     * @return list<array{code: string, label: array{en: string, ar: string}, was: list<array{en: string, ar: string}>, now: list<array{en: string, ar: string}>}>
     */
    public static function differences(LegalRuleVersion $was, LegalRuleVersion $now): array
    {
        $differs = [];
        $say = static function (string $code, array $label, array $before, array $after) use (&$differs): void {
            $gone = array_values(array_udiff($before, $after, self::inOrder(...)));
            $new = array_values(array_udiff($after, $before, self::inOrder(...)));

            if ($gone !== [] || $new !== []) {
                $differs[] = ['code' => $code, 'label' => $label, 'was' => $gone, 'now' => $new];
            }
        };

        $kind = (string) ($now->rule?->kind ?? $was->rule?->kind);

        $say('conditions', RuleWords::say('change.conditions'), self::lines($was), self::lines($now));

        // A question can keep its words and be asked of another record.
        $say('inputs', RuleWords::say('change.inputs'), self::asked($was), self::asked($now));

        $before = collect(RuleWords::outcome($kind, (array) ($was->outcome ?? [])))->keyBy('field');
        $after = collect(RuleWords::outcome($kind, (array) ($now->outcome ?? [])))->keyBy('field');

        foreach ($before->keys()->merge($after->keys())->unique() as $field) {
            $say(
                (string) $field,
                ($after->get($field) ?? $before->get($field))['label'],
                $before->has($field) ? [$before->get($field)['value']] : [],
                $after->has($field) ? [$after->get($field)['value']] : [],
            );
        }

        foreach (['effective_from', 'effective_to'] as $date) {
            $say($date, RuleWords::say('change.'.$date), self::dated($was, $date), self::dated($now, $date));
        }

        $say('sources', RuleWords::say('change.sources'), self::sources($was), self::sources($now));
        $say('cases', RuleWords::say('change.cases'), self::cases($was), self::cases($now));

        return $differs;
    }

    /**
     * @param  list<array<string, mixed>>  $differs
     * @return array<string, mixed>
     */
    private static function row(?LegalRuleVersion $now, ?LegalRuleVersion $was, string $change, array $differs): array
    {
        $rule = ($now ?? $was)?->rule;

        return [
            'rule_id' => (int) $rule?->id,
            'key' => (string) $rule?->key,
            'kind' => ['code' => (string) $rule?->kind, ...RuleWords::say('kind.'.$rule?->kind)],
            'title' => $rule?->title,
            'title_ar' => $rule?->title_ar,
            'version_id' => $now === null ? null : (int) $now->id,
            'was_version_id' => $was === null ? null : (int) $was->id,
            'change' => ['code' => $change, ...RuleWords::say('change.'.$change)],
            'differs' => $differs,
        ];
    }

    /** @return list<array{en: string, ar: string}> every condition of a rule on its own line */
    private static function lines(LegalRuleVersion $version): array
    {
        $lines = [];
        $walk = static function (array $node, bool $denied) use (&$walk, &$lines): void {
            if ($node['children'] === []) {
                $lines[] = $denied
                    ? ['en' => RuleWords::say('when.not')['en'].': '.$node['text']['en'], 'ar' => RuleWords::say('when.not')['ar'].': '.$node['text']['ar']]
                    : $node['text'];

                return;
            }

            // How the conditions hang together is itself something a version can change.
            if (count($node['children']) > 1) {
                $lines[] = $node['text'];
            }

            foreach ($node['children'] as $child) {
                $walk($child, $node['op'] === 'not');
            }
        };
        $walk(RuleWords::condition($version->expression, (array) ($version->inputs ?? [])), false);

        return $lines;
    }

    /** @return list<array{en: string, ar: string}> */
    private static function asked(LegalRuleVersion $version): array
    {
        return array_map(static fn (array $input): array => [
            'en' => $input['label']['en'].'. '.$input['source']['en'].', '.lcfirst($input['reads']['en']).'.',
            'ar' => $input['label']['ar'].'. '.$input['source']['ar'].'، '.$input['reads']['ar'].'.',
        ], RuleWords::inputs((array) ($version->inputs ?? [])));
    }

    /** @return list<array{en: string, ar: string}> */
    private static function dated(LegalRuleVersion $version, string $date): array
    {
        return $version->{$date} === null ? [] : [RuleWords::day($version->{$date}->toDateString())];
    }

    /** @return list<array{en: string, ar: string}> */
    private static function sources(LegalRuleVersion $version): array
    {
        return $version->loadMissing('citations.sourceVersion.source')->citations
            ->map(static function ($citation): array {
                $text = $citation->sourceVersion;
                $article = $citation->article() === null ? '' : ', '.$citation->article();

                return [
                    'en' => ($text?->source?->name ?? '').' '.$text?->version_label.$article,
                    'ar' => ($text?->source?->name_ar ?? $text?->source?->name ?? '').' '.$text?->version_label.str_replace(', ', '، ', $article),
                ];
            })
            ->values()
            ->all();
    }

    /** @return list<array{en: string, ar: string}> */
    private static function cases(LegalRuleVersion $version): array
    {
        return array_map(static fn (array $case): array => [
            'en' => (string) ($case['name'] ?? ''),
            'ar' => (string) ($case['name_ar'] ?? $case['name'] ?? ''),
        ], array_values($version->cases ?? []));
    }

    /**
     * @param  array{en: string, ar: string}  $one
     * @param  array{en: string, ar: string}  $other
     */
    private static function inOrder(array $one, array $other): int
    {
        return [$one['en'], $one['ar']] <=> [$other['en'], $other['ar']];
    }
}
