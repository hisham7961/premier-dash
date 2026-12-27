<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Fabric\Datasets\Datasets;

/**
 * Makes lines for a manifest out of what was described: for each dataset the question that fits it best, how its pages
 * are turned, how only what is new is asked for, and which place goes into which field. What nothing speaks for is
 * left open and told as open. The same description always gives the same lines.
 */
final readonly class Proposing
{
    /** What the things of a dataset are called in an address. The first fits best. */
    /** What stands for whoever connects an account, until somebody writes it better. */
    private const HOW = [
        'en' => 'Have a right made for this platform alone in the settings of the system, one that only reads, and enter it here.',
        'ar' => 'اطلب إنشاء صلاحية لهذه المنصة وحدها من إعدادات النظام، للقراءة فقط، ثم أدخلها هنا.',
    ];

    private const CALLED = [
        'orders' => ['orders', 'sales', 'order'], 'returns' => ['returns', 'refund_requests'], 'listings' => ['products', 'listings', 'items', 'catalog', 'offers'], 'promotions' => ['promotions', 'coupons', 'discounts'],
        'charges' => ['payments', 'charges', 'transactions', 'captures'], 'refunds' => ['refunds'], 'disputes' => ['disputes', 'chargebacks'], 'payouts' => ['payouts', 'settlements', 'transfers', 'remittances'],
        'movements' => ['bank_transactions', 'movements', 'statement', 'statements'], 'balances' => ['balances', 'balance'], 'parcels' => ['shipments', 'parcels', 'deliveries', 'waybills', 'tracking'], 'stock' => ['stock', 'inventory', 'stock_levels', 'inventory_levels'],
        'supplies' => ['purchase_orders', 'supplies'], 'freights' => ['freights', 'consignments'], 'campaigns' => ['campaigns'], 'creatives' => ['creatives', 'ads'], 'ad_days' => ['insights', 'ad_reports', 'spend'], 'subscriptions' => ['subscriptions', 'memberships'],
        'plans' => ['plans', 'price_plans'], 'bills' => ['invoices', 'bills'], 'cost_lines' => ['costs', 'billing_lines', 'usage_costs'], 'usage_days' => ['usage', 'metrics', 'usage_records'], 'service_checks' => ['checks', 'uptime', 'monitors'],
        'incidents' => ['incidents', 'outages'], 'resources' => ['resources', 'servers', 'instances'], 'work_items' => ['issues', 'tickets', 'releases', 'milestones'],
    ];

    private const SINCE = ['updated_since', 'updated_at_min', 'modified_since', 'changed_since', 'updated_after', 'modified_after', 'updated_from', 'since', 'updated_at[gte]', 'last_modified_from'];

    private const FROM = ['from', 'start_date', 'date_from', 'from_date', 'startdate', 'start', 'created_after', 'created_from'];

    private const TO = ['to', 'end_date', 'date_to', 'to_date', 'enddate', 'end', 'created_before', 'created_to'];

    private const SIZE = ['limit', 'per_page', 'page_size', 'pagesize', 'size', 'perpage', 'count', 'max_results', 'maxresults'];

    private const CURSOR = ['cursor', 'page_token', 'pagetoken', 'next_token', 'nexttoken', 'after', 'starting_after', 'continuation_token'];

    private const NEXT = ['next_cursor', 'nextcursor', 'next_page_token', 'nextpagetoken', 'next_token', 'nexttoken', 'next', 'cursor', 'end_cursor', 'continuation_token'];

    private const MORE = ['has_more', 'hasmore', 'more', 'has_next', 'has_next_page', 'hasnextpage'];

    private const ALL_OF_THEM = ['total', 'total_count', 'totalcount', 'total_items', 'total_results', 'count_all'];

    private const ALL_PAGES = ['total_pages', 'totalpages', 'last_page', 'pages', 'page_count'];

    public function __construct(private Mappings $mappings) {}

    /**
     * @param  string  $by  `description`, `pages` or `model`
     * @return array{lines: list<array<string, mixed>>, open: list<string>, questions: list<array{method: string, path: string, name: string, dataset: ?string, source: string}>}
     */
    public function from(Described $told, string $by): array
    {
        $lines = [];
        $open = [];

        [$chosen, $all] = $this->chosen($told->questions);

        if ($told->hosts !== []) {
            // One yes takes all of them on, so each stands there with the words that name it.
            $hosts = [];

            foreach ($told->hosts as $one) {
                count($hosts) < 20 && $hosts[$one['host']] ??= $one;
            }

            $hosts = array_values($hosts);
            $says = count($hosts) === 1 ? $hosts[0]['says'] : implode("\n", array_map(static fn (array $one): string => "{$one['host']}: ".self::around((string) $one['says'], $one['host']), $hosts));
            $lines[] = Lines::line('hosts', array_column($hosts, 'host'), 'told_there', Lines::LIKELY, $by, $says, implode(' ', array_unique(array_column($hosts, 'source'))));
        } else {
            $open[] = 'host';
        }

        if ($told->signsIn !== []) {
            $rights = array_values(array_unique(array_merge([], ...array_values(array_map(static fn (Question $one): array => $one->rights, $chosen)))));
            // One that could write is never proposed: whoever writes the connector looks for a narrower one.
            $wide = array_values(array_filter($rights, ManifestCheck::isWide(...)));
            $lines[] = Lines::line('auth', $told->signsIn[0]['auth'] + ['reads' => array_values(array_diff($rights, $wide)), 'how' => self::HOW], 'told_there', Lines::LIKELY, $by, $told->signsIn[0]['says'], $told->signsIn[0]['source']);
            array_push($open, ...array_map(static fn (string $one): string => 'right_too_wide:'.mb_substr($one, 0, 80), $wide));
        } else {
            $open[] = 'sign_in';
        }

        if ($told->pace !== null) {
            $lines[] = Lines::line('limits', ['every_ms' => $told->pace['ms'], 'again_after' => 'Retry-After'], 'told_there', Lines::LIKELY, $by, $told->pace['says'], $told->pace['source']);
        } else {
            $open[] = 'limits';
        }

        $base = $told->hosts[0]['base'] ?? '';
        [$typed, $within] = [[], []];

        foreach ($chosen as $dataset => $question) {
            foreach (self::placesIn($question->path) as $name => $key) {
                $within[$question->source] ??= $question->says === null || LooksLikeAKey::inText($question->says) ? $question->path : $question->says;
                $typed[$key] = ['key' => $key, 'pattern' => '/^[A-Za-z0-9_-]{1,80}$/', 'names' => ['en' => $name, 'ar' => $name]];
            }
            array_push($lines, ...$this->dataset($dataset, $question, $base, $told->hosts[0]['host'] ?? null, $by));
            $question->fields === [] && $open[] = "fields:{$dataset}";
            $filled = [...array_keys(self::pages($question)[1]), ...array_keys(self::since($question)[1])];

            foreach (array_keys(array_filter($question->takes + $question->body, static fn (array $one): bool => $one['required'])) as $name) {
                in_array((string) $name, array_map(strval(...), $filled), true) || $open[] = "asks_for:{$dataset}:".mb_substr((string) $name, 0, 60);
            }
        }

        $typed === [] || $lines[] = Lines::line('settings', array_values($typed), 'stands_in_the_path', Lines::LIKELY, $by, implode("\n", $within), implode(' ', array_keys($within)));
        $chosen === [] && $open[] = 'questions';
        // What proves that a right works and what the account is called is known only to somebody who knows the system.
        array_push($open, 'probe', 'sources');

        return ['lines' => $lines, 'open' => $open, 'questions' => array_slice($all, 0, 300)];
    }

    /** So much of a passage that the name of the server is in it. */
    private static function around(string $says, string $host): string
    {
        return mb_substr($says, max(0, (int) mb_stripos($says, $host) - 60), 160);
    }

    /**
     * For each dataset the question that is called like it, is about many and tells its rows.
     *
     * @param  list<Question>  $questions
     * @return array{0: array<string, Question>, 1: list<array{method: string, path: string, name: string, dataset: ?string, source: string}>}
     */
    private function chosen(array $questions): array
    {
        [$best, $all] = [[], []];

        foreach ($questions as $question) {
            [$its, $points] = [null, 0];

            foreach (self::CALLED as $dataset => $names) {
                $now = isset(Datasets::all()[$dataset]) ? self::fits($question, $names) : 0;
                $now > $points && [$its, $points] = [$dataset, $now];
            }

            $all[] = ['method' => $question->method, 'path' => $question->path, 'name' => $question->name, 'dataset' => $its, 'source' => $question->source];

            if ($its !== null && ! $question->isAboutOne() && $points > ($best[$its][1] ?? 0)) {
                $best[$its] = [$question, $points];
            }
        }

        return [array_map(static fn (array $one): Question => $one[0], $best), $all];
    }

    /** @param  list<string>  $names */
    private static function fits(Question $question, array $names): int
    {
        $steps = array_values(array_filter(explode('/', strtolower($question->path)), static fn (string $one): bool => $one !== '' && ! str_contains($one, '{')));
        $last = str_replace(['-', '.json'], ['_', ''], (string) array_last($steps));
        $nth = array_search($last, $names, true);
        // `orders/search` is about orders as well.
        $nth = $nth === false && in_array($last, ManifestCheck::READING_WORDS, true) ? array_search(str_replace('-', '_', (string) ($steps[count($steps) - 2] ?? '')), $names, true) : $nth;

        return $nth === false ? 0 : 100 - 10 * (int) $nth - 3 * substr_count($question->path, '/') + ($question->rows !== null ? 20 : 0) + min(10, count($question->fields)) - ($question->method === 'POST' ? 5 : 0);
    }

    /** @return list<array<string, mixed>> */
    private function dataset(string $dataset, Question $question, string $base, ?string $first, string $by): array
    {
        $at = "datasets.{$dataset}";
        [$pages, $words, $size] = self::pages($question);
        [$since, $asked] = self::since($question);
        $query = $words + $asked;
        $places = self::placesIn($question->path);
        // One written with its server is whole as it is, and is asked there and nowhere else.
        $ask = ['method' => $question->method, ...($question->host === null || $question->host === $first ? [] : ['host' => $question->host]), 'path' => ($question->host === null ? rtrim($base, '/') : '').str_replace(array_map(static fn (string $one): string => '{'.$one.'}', array_keys($places)), array_map(static fn (string $one): string => '{'.$one.'}', array_values($places)), $question->path)];

        if ($question->method === 'POST') {
            // That it changes nothing is left open: a person says it, with the page that does.
            $query === [] || $ask['body'] = $query;
        } elseif ($query !== []) {
            $ask['query'] = $query;
        }

        $size === null || $ask['size'] = $size;
        // The question itself is left out with a passage that holds a key; what is told beside it only loses the passage.
        $says = $question->says !== null && LooksLikeAKey::inText($question->says) ? null : $question->says;
        $lines = [Lines::line("{$at}.ask", $ask, 'called_so', Lines::LIKELY, $by, $question->says, $question->source), Lines::line("{$at}.pages", $pages, $pages['kind'] === 'none' ? 'no_pages_told' : 'told_there', $pages['kind'] === 'none' ? Lines::GUESSED : Lines::LIKELY, $by, $says, $question->source)];
        $lines[] = Lines::line("{$at}.rows", $question->rows ?? '', $question->rows === null ? 'answer_not_told' : 'told_there', $question->rows === null ? Lines::GUESSED : Lines::LIKELY, $by, $says, $question->source);
        $lines[] = Lines::line("{$at}.by", $since, $since['kind'] === 'none' ? 'nothing_told_of_changes' : 'told_there', $since['kind'] === 'none' ? Lines::GUESSED : Lines::LIKELY, $by, $says, $question->source);
        $lines[] = Lines::line("{$at}.every_minutes", ['least' => 15, 'usual' => $since['kind'] === 'none' ? 1_440 : 60], 'usual', Lines::GUESSED, $by);

        return [...$lines, ...$this->mappings->propose(Datasets::get($dataset), $question->fields, $by)];
    }

    /** What has to be filled into an address, by its name there, as the key of a setting. @return array<string, string> */
    private static function placesIn(string $path): array
    {
        preg_match_all('/\{([^{}\/]{1,60})\}/', $path, $found);
        $places = [];

        foreach ($found[1] as $name) {
            $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name))), '_');
            $key = preg_match('/^[a-z]/', $key) === 1 ? substr($key, 0, 36) : 'n'.substr($key, 0, 35);
            $places[$name] = in_array($key, Blanks::WORDS, true) ? "the_{$key}" : $key;
        }

        return $places;
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>, 2: ?int} */
    private static function pages(Question $question): array
    {
        $takes = $question->takes + $question->body;
        $size = self::named($takes, self::SIZE);
        $many = $size === null ? null : max(1, min(250, (int) (is_numeric($takes[$size]['example']) ? $takes[$size]['example'] : 100)));
        $words = $size === null ? [] : [$size => '{size}'];
        $beside = static fn (array $names): ?string => array_find(array_keys($question->around), static fn (string $place): bool => in_array(strtolower((string) array_last(explode('.', $place))), $names, true) && Place::isOne($place));

        $cursor = self::named($takes, self::CURSOR);
        $next = $beside(self::NEXT);

        if ($cursor !== null && $next !== null) {
            $more = $beside(self::MORE);

            return [['kind' => 'cursor', 'param' => $cursor, 'next' => $next, ...($more === null ? [] : ['more' => $more])], $words + [$cursor => '{cursor}'], $many];
        }

        foreach (['number' => ['page', 'page_number', 'pagenumber', 'page_no'], 'offset' => ['offset', 'skip', 'start_index']] as $kind => $names) {
            $param = self::named($takes, $names);

            if ($param !== null) {
                $of = $beside(self::ALL_OF_THEM);
                $ofPages = $kind === 'number' ? $beside(self::ALL_PAGES) : null;
                $told = $of !== null ? ['of' => $of, 'of_is' => 'rows'] : ($ofPages !== null ? ['of' => $ofPages, 'of_is' => 'pages'] : []);

                return [['kind' => $kind, 'param' => $param, ...($kind === 'number' ? ['from' => 1] : []), ...$told], $words + [$param => $kind === 'number' ? '{page}' : '{offset}'], $many ?? 100];
            }
        }

        return [['kind' => 'none'], $words, $many];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private static function since(Question $question): array
    {
        $takes = $question->takes + $question->body;
        $as = static fn (string $name): string => match ($takes[$name]['kind']) {
            'day' => 'day', 'number', 'unix' => 'unix', 'ms' => 'ms', default => 'iso'
        };

        if (($since = self::named($takes, self::SINCE)) !== null) {
            return [['kind' => 'changed', 'overlap_minutes' => 10, 'as' => $as($since)], [$since => '{since}']];
        }

        if (($from = self::named($takes, self::FROM)) !== null && ($to = self::named($takes, self::TO)) !== null) {
            return [['kind' => 'day', 'overlap_days' => 3, 'as' => $as($from)], [$from => '{since}', $to => '{until}']];
        }

        return [['kind' => 'none'], []];
    }

    /** @param  array<string, array{required: bool, kind: ?string, example: mixed, words: list<string>}>  $takes  @param  list<string>  $names */
    private static function named(array $takes, array $names): ?string
    {
        foreach ($names as $name) {
            foreach (array_keys($takes) as $its) {
                if (strtolower((string) $its) === $name) {
                    return (string) $its;
                }
            }
        }

        return null;
    }
}
