<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\Ways\MakesAFile;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * What a kind of work has to be told, field by field, as its skills ask for it: with a name a person reads, the kind
 * of answer and, where only some answers are possible, those.
 */
final readonly class Fields
{
    /** Between a field and one of its parts. A dot would be read as a way into the answers. */
    private const PART = '__';

    /** Where what can be chosen has its name already. The others have theirs with the words of this part. */
    private const CALLED_IN = [
        'about' => ['legal_rules.kind'], 'contract_type' => ['legal_contracts.types'], 'type' => ['strategy_chances.types'],
        'kind' => ['strategy_board.kinds', 'strategy_look.kinds'],
        // A question that is tried over the center is called by the question itself, as the page of it calls it.
        'question' => ['enterprise_whatif.questions'],
    ];

    /** What an order says in general and a skill asks for by its own name. */
    private const SAID_AS = ['words' => 'question', 'question' => 'question'];

    public function __construct(private SkillCatalogue $skills) {}

    /**
     * @return list<array{name: string, label: array{en: string, ar: string}, type: string, choices: list<array{value: int|string, label: array{en: string, ar: string}}>|null, is_needed: bool}>
     */
    public function of(Method $method, WorkforceOffice $office): array
    {
        $fields = [];

        foreach ($method->steps as $step) {
            $schema = $this->skills->get($step->skill)?->definition()->input ?? [];

            foreach ($schema['properties'] ?? [] as $name => $is) {
                $isNeeded = in_array($name, $schema['required'] ?? [], true) && ! $step->mayBeMissing;

                if (isset($step->with[$name]) || (! $isNeeded && ! in_array($name, $method->offers, true))) {
                    continue;
                }

                foreach (self::partsOf((string) $name, $is) as $field => $one) {
                    $fields[$field] = ['is_needed' => $isNeeded || ($fields[$field]['is_needed'] ?? false)] + $this->field($field, $one, $office);
                }
            }
        }

        return array_values($fields);
    }

    /**
     * A field by its name, or each part of one that takes a list of things with parts: a person says one of them,
     * part by part, and {@see input()} puts them together.
     *
     * @param  array<string, mixed>  $is  JSON schema
     * @return array<string, array<string, mixed>>
     */
    private static function partsOf(string $name, array $is): array
    {
        $parts = $is['items']['properties'] ?? [];

        return $parts === [] ? [$name => $is] : array_combine(array_map(static fn (string $part): string => $name.self::PART.$part, array_keys($parts)), $parts);
    }

    /**
     * One field as it is asked for.
     *
     * @param  array<string, mixed>  $is  JSON schema
     * @return array{name: string, label: array{en: string, ar: string}, type: string, choices: list<array<string, mixed>>|null, is_needed: bool}
     */
    public function field(string $name, array $is, WorkforceOffice $office): array
    {
        $types = (array) ($is['type'] ?? 'string');
        $choices = match (true) {
            $name === 'company' => array_map(static fn (LegalEntity $one): array => ['value' => (int) $one->id, 'label' => self::nameOf($one)], LegalEntity::query()->whereKey($office->companyIds())->orderBy('id')->get()->all()),
            // Which reports there are is known, and nobody writes the key of one by heart.
            $name === 'report' && ! isset($is['enum']) => array_map(static fn (string $one): array => ['value' => $one, 'label' => self::called('report', $one)], MakesAFile::reports()),
            isset($is['enum']) => array_map(static fn (int|string $one): array => ['value' => $one, 'label' => self::called(self::lastOf($name), (string) $one)], array_values(array_filter($is['enum'], static fn (mixed $one): bool => $one !== null))),
            default => null,
        };

        $isADay = ($is['format'] ?? null) === 'date';

        return [
            // A message goes to somebody and a report to a day, and both are called `to`.
            'name' => $name, 'label' => self::words('fields.'.$name.($isADay && in_array($name, ['from', 'to'], true) ? '_day' : ''), $name),
            'type' => match (true) {
                $choices !== null => 'choice',
                $isADay => 'day',
                in_array('integer', $types, true) => 'number',
                in_array('boolean', $types, true) => 'yes_or_no',
                in_array('array', $types, true) => 'list',
                default => 'text',
            },
            'choices' => $choices, 'is_needed' => true,
        ];
    }

    /**
     * What one step is asked with: what is fixed, what was said, and nothing the skill does not know.
     *
     * @param  array<string, mixed>  $said  what was answered on the way
     * @return array<string, mixed>
     */
    public function input(MethodStep $step, WorkforceOrder $order, array $said): array
    {
        $known = $this->skills->get($step->skill)?->definition()->input['properties'] ?? [];
        $period = array_filter((array) ($order->input['period'] ?? []), static fn (mixed $one): bool => $one !== null);
        $companies = (array) ($order->input['companies'] ?? []);
        $general = $period + (count($companies) === 1 ? ['company' => (int) $companies[0]] : []);

        foreach (self::SAID_AS as $field => $from) {
            isset($order->input[$from]) && in_array('string', (array) ($known[$field]['type'] ?? []), true) && $general[$field] = $order->input[$from];
        }

        $given = $step->with + $said + (array) ($order->input['skill'] ?? []) + $general;

        foreach ($known as $name => $is) {
            $parts = array_keys($is['items']['properties'] ?? []);
            $said = array_map(static fn (string $part): mixed => $given[$name.self::PART.$part] ?? null, array_combine($parts, $parts));
            $parts !== [] && ! isset($given[$name]) && ! in_array(null, $said, true) && $given[$name] = [$said];
        }

        return array_intersect_key($given, $known);
    }

    /**
     * What is still to be said before it can be done.
     *
     * @param  array<string, mixed>  $said
     * @return list<array<string, mixed>>
     */
    public function missing(Method $method, WorkforceOrder $order, array $said, WorkforceOffice $office): array
    {
        $given = array_merge([], ...array_map(fn (MethodStep $one): array => $this->input($one, $order, $said), $method->steps));

        return array_values(array_filter($this->of($method, $office), static fn (array $one): bool => $one['is_needed'] && ! isset($given[explode(self::PART, $one['name'])[0]])));
    }

    /** @return array{en: string, ar: string} what one of the things to choose from is called, where it is at home */
    private static function called(string $field, string $value): array
    {
        if ($field === 'report' && ($name = MakesAFile::nameOf($value)) !== null) {
            return $name;
        }

        foreach (self::CALLED_IN[$field] ?? [] as $group) {
            if (trans()->has("{$group}.{$value}", 'ar', false)) {
                return ['en' => (string) trans()->get("{$group}.{$value}", [], 'en', false), 'ar' => (string) trans()->get("{$group}.{$value}", [], 'ar', false)];
            }
        }

        return self::words("choices.{$field}.{$value}", $value);
    }

    private static function lastOf(string $name): string
    {
        return array_last(explode(self::PART, $name));
    }

    /** @return array{en: string, ar: string} */
    public static function words(string $key, string $otherwise): array
    {
        $in = static function (string $locale) use ($key, $otherwise): string {
            foreach (['workforce_work.'.$key, 'workforce_skills.'.str_replace('fields.', 'takes.', $key)] as $one) {
                if (trans()->has($one, $locale, false) && is_string($said = trans()->get($one, [], $locale, false))) {
                    return $said;
                }
            }

            return str_replace('_', ' ', $otherwise);
        };

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /** @return array{en: string, ar: string} */
    private static function nameOf(LegalEntity $one): array
    {
        return ['en' => (string) $one->displayName('en'), 'ar' => (string) $one->displayName('ar')];
    }
}
