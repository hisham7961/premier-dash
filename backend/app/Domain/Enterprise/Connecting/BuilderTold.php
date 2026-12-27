<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Build\Approving;
use App\Domain\Connect\Build\Difference;
use App\Domain\Connect\Build\Lines;
use App\Domain\Connect\Build\Steps;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Strategy\Said;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use App\Models\User;

/** Connectors written here as a reader is told of them: every code with its sentence, every place with the step it stands in. */
final readonly class BuilderTold
{
    /** So many differences are shown one by one. All of them are counted. */
    private const MOST_SHOWN = 400;

    /** @return array<string, mixed> */
    public function proposal(ConnectProposal $one, User $reader): array
    {
        $company = (int) $one->legal_entity_id;
        $writes = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_BUILD_CONNECTORS, $company);

        return [
            'id' => $one->id, 'key' => $one->key, 'names' => self::names($one->told, $one->key), 'state' => $one->state, 'state_label' => self::word("proposal_states.{$one->state}"), 'came_from' => self::word("came_from.{$one->came_from}"),
            'waiting' => count(Lines::waiting($one->lines)), 'datasets' => self::datasets($one->told), 'by' => $one->creator?->name, 'begun_at' => $one->created_at, 'changed_at' => $one->updated_at,
            'follows' => $one->follows?->version, 'became' => $one->became === null ? null : ['id' => $one->became->id, 'version' => $one->became->version], 'lock_version' => $one->lock_version,
            'may' => array_keys(array_filter(['write' => $writes && $one->isOpen(), 'drop' => $writes && in_array($one->state, [ConnectProposal::OPEN, ConnectProposal::READING], true)])),
        ];
    }

    /** With every step, what is wrong with it and what waits for a word. @return array<string, mixed> */
    public function wholeProposal(ConnectProposal $one, User $reader): array
    {
        $problems = Steps::problems(['key' => $one->key, 'version' => 1] + $one->told);
        $left = $one->left_out;

        return $this->proposal($one, $reader) + [
            'steps' => array_map(static function (string $step) use ($one, $problems): array {
                $faults = array_values(array_filter($problems, static fn (array $its): bool => ($its['step'] ?? Steps::SYSTEM) === $step));
                $part = Steps::part($one->told, $step);

                return [
                    'key' => $step, 'name' => self::word("steps.{$step}.name"), 'says' => self::word("steps.{$step}.says"), 'is_optional' => $step === Steps::MESSAGES,
                    'part' => (object) (isset($part['datasets']) ? ['datasets' => (object) array_map(static fn (array $its): object => (object) $its, $part['datasets'])] + $part : $part),
                    // How they are written: a field of the form, or text beside it.
                    'words' => ['own' => self::kinds('', Steps::ALL[$step]['own']), 'of_a_dataset' => self::kinds('dataset', Steps::ALL[$step]['of_a_dataset'])],
                    'problems' => array_map(self::fault(...), $faults),
                ];
            }, Steps::names()),
            'problems' => count($problems),
            'lines' => array_map(self::line(...), $one->lines),
            'left_out' => array_map(static fn (string $why, int $times): array => ['why' => $why, 'says' => self::word("left_out.{$why}"), 'times' => $times], array_keys((array) ($left['counts'] ?? [])), array_values((array) ($left['counts'] ?? []))),
            'open' => array_map(self::open(...), (array) ($left['open'] ?? [])),
            'questions_found' => (array) ($left['questions'] ?? []),
            'rights_found' => array_values((array) ($left['rights'] ?? [])),
            'pages' => array_map(static fn (array $its): array => ['address' => $its['address'], 'title' => $its['title'] ?? null, 'read' => $its['read'], 'read_on' => $its['read_on'] ?? null, 'why' => $its['why'] === null ? null : self::word("pages_why.{$its['why']}")], $one->pages),
            'proven' => self::proven($one->proven, $one->told),
        ];
    }

    /** @return array<string, mixed> */
    public function version(ConnectManifest $one, User $reader, int $company): array
    {
        $isOwn = $one->legal_entity_id === $company;
        $holds = static fn (string $right): bool => $isOwn && CompanyAuthority::holdsForEntity($reader, $right, $company);
        $isUsed = in_array($one->state, ConnectManifest::USED, true);

        return [
            'id' => $one->id, 'key' => $one->key, 'names' => self::names($one->told, $one->key), 'version' => $one->version, 'state' => $one->state, 'state_label' => self::word("version_states.{$one->state}"), 'datasets' => self::datasets($one->told),
            'is_own' => $isOwn, 'is_shared' => $one->shared_at !== null, 'shared_says' => $isOwn && $one->shared_at !== null && $one->state !== ConnectManifest::IN_FORCE ? self::word('shared_not_in_force') : null, 'because' => $isOwn ? $one->because : null, 'written_by' => $isOwn ? $one->writer?->name : null, 'written_at' => $one->written_at,
            'decided_by' => $isOwn ? $one->decider?->name : null, 'decided_at' => $one->decided_at, 'approval_id' => $isOwn ? $one->approval_id : null,
            'may' => array_keys(array_filter([
                'withdraw' => $one->state === ConnectManifest::WAITING && $holds(Permissions::ENTERPRISE_BUILD_CONNECTORS) && $one->written_by === $reader->id,
                'go_on' => $isUsed && $holds(Permissions::ENTERPRISE_BUILD_CONNECTORS),
                'go_back' => $one->state === ConnectManifest::IN_FORCE && $one->version > 1 && $holds(Permissions::ENTERPRISE_APPROVE_CONNECTORS),
                'stop' => $isUsed && $holds(Permissions::ENTERPRISE_APPROVE_CONNECTORS),
                'share' => $isUsed && $one->shared_at === null && $holds(Permissions::ENTERPRISE_ADMINISTER),
                'keep' => $one->shared_at !== null && $holds(Permissions::ENTERPRISE_ADMINISTER),
            ])),
        ];
    }

    /** Beside the version it follows, with what matters most first. @return array<string, mixed> */
    public function wholeVersion(ConnectManifest $one, User $reader, int $company): array
    {
        $before = $one->legal_entity_id === $company ? Approving::before($one) : null;
        $difference = Difference::of($before?->told, $one->told);

        return $this->version($one, $reader, $company) + [
            'asks' => Difference::inShort($one->told),
            'follows' => $before?->version,
            'counts' => (object) array_count_values(array_column($difference, 'what')),
            'difference' => array_map(static fn (array $its): array => ['what' => $its['what'], 'what_label' => self::word("difference.{$its['what']}"), 'change' => $its['change'], 'change_label' => self::word("changes.{$its['change']}"), 'at' => $its['at'], 'where' => self::place($its['at']), 'before' => $its['before'], 'now' => $its['now'], 'is_part' => $its['is_part']], array_slice($difference, 0, self::MOST_SHOWN)),
            'not_shown' => max(0, count($difference) - self::MOST_SHOWN),
            'proven' => self::proven($one->proven, $one->told),
        ];
    }

    /** What a preview found, with its reasons in words. @param array<string, mixed> $seen @return array<string, mixed> */
    public function preview(array $seen): array
    {
        $field = static fn (string $name): Said => self::named(trans()->has("enterprise_facts.fields.{$name}", 'en', false) ? 'fields' : 'datasets', $name);
        // A word of the contract has a word for people. What a source calls something is left as it calls it.
        $told = static fn (array $its): array => $its['type'] === 'one_of' && is_string($its['value']) && trans()->has("enterprise_facts.words.{$its['value']}", 'en', false) ? ['value_label' => self::named('words', $its['value'])] : [];
        $rows = static function (array $fields) use (&$rows, $field, $told): array {
            return array_map(static fn (array $its): array => ['field' => $its['field'], 'label' => $field($its['field']), 'type' => $its['type'], 'value' => $its['type'] === 'rows' ? array_map($rows, (array) $its['value']) : $its['value']] + $told($its), $fields);
        };

        return [
            'dataset' => ['key' => $seen['dataset'], 'label' => self::named('datasets', $seen['dataset'])],
            'rows' => array_map(static fn (array $its): array => ['fields' => $rows($its['fields'])] + $its, $seen['rows']),
            'refused' => array_map(static fn (array $its): array => ['key' => $its['key'], 'field' => $its['field'], 'why' => $its['why'], 'label' => $its['field'] === null ? null : $field($its['field']), 'says' => self::refused($its['why'])], $seen['refused']),
            'missing' => array_values((array) $seen['missing']),
            'missing_labels' => array_map($field, array_values((array) $seen['missing'])),
            'unknown_words' => array_map(static fn (int|string $word, int $times): array => ['word' => (string) $word, 'times' => $times], array_keys($seen['unknown_words']), array_values($seen['unknown_words'])),
            'without' => self::without($seen['without'] ?? []),
            'untold' => array_map(static fn (string $one): array => ['field' => $one, 'label' => $field($one)], array_values($seen['untold'])),
        ] + $seen;
    }

    /** What reading anew would change. Amounts are told to whoever may see profit, the others learn that there are some. @param array<string, mixed> $told @return array<string, mixed> */
    public function wouldChange(array $told, User $reader): array
    {
        $sees = $reader->hasPermission(Permissions::FINANCE_VIEW_PROFIT);
        $counted = static fn (array $its): array => array_map(static fn (string $name, int $times): array => ['field' => $name, 'label' => self::named('fields', $name), 'times' => $times], array_keys($its), array_values($its));

        return [
            'fields' => $counted($told['fields']), 'not_known' => $counted($told['not_known']), 'months' => array_map(static fn (string $month, int $times): array => ['month' => $month, 'times' => $times], array_map(strval(...), array_keys($told['months'])), array_values($told['months'])),
            'money' => $sees ? array_map(static fn (array $its): array => ['label' => self::amount($its['field']), 'decimals' => CurrencyPrecision::for((string) $its['currency'])] + $its, $told['money']) : [], 'money_is_hidden' => ! $sees && $told['money'] !== [],
        ] + $told;
    }

    /** An amount of a row, or of the rows inside it. */
    private static function amount(string $field): Said
    {
        [$part, $its] = str_contains($field, '.') ? explode('.', $field, 2) : [null, $field];

        return $part === null ? self::named('fields', $its) : self::word('place_2', ['a' => self::named('datasets', $part), 'b' => self::named('fields', $its)]);
    }

    /** @param  array<string, array<string, mixed>>  $contracts  @return list<array<string, mixed>> */
    public function contracts(array $contracts): array
    {
        return array_values(array_map(static fn (array $told, string $key): array => ['key' => $key, 'names' => $told['names'], 'version' => $told['version'], 'contract' => (string) $told['api']['version'], 'datasets' => self::datasets($told), 'documents' => $told['api']['documents'] ?? []], $contracts, array_keys($contracts)));
    }

    /** Which datasets there are, each with its fields, for whoever says what is which. @return list<array<string, mixed>> */
    public static function whatCanBeTold(): array
    {
        $fields = static fn (array $all): array => array_values(array_map(static fn (string $name, $field): array => ['key' => $name, 'name' => self::named('fields', $name), 'type' => $field->type, 'must' => $field->isRequired], array_keys($all), $all));

        return array_values(array_map(static fn (string $key, $set): array => ['key' => $key, 'name' => self::named('datasets', $key), 'fields' => $fields($set->fields), 'children' => array_values(array_map(static fn (string $child, $its): array => ['key' => $child, 'name' => self::named('datasets', $child), 'fields' => $fields($its->fields)], array_keys($set->children), $set->children))], array_keys(Datasets::all()), Datasets::all()));
    }

    /** @param  array{at: string, why: string}  $one  @return array<string, mixed> */
    private static function fault(array $one): array
    {
        return ['at' => $one['at'], 'where' => self::place($one['at']), 'why' => $one['why'], 'says' => trans()->has("enterprise_wire.fault.{$one['why']}", 'en', false) ? Said::of("enterprise_wire.fault.{$one['why']}") : self::word('fault_other')];
    }

    /** @param  array<string, mixed>  $one  @return array<string, mixed> */
    private static function line(array $one): array
    {
        return ['id' => $one['id'], 'at' => $one['at'], 'where' => self::place($one['at']), 'step' => Steps::of($one['at']), 'value' => $one['value'], 'because' => self::word("because.{$one['because']}"), 'sure' => $one['sure'], 'sure_label' => self::word("sure.{$one['sure']}"),
            'by' => self::word("by.{$one['by']}"), 'passage' => $one['says'], 'source' => $one['source'], 'needs_a_person' => $one['needs'], 'state' => $one['state'], 'state_label' => self::word("line_states.{$one['state']}")];
    }

    /** What only a person can say. @return array<string, mixed> */
    private static function open(string $code): array
    {
        [$what, $of, $name] = [...explode(':', $code, 3), null, null];
        $dataset = $of !== null && isset(Datasets::all()[$of]) ? self::named('datasets', $of) : null;

        return ['code' => $code, 'says' => self::word("open.{$what}", ['dataset' => $dataset ?? '', 'name' => $dataset === null ? (string) $of : (string) $name])];
    }

    /** A place of a description as a person says it: the dataset, the field, or the part it is about. */
    private static function place(string $at): Said
    {
        $steps = explode('.', $at);
        $words = [];

        foreach ($steps as $nth => $step) {
            if ($step === 'datasets' || is_numeric($step)) {
                continue;
            }

            $words[] = match (true) {
                $nth === 1 && $steps[0] === 'datasets' && isset(Datasets::all()[$step]) => self::named('datasets', $step),
                ($steps[$nth - 1] ?? '') === 'map' => trans()->has("enterprise_facts.fields.{$step}", 'en', false) ? self::named('fields', $step) : $step,
                $step === 'map' => null,
                trans()->has("enterprise_builder.words.{$step}", 'en', false) => self::word("words.{$step}"),
                default => $step,
            };
        }

        $words = array_slice(array_values(array_filter($words, static fn (mixed $one): bool => $one !== null)), 0, 4) ?: [$at];

        return count($words) === 1
            ? self::word('place_1', ['a' => $words[0]])
            : self::word('place_'.count($words), array_combine(array_slice(['a', 'b', 'c', 'd'], 0, count($words)), $words));
    }

    private static function named(string $kind, string $name): Said
    {
        return trans()->has("enterprise_facts.{$kind}.{$name}", 'en', false) && preg_match('/^[a-z0-9_]+$/D', $name) === 1 ? Said::of("enterprise_facts.{$kind}.{$name}") : self::word('place_1', ['a' => $name]);
    }

    private static function refused(string $why): Said
    {
        foreach (["enterprise_facts.refused.{$why}", "enterprise_builder.refused.{$why}"] as $key) {
            if (preg_match('/^[a-z_]+$/D', $why) === 1 && trans()->has($key, 'en', false)) {
                return Said::of($key);
            }
        }

        return self::word('refused.other');
    }

    /** @param  array<string, mixed>  $proven  @param  array<string, mixed>  $told  @return list<array<string, mixed>> */
    private static function proven(array $proven, array $told): array
    {
        return array_values(array_map(static fn (array $one, string $dataset): array => ['dataset' => $dataset, 'label' => self::named('datasets', $dataset), 'came' => $one['came'], 'taken' => $one['taken'], 'refused' => $one['refused'], 'at' => $one['at'], 'still_holds' => $one['digest'] === Steps::digestOf($told, $dataset), 'without' => self::without($one['without'] ?? [])], $proven, array_keys($proven)));
    }

    /** What a try left out, in words. @param list<string> $words @return list<array{key: string, label: Said}> */
    private static function without(array $words): array
    {
        return array_map(static fn (string $one): array => ['key' => $one, 'label' => self::word("words.{$one}")], $words);
    }

    /** @param  array<string, mixed>  $told  @return list<array{key: string, label: Said}> */
    private static function datasets(array $told): array
    {
        return array_map(static fn (string $key): array => ['key' => $key, 'label' => self::named('datasets', $key)], array_map(strval(...), array_keys((array) ($told['datasets'] ?? []))));
    }

    /** @param  list<string>  $words  @return list<array{key: string, as: string, name: Said}> */
    private static function kinds(string $where, array $words): array
    {
        return array_map(static fn (string $word): array => ['key' => $word, 'as' => Steps::WORDS[$where][$word] ?? Steps::TEXT, 'name' => self::word("words.{$word}")], $words);
    }

    /** @param  array<string, mixed>  $told  @return array{en: string, ar: string} */
    private static function names(array $told, string $key): array
    {
        $of = static fn (string $locale): string => is_string($told['names'][$locale] ?? null) && $told['names'][$locale] !== '' ? $told['names'][$locale] : $key;

        return ['en' => $of('en'), 'ar' => $of('ar')];
    }

    /** @param  array<string, mixed>  $with */
    private static function word(string $key, array $with = []): Said
    {
        return Said::of("enterprise_builder.{$key}", $with);
    }
}
