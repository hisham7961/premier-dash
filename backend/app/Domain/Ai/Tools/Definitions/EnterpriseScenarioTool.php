<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\Desk;
use App\Domain\Enterprise\WhatIf\Grounds;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\Refused;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\WhatIf\Models\ModelLever;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModel;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Center\InTurn;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * One question of the what-if page, worked out by the same model a person asks there. It keeps nothing: whoever wants to
 * keep an answer, or lay it before the board, does that on the page with their own hand.
 */
final class EnterpriseScenarioTool extends EnterpriseTool
{
    /** So many things may be supposed at once. */
    private const int MOST = 24;

    /** Campaigns, ways or products whose values are told one by one. */
    private const int MOST_PARTS = 10;

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly Desk $desk, private readonly Grounds $grounds)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_scenario';
    }

    public function purpose(): string
    {
        return 'What would follow if something were different: another advertising budget, price, fee, way of bringing goods in, or wait for money. Without a question it lists the questions the reader may ask. With a question alone it tells what the answer would rest on: each value as it is today, or that it is not known. With what is supposed it works the answer out in a careful, a middle and a hopeful case, and says what speaks against it. It works out and changes nothing; every figure in it is supposed and none of them happened.';
    }

    protected function needs(): array
    {
        return [Permissions::ENTERPRISE_SIMULATE];
    }

    /** @return list<string> */
    public function opens(array $arguments): array
    {
        return array_values(array_unique([Permissions::ENTERPRISE_SIMULATE, ...($this->grounds->find((string) ($arguments['question'] ?? ''))?->permissions() ?? []), ...parent::opens($arguments)]));
    }

    protected function takes(): array
    {
        return [
            'question' => ['type' => 'string', 'enum' => array_map(static fn (ScenarioModel $one): string => $one->key(), array_values(ScenarioModels::all())), 'description' => 'The question, as the list gives it.'],
            'suppose' => ['type' => 'array', 'maxItems' => self::MOST, 'description' => 'What is supposed to be different. All else stays as it is today. An empty list works out how it goes on if nothing changes.', 'items' => [
                'type' => 'object', 'properties' => [
                    'lever' => ['type' => 'string', 'description' => 'What is different, by its key.'],
                    'value' => ['type' => 'string', 'description' => 'The value it would have, as a plain decimal in the unit that is told.'],
                    'part' => ['type' => 'string', 'description' => 'The key of one part, such as one campaign, where only that one differs.'],
                ], 'required' => ['lever', 'value'], 'additionalProperties' => false,
            ]],
            ...self::days(),
            'currency' => ['type' => 'string', 'description' => 'The currency of all amounts, as a code of three letters.'],
        ];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $key = (string) ($arguments['question'] ?? '');

        if ($key === '') {
            $lines->table('models', EnterpriseLines::word('titles.scenario'), ['view' => EnterpriseLines::word('columns.view'), 'question' => EnterpriseLines::word('columns.what'), 'about' => EnterpriseLines::word('columns.about')],
                array_values(array_map(static fn (TellsAGround $one): array => ['view' => ['code' => $one->model()], 'question' => Page::word('questions.'.$one->model()), 'about' => Page::word('about.'.$one->model())], $this->grounds->openTo($reader))));

            return null;
        }

        $currency = strtoupper((string) ($arguments['currency'] ?? FigureNow::currencyOf($company)));
        preg_match('/^[A-Z]{3}$/', $currency) === 1 || throw ToolRefused::badArguments('currency has to be a code of three letters.');
        $ask = new Asked($reader, [(int) $company->id], self::range($arguments), $currency);

        $supposed = $this->supposed($arguments);

        try {
            [$model, $ground] = $this->desk->question($key, $ask);
        } catch (Refused $no) {
            // Whether the question is there and not for this reader is not said: a person is answered the same.
            throw ToolRefused::badArguments(implode(' ', array_map(static fn (array $one): string => $one['said']->in('en'), $no->because)));
        }

        if ($supposed === null) {
            $days = $this->ground($lines, $model, $ground->of($ask), $currency) ?? $ask->days;
        } else {
            try {
                $tried = $this->desk->try($key, $ask, $supposed['parts'] === [] ? ['whole' => $supposed['whole']] : ['whole' => $supposed['whole'], 'parts' => self::parts($supposed['parts'], $ground->of($ask))]);
                $lines->blocks($tried->page()->blocks());
                $lines->version($model->key().' '.$tried->version);
                $lines->restsOn(null, Page::word('questions.'.$key), EnterpriseLines::word('of_a_question'), EnterpriseLines::word('worked_out_now'), $tried->ask->days->startDate(), $tried->ask->days->endDate(), null, $tried->version);
                $days = $tried->ask->days;
            } catch (Refused $no) {
                // What it lacks is an answer as well: it is told beside what is known.
                foreach ($no->because as $at => $one) {
                    $lines->found('cannot_be_worked_out.'.$at, $one['said'], 'notable');
                }

                $days = $this->ground($lines, $model, $ground->of($ask), $currency) ?? $ask->days;
            }
        }

        $lines->beside('supposed', EnterpriseLines::word($supposed === null ? 'as_it_stands' : 'supposed'));

        return ['start' => $days->startDate(), 'end' => $days->endDate()];
    }

    /** What an answer would rest on, as it stands today. */
    private function ground(EnterpriseLines $lines, ScenarioModel $model, GroundTold $told, string $currency): ?DateRange
    {
        $this->today($lines, $model, 'today', $model->levers(), $told->whole, $currency);

        foreach (array_slice($told->parts, 0, self::MOST_PARTS, true) as $part => $its) {
            $this->today($lines, $model, (string) $part, $model->leversOfAPart(), $its['values'], $currency, $its['name']);
        }

        foreach ($told->notes as $at => $note) {
            $lines->beside('note.'.$at, $note);
        }

        $lines->thereIsMore(count($told->parts) > self::MOST_PARTS);

        return $told->days;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{whole: array<string, string>, parts: array<string, array<string, string>>}|null
     */
    private function supposed(array $arguments): ?array
    {
        $said = $arguments['suppose'] ?? null;

        if (! is_array($said)) {
            return null;
        }

        count($said) <= self::MOST || throw ToolRefused::badArguments('at most '.self::MOST.' things may be supposed at once.');
        [$whole, $parts] = [[], []];

        foreach ($said as $one) {
            [$lever, $value, $part] = [$one['lever'] ?? null, $one['value'] ?? null, $one['part'] ?? null];
            $isTold = is_string($lever) && preg_match('/^[a-z][a-z_]{0,39}$/', $lever) === 1 && (is_string($value) || is_int($value)) && preg_match('/^-?\d{1,13}(\.\d{1,6})?$/', (string) $value) === 1
                && ($part === null || is_string($part) && preg_match('/^[a-z][a-z0-9_:.-]{0,79}$/i', $part) === 1);
            $isTold || throw ToolRefused::badArguments('each thing supposed needs a lever and a value, a plain decimal, and may name one part by its key.');
            $part === null ? $whole[$lever] = (string) $value : $parts[$part][$lever] = (string) $value;
        }

        return ['whole' => $whole, 'parts' => $parts];
    }

    /**
     * @param  list<ModelLever>  $levers
     * @param  array<string, Present>  $now
     */
    private function today(EnterpriseLines $lines, ScenarioModel $model, string $key, array $levers, array $now, string $currency, ?string $name = null): void
    {
        $lines->table($key, $name ?? EnterpriseLines::word('titles.levers'), [
            'view' => EnterpriseLines::word('columns.view'), 'lever' => EnterpriseLines::word('columns.lever'), 'today' => EnterpriseLines::word('columns.today'), 'state' => EnterpriseLines::word('columns.state'),
            'unit' => EnterpriseLines::word('columns.unit'),
        ], array_map(static fn (ModelLever $one): array => [
            'view' => ['code' => $one->key], 'lever' => Page::word('levers.'.$model->key().'.'.$one->key), 'today' => self::number(($its = $now[$one->key] ?? null)?->value ?? $one->usual, $one, $currency),
            'state' => EnterpriseLines::word('known.'.($its?->value !== null || $one->usual === null ? $its?->state ?? Present::NOT_KNOWN : 'usual')),
            'unit' => EnterpriseLines::word('units.'.$one->unit),
        ], $levers));
        $lines->holdBack(array_any($now, static fn (Present $one): bool => $one->state === Present::WITHHELD));
    }

    /** @return array<string, mixed>|null */
    private static function number(?string $value, ModelLever $lever, string $currency): ?array
    {
        return $value === null ? null : ['state' => 'ok', 'value' => $value, ...($lever->unit === Unit::MONEY ? ['currency' => $currency] : []), 'meta' => ['units' => [$lever->unit]]];
    }

    /**
     * Every part as it stands, and what is supposed of some of them: a part that is not named would be left out of the answer.
     *
     * @param  array<string, array<string, string>>  $supposed
     * @return list<array{key: string, values: array<string, string>}>
     */
    private static function parts(array $supposed, GroundTold $told): array
    {
        array_diff_key($supposed, $told->parts) === [] || throw ToolRefused::badArguments('there is no such part. Without anything supposed the question tells its parts.');

        return array_map(static fn (int|string $key): array => ['key' => (string) $key, 'values' => $supposed[$key] ?? []], array_keys($told->parts));
    }
}
