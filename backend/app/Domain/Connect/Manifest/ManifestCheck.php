<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Reading\Table;
use App\Domain\Connect\Way\Signers\Hmac;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Fabric\Intake\Reads as WhatWasTaken;
use App\Models\ConnectSource;

/**
 * Holds a manifest to its contract, whoever wrote it: it came with the platform, a person built it or a model
 * proposed it. Each fault is a word and the place it stands at. What finds nothing here can ask only for what it
 * names, by GET or by a POST that is told to read, at hosts it names, and can put nothing into the address of a
 * question but what is escaped for its place.
 */
final class ManifestCheck
{
    public const AREAS = ['commerce', 'marketing', 'payments', 'banking', 'logistics', 'technology', 'own'];

    public const PAGES = ['none', 'number', 'offset', 'cursor', 'link', 'address', 'days'];

    public const BY = ['changed', 'day', 'cursor', 'none', 'numbers'];

    public const SIGNS_IN = ['none', 'header', 'bearer', 'basic', 'query', 'refresh', 'client', 'signed'];

    public const ANSWERS = ['json', 'csv', 'xml', 'text'];

    /** The last word of a path that may be asked by POST. */
    public const READING_WORDS = ['search', 'query', 'report', 'reports', 'list', 'graphql', 'searchstream', 'runreport', 'batchrunreports', 'get', 'details', 'status', 'token'];

    /**
     * A path that ends in another word and still only reads, by connector: the path and why. Whoever adds one shows it
     * in `ReadingPostsTest` too.
     *
     * @var array<string, array<string, string>>
     */
    public const READING_POSTS = [
        'aws' => ['/' => 'What is asked stands in the header X-Amz-Target, which is held to the words for reading: GetCostAndUsage answers with costs: https://docs.aws.amazon.com/aws-cost-management/latest/APIReference/API_GetCostAndUsage.html'],
        'azure' => ['/providers/Microsoft.ResourceGraph/resources' => 'It answers one question about what stands there and has no way to change it: https://learn.microsoft.com/en-us/azure/governance/resource-graph/overview'],
        'google_cloud' => ['/bigquery/v2/projects/{export}/queries' => 'https://docs.cloud.google.com/bigquery/docs/reference/rest/v2/jobs/query'],
        'fedex' => ['/track/v1/trackingnumbers' => 'https://developer.fedex.com/api/en-us/catalog/track/v1/docs.html'],
        'amazon_ads' => [
            '/adsApi/v1/create/reports' => 'It orders a report and changes nothing in the account: https://d1y2lf8k3vrkfu.cloudfront.net/openapi/en-us/dest/AmazonAdsAPIALLReportsContract_prod_3p.json',
            '/adsApi/v1/query/advertiserAccounts' => 'It lists accounts: https://d1y2lf8k3vrkfu.cloudfront.net/openapi/en-us/dest/AmazonAdsAPIALLAdvertiserAccountsContract_prod_3p.json',
            '/adsApi/v1/query/campaigns' => 'It lists campaigns: https://d1y2lf8k3vrkfu.cloudfront.net/openapi/en-us/dest/AmazonAdsAPIALLCampaignsContract_prod_3p.json',
        ],
        'microsoft_ads' => [
            '/Reporting/v13/GenerateReport/Submit' => 'It orders a report and changes nothing in the account: https://learn.microsoft.com/en-us/advertising/reporting-service/submitgeneratereport?view=bingads-13',
            '/Reporting/v13/GenerateReport/Poll' => 'It looks whether that report is ready: https://learn.microsoft.com/en-us/advertising/reporting-service/pollgeneratereport?view=bingads-13',
            '/CampaignManagement/v13/Campaigns/QueryByAccountId' => 'It lists campaigns: https://learn.microsoft.com/en-us/advertising/campaign-management-service/getcampaignsbyaccountid?view=bingads-13',
        ],
    ];

    /** A path or a word of a query that says it changes something, whatever the method is. */
    private const CHANGES = '~(?:^|[/_.:=-])(?:create|update|delete|remove|cancel|void|send|pay|transfer|approve|activate|deactivate|archive|publish|upload|insert|import|mutate|write|destroy|set|add|edit|refund|close|reopen|confirm|capture|reset|reject|accept|ship|dispatch|fulfil|fulfill|complete|enable|disable|revoke)(?:$|[/_.:-])~i';

    /** Words at the end of a path that name a state as well as a question about it: by POST, `/orders/9/status` may do either. */
    public const READS_OR_CHANGES = ['status', 'details', 'get'];

    /** What a question about a state says of it is which thing is meant, and never the state itself. */
    private const A_STATE = '~(?:^|_)(?:status|state)(?:_(?:id|code|name|to))?$~';

    private const WIDE_RIGHT = '~(?:^|[^a-z])(?:write|readwrite|manage|manager|admin|full_access|create|insert|delete|edit|update|modify|publish|\*)(?:$|[^a-z])~i';

    /** The last word of the path where a right is exchanged, as letters alone; or one of `AFTER_A_TOKEN` behind one. */
    private const TOKEN_WORDS = ['token', 'tokens', 'accesstoken', 'accesstokens', 'refreshtoken', 'oauth'];

    private const AFTER_A_TOKEN = ['get', 'create', 'refresh', 'grant', 'exchange', 'bearer'];

    /**
     * A path at which a right is exchanged though its last word does not say so, by connector: the path and why.
     *
     * @var array<string, array<string, string>>
     */
    public const EXCHANGES = [
        'noon' => ['/identity/public/v1/api/login' => 'A claim signed by the service account is answered with the cookies of a session: https://noon-docs.noonpartners.dev/llms.txt'],
    ];

    /** What may stand in an exchange, as letters alone: who asks, with which right, for which. */
    private const EXCHANGED = [
        'granttype', 'responsetype', 'scope', 'scopes', 'resource', 'audience', 'code', 'authcode', 'codeverifier', 'redirecturi', 'assertion', 'clientassertion', 'clientassertiontype',
        'clientid', 'clientsecret', 'clientkey', 'appid', 'appkey', 'appsecret', 'apikey', 'apisecret', 'key', 'secret', 'token', 'accesstoken', 'refreshtoken', 'fbexchangetoken',
        'username', 'password', 'account', 'accountid', 'merchantid', 'tenant', 'tenantid', 'defaultprojectcode',
    ];

    /** Names under which a question says what is to be done. */
    private const SAYS_WHAT_TO_DO = ['_method', 'method', 'action', '_action', 'cmd', 'command', 'do'];

    /** Text that changes something in a language of questions, at its beginning or behind another part of it. */
    private const TEXT_CHANGES = '~(?:^|[};])\s*(?:(?:mutation|subscription)\b[^{}]*\{|insert\s+into\s|delete\s+from\s|update\s+\S+\s+set\s|merge\s+into\s|(?:drop|alter|truncate|create)\s+(?:table|view|index|database|schema)\s)~i';

    /** What a question may not say of itself. */
    private const NOT_A_HEADER = ['authorization', 'cookie', 'host', 'content-length', 'content-type', 'transfer-encoding', 'connection', 'upgrade', 'x-http-method-override', 'x-http-method', 'x-method-override', 'x-forwarded-for', 'x-forwarded-host', 'x-original-url', 'x-rewrite-url'];

    /** What a field of each kind can be read as. The first is taken where a manifest says nothing. */
    public const READ_AS = [
        'text' => ['text'], 'code' => ['code', 'text'], 'key' => ['text'], 'country' => ['country'], 'currency' => ['currency'], 'money' => ['money'], 'rate' => ['decimal'], 'quantity' => ['decimal'],
        'decimal' => ['decimal', 'money'], 'integer' => ['integer'], 'flag' => ['flag'], 'moment' => ['moment'], 'day' => ['day', 'moment'], 'one_of' => ['one_of'], 'person' => ['person'], 'private' => ['text'],
        'list' => ['list_of'], 'map' => ['map_of'],
    ];

    /** What says where a value comes from, in place of one place. */
    public const FROM = ['first_of', 'any_of', 'sum_of', 'join', 'is', 'list_of', 'map_of'];

    public const SHAPES = '/^(?:text|code|flag|integer|decimal(?::share)?|country|currency|minus|money(?::(?:minor|micro|100))?|moment(?::[^{}]{1,40})?|day(?::[^{}]{1,40})?|person:[a-z]{2,20}|last:[1-9])$/D';

    /** Beside the fields of a dataset: its own number, the moment it gives for this state, and whether it is gone. */
    public const OF_EVERY_ROW = ['key', 'seen_at', 'is_gone'];

    /** @var list<array{at: string, why: string}> */
    private array $found = [];

    private function __construct() {}

    /**
     * @param  array<array-key, mixed>  $told
     * @return list<array{at: string, why: string}>
     */
    public static function problems(array $told): array
    {
        $check = new self;
        $check->all($told);

        return $check->found;
    }

    private function no(string $at, string $why): void
    {
        $this->found[] = ['at' => $at, 'why' => $why];
    }

    /** @param  array<array-key, mixed>  $told */
    private function all(array $told): void
    {
        $known = ['key', 'version', 'names', 'area', 'api', 'settings', 'hosts', 'auth', 'probe', 'sources', 'limits', 'errors', 'datasets', 'messages', 'gaps', 'costs', 'about', 'retired'];
        $this->onlyThese('', $told, $known);
        $key = $told['key'] ?? null;

        if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{1,62}$/D', $key) !== 1) {
            $this->no('key', 'not_a_key');
            $key = '';
        }

        if (! is_int($told['version'] ?? null) || $told['version'] < 1) {
            $this->no('version', 'not_a_number');
        }

        $this->words('names', $told['names'] ?? null);
        $this->among('area', $told['area'] ?? null, self::AREAS);
        $this->api((array) ($told['api'] ?? []));
        $settings = $this->settings($told['settings'] ?? []);
        $hosts = $this->hosts($told['hosts'] ?? null, $settings);
        $this->auth($told['auth'] ?? null, $settings, $hosts, $key);
        $this->probe($told['probe'] ?? null, $settings, $hosts, $key);
        $this->sources($told['sources'] ?? null, $settings, $hosts, $key);
        $this->limits($told['limits'] ?? []);
        $this->errors($told['errors'] ?? []);

        $this->retired($told['retired'] ?? null);

        if (($told['costs'] ?? null) !== null) {
            $this->costs('costs', $told['costs']);
        }

        // As many in one language as in the other: a gap told to half of the readers is hidden from the rest.
        if (isset($told['gaps']) && (! is_array($told['gaps']) || ! is_array($told['gaps']['en'] ?? null) || ! is_array($told['gaps']['ar'] ?? null) || count($told['gaps']['en']) !== count($told['gaps']['ar']))) {
            $this->no('gaps', 'words_missing');
        }

        if (! is_array($told['datasets'] ?? null) || $told['datasets'] === []) {
            $this->no('datasets', 'missing');

            return;
        }

        foreach ($told['datasets'] as $name => $one) {
            if (! isset(Datasets::all()[$name]) || ! is_array($one)) {
                $this->no("datasets.{$name}", 'unknown_dataset');

                continue;
            }

            $this->dataset("datasets.{$name}", Datasets::get($name), $one, $settings, $hosts, $key);
        }

        $this->messages($told['messages'] ?? null, $told['datasets'], (array) ($told['hosts'] ?? []));
    }

    /** @param  array<array-key, mixed>  $api */
    private function api(array $api): void
    {
        if (preg_match('/^20\d\d-\d\d-\d\d$/D', is_string($api['read_on'] ?? null) ? $api['read_on'] : '') !== 1) {
            $this->no('api.read_on', 'missing');
        }

        if (! is_array($api['documents'] ?? null) || $api['documents'] === []) {
            $this->no('api.documents', 'missing');

            return;
        }

        foreach ($api['documents'] as $of => $address) {
            if (! is_string($address) || ! str_starts_with($address, 'https://')) {
                $this->no("api.documents.{$of}", 'not_an_address');
            }
        }
    }

    /** @param  array<string, mixed>  $setting */
    private static function isACurrency(array $setting): bool
    {
        return ($setting['is'] ?? null) === 'currency' || in_array($setting['pattern'] ?? null, ['/^[A-Z]{3}$/', '/^[A-Z]{3}$/D'], true)
            || (is_array($setting['one_of'] ?? null) && $setting['one_of'] !== [] && array_all($setting['one_of'], static fn (mixed $one): bool => is_string($one) && preg_match('/^[A-Z]{3}$/D', $one) === 1));
    }

    /** @return array<string, array<string, mixed>> */
    private function settings(mixed $told): array
    {
        $settings = [];

        foreach (is_array($told) ? $told : [] as $nth => $one) {
            $at = "settings.{$nth}";
            $key = is_array($one) ? ($one['key'] ?? null) : null;

            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $key) !== 1 || (in_array($key, Blanks::WORDS, true) && ! ($key === 'currency' && self::isACurrency($one))) || isset($settings[$key])) {
                $this->no("{$at}.key", 'not_a_key');

                continue;
            }

            if (preg_match('/secret|password|token|api_?key|private/', $key) === 1) {
                $this->no("{$at}.key", 'secret_as_setting');
            }

            $this->words("{$at}.names", $one['names'] ?? null);
            $ways = array_intersect_key($one, array_flip(['pattern', 'one_of', 'is']));

            if (count($ways) !== 1) {
                $this->no($at, 'setting_without_bounds');
            } elseif (isset($one['pattern']) && (! is_string($one['pattern']) || ! str_starts_with($one['pattern'], '/^') || preg_match('~\$/[a-zA-Z]*$~', $one['pattern']) !== 1 || @preg_match($one['pattern'], '') === false)) {
                $this->no("{$at}.pattern", 'pattern_open');
            } elseif (isset($one['one_of']) && (! is_array($one['one_of']) || $one['one_of'] === [] || array_any($one['one_of'], static fn (mixed $value): bool => ! is_string($value)))) {
                $this->no("{$at}.one_of", 'missing');
            } elseif (isset($one['is']) && ! in_array($one['is'], ['host', 'zone', 'currency'], true)) {
                $this->no("{$at}.is", 'unknown_word');
            }

            $settings[$key] = $one;
        }

        return $settings;
    }

    /**
     * @param  array<string, array<string, mixed>>  $settings
     * @return list<string>
     */
    private function hosts(mixed $told, array $settings): array
    {
        if (! is_array($told) || $told === []) {
            $this->no('hosts', 'missing');

            return [];
        }

        $hosts = [];

        foreach (array_values($told) as $nth => $host) {
            $why = is_string($host) ? self::whyNoHost($host, $settings) : 'not_a_host';
            $why === null ? $hosts[] = $host : $this->no("hosts.{$nth}", $why);
        }

        return $hosts;
    }

    /** @param  array<string, array<string, mixed>>  $settings */
    public static function whyNoHost(string $host, array $settings): ?string
    {
        $own = Manifest::ownHost($host);

        if ($own !== null) {
            return ($settings[$own]['is'] ?? null) === 'host' ? null : 'host_from_setting';
        }

        // A provider with an address of its own in each region: every one of them stands in the manifest and one is chosen.
        if (($region = Manifest::regionOf($host)) !== null) {
            $setting = $settings[$region] ?? [];
            $names = $setting['one_of'] ?? null;

            return is_array($names) && $names !== [] && ! isset($setting['pattern']) && ! isset($setting['is']) && array_all($names, static fn (mixed $one): bool => is_string($one) && self::isAName($one)) ? null : 'host_from_setting';
        }

        $blanks = Blanks::in($host);

        if (count($blanks) > 1) {
            return 'host_from_setting';
        }

        if ($blanks !== []) {
            $setting = $settings[$blanks[0]] ?? null;
            $labels = explode('.', $host);

            // The name somebody registered stands in the manifest: a person fills in one label left of it and never the end.
            if ($setting === null || ! str_contains($labels[0].'.'.($labels[1] ?? ''), $host === '' ? '-' : '{'.$blanks[0].'}') || count(array_filter($labels, static fn (string $label): bool => ! str_contains($label, '{'))) < 2 || str_contains((string) end($labels), '{')) {
                return 'host_from_setting';
            }

            $fits = isset($setting['one_of'])
                ? (array) $setting['one_of']
                : array_filter(['a.b', 'a/b', 'a:1', 'a@b', 'a#b', 'a?b', "a\nb", '127.0.0.1', 'a%2eb'], static fn (string $one): bool => isset($setting['pattern']) && is_string($setting['pattern']) && @preg_match($setting['pattern'], $one) === 1);

            if (isset($setting['is']) || array_any($fits, static fn (string $one): bool => isset($setting['pattern']) || preg_match('/^[a-z0-9-]{1,63}$/D', $one) !== 1)) {
                return 'host_from_setting';
            }

            $host = str_replace('{'.$blanks[0].'}', 'x', $host);
        }

        return self::isAName($host) ? null : 'not_a_host';
    }

    /** A whole name of the open internet: no address, no port, no sign-in, no pattern. */
    public static function isAName(string $host): bool
    {
        return strlen($host) <= 253
            && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/D', $host) === 1
            && preg_match('/(?:^|\.)(?:localhost|local|internal|intranet|lan|home|corp|onion|arpa)$/D', $host) !== 1;
    }

    /**
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function auth(mixed $told, array $settings, array $hosts, string $key): void
    {
        if (! is_array($told)) {
            $this->no('auth', 'missing');

            return;
        }

        $kind = $told['kind'] ?? null;
        $this->among('auth.kind', $kind, self::SIGNS_IN);
        $this->onlyThese('auth', $told, ['kind', 'name', 'before', 'secrets', 'reads', 'refuses', 'granted', 'ends', 'how', 'ask', 'gives', 'also', 'consent', 'by', 'with', 'assertion', 'wide', 'as', 'rotates']);
        $secrets = [];

        foreach ((array) ($told['secrets'] ?? []) as $nth => $secret) {
            $name = is_array($secret) ? ($secret['key'] ?? null) : null;

            if (! is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $name) !== 1) {
                $this->no("auth.secrets.{$nth}.key", 'not_a_key');

                continue;
            }

            if (array_key_exists('value', $secret) || array_key_exists('example', $secret)) {
                $this->no("auth.secrets.{$nth}", 'secret_written_down');
            }

            $this->words("auth.secrets.{$nth}.names", $secret['names'] ?? null);
            $secrets[] = $name;
        }

        if ($kind !== 'none' && $secrets === []) {
            $this->no('auth.secrets', 'missing');
        }

        if (in_array($kind, ['header', 'query'], true) && (! is_string($told['name'] ?? null) || preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $told['name']) !== 1 || self::leadsAstray($told['name']))) {
            $this->no('auth.name', 'missing');
        }

        // Cookies go back as cookies, and nothing else does.
        $isSession = ($told['gives']['token'] ?? null) === Manifest::COOKIES;

        if ($isSession ? ($told['as'] ?? null) !== ['name' => 'Cookie', 'before' => ''] : isset($told['as']['name']) && (! is_string($told['as']['name']) || self::leadsAstray(ltrim($told['as']['name'], '?')))) {
            $this->no('auth.as.name', 'header_unfit');
        }

        if ($kind === 'signed' && ! Known::signs($told['by'] ?? null)) {
            $this->no('auth.by', 'unknown_adapter');
        }

        foreach ((array) ($told['also'] ?? []) as $name => $value) {
            if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9-]{0,63}$/D', $name) !== 1 || in_array(strtolower($name), self::NOT_A_HEADER, true) || ! is_string($value)) {
                $this->no("auth.also.{$name}", 'header_unfit');
            }

            $this->blanks("auth.also.{$name}", $value, $settings, [], $secrets);
        }

        foreach ((array) ($told['with'] ?? []) as $name => $value) {
            $this->blanks("auth.with.{$name}", $value, $settings, $name === 'over' ? Hmac::OVER : [], $secrets);
        }

        $this->rights($told);

        if (in_array($kind, ['refresh', 'client'], true)) {
            $this->exchange('auth.ask', $told['ask'] ?? null, $settings, $hosts, [...$secrets], ['assertion'], $key);

            if (! is_string($told['gives']['token'] ?? null)) {
                $this->no('auth.gives.token', 'missing');
            }
        }

        // A lasting right that is replaced with every exchange and not kept is lost with the first one.
        if (isset($told['rotates']) !== isset($told['gives']['lasting']) || (isset($told['rotates']) && ! in_array($told['rotates'], $secrets, true))) {
            $this->no('auth.rotates', 'missing');
        }

        if (isset($told['assertion']) && ! in_array($told['assertion']['kind'] ?? null, ['jwt_es256', 'jwt_rs256'], true)) {
            $this->no('auth.assertion.kind', 'unknown_adapter');
        }

        if (isset($told['consent'])) {
            $consent = (array) $told['consent'];
            $address = is_string($consent['address'] ?? null) ? parse_url($consent['address']) : false;

            // A person's own browser goes there, with nothing of ours but the number of the application.
            if (! is_array($address) || ($address['scheme'] ?? '') !== 'https' || array_diff_key($address, ['scheme' => 1, 'host' => 1, 'path' => 1]) !== [] || ! self::isAName((string) ($address['host'] ?? ''))) {
                $this->no('auth.consent.address', 'not_an_address');
            }

            $this->onlyThese('auth.consent', $consent, ['address', 'client', 'client_as', 'words', 'between', 'harmless', 'ask', 'gives']);
            $this->among('auth.consent.between', $consent['between'] ?? ' ', [' ', ',']);

            foreach ((array) ($consent['words'] ?? []) as $name => $value) {
                // Those that decide where it leads back and what is asked for are ours.
                if (! is_scalar($value) || in_array($name, ['state', 'redirect_uri', 'scope', 'response_type', 'code_challenge', 'code_challenge_method'], true)) {
                    $this->no("auth.consent.words.{$name}", 'unknown_word');
                }
            }

            if (! in_array($consent['client'] ?? null, $secrets, true)) {
                $this->no('auth.consent.client', 'missing');
            }

            $this->exchange('auth.consent.ask', $consent['ask'] ?? null, $settings, $hosts, $secrets, ['code', 'back', 'verifier'], $key);

            if (! is_array($consent['gives'] ?? null) || $consent['gives'] === [] || array_diff(array_keys($consent['gives']), [...$secrets, 'token', 'lasts', 'scopes']) !== []) {
                $this->no('auth.consent.gives', 'missing');
            }
        }

        if (isset($told['granted'])) {
            $this->question('auth.granted', $told['granted'], $settings, $hosts, $key, []);

            if (! Place::isOne($told['granted']['field'] ?? null)) {
                $this->no('auth.granted.field', 'not_a_place');
            }
        }
    }

    /**
     * What is asked for only reads. Where a provider has no narrower right than one that could write, the manifest
     * says so in words the person reads who gives it.
     *
     * @param  array<array-key, mixed>  $told
     */
    private function rights(array $told): void
    {
        if (! is_array($told['reads'] ?? null)) {
            $this->no('auth.reads', 'missing');
        } elseif (! isset($told['wide']) && array_any($told['reads'], static fn (mixed $right): bool => ! is_string($right) || self::isWide($right))) {
            $this->no('auth.reads', 'right_could_write');
        }

        if (isset($told['wide'])) {
            $this->words('auth.wide', $told['wide']);
        }

        // Where it can be known how far a right reaches, somebody has thought of what it must not reach.
        $refuses = $told['refuses'] ?? null;

        if ($refuses !== null || isset($told['granted']) || isset($told['gives']['scopes']) || isset($told['consent']['gives']['scopes'])) {
            if (! is_array($refuses) || $refuses === [] || array_any($refuses, static fn (mixed $one): bool => ! is_string($one) || trim($one) === '')) {
                $this->no('auth.refuses', 'missing');
            }
        }

        $this->words('auth.how', $told['how'] ?? null);
    }

    /** Whether a right put under this name would say something else than whose question it is. */
    private static function leadsAstray(string $name): bool
    {
        return in_array(strtolower($name), array_diff([...self::NOT_A_HEADER, ...self::SAYS_WHAT_TO_DO], ['authorization']), true);
    }

    /** Whether a right by this name could change something. How it is written says nothing: `OrdersWrite` is `orders.write`. */
    public static function isWide(string $right): bool
    {
        return preg_match(self::WIDE_RIGHT, (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', '_', $right)) === 1;
    }

    /**
     * The exchange of a lasting right for a short one, or of the word a consent page gave for a lasting one: the only
     * question that carries a secret in its body. It is asked by POST and before every other, so it is held to a path
     * that hands out rights and to what such a question is made of, and has no text of its own.
     *
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     * @param  list<string>  $secrets
     * @param  list<string>  $words
     */
    private function exchange(string $at, mixed $ask, array $settings, array $hosts, array $secrets, array $words, string $key): void
    {
        if (! is_array($ask) || ! is_string($ask['path'] ?? null) || ! str_starts_with($ask['path'], '/') || str_contains($ask['path'], '?')) {
            $this->no($at, 'missing');

            return;
        }

        $this->onlyThese($at, $ask, ['host', 'path', 'method', 'body', 'body_as', 'query', 'basic', 'headers']);
        $this->host($at, $ask, $hosts);
        $this->among("{$at}.method", $ask['method'] ?? 'POST', ['POST', 'GET']);
        $this->among("{$at}.body_as", $ask['body_as'] ?? 'form', ['form', 'json']);
        $this->blanks("{$at}.path", $ask['path'], $settings, []);
        $letters = static fn (string $one): string => (string) preg_replace('/[^a-z0-9]/', '', strtolower($one));
        $steps = explode('/', trim($ask['path'], '/'));
        $last = $letters(array_pop($steps));
        $isKnown = in_array($last, self::TOKEN_WORDS, true);

        if (! $isKnown && in_array($last, self::AFTER_A_TOKEN, true) && in_array($letters($steps === [] ? '' : array_last($steps)), self::TOKEN_WORDS, true)) {
            [$isKnown] = [true, array_pop($steps)];
        }

        if ((! $isKnown && ! isset(self::EXCHANGES[$key][$ask['path']])) || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\s#\\\\]~', $ask['path']) === 1) {
            $this->no("{$at}.path", 'post_not_known_to_read');
        }

        if (self::isADeed('/'.implode('/', $steps).'/')) {
            $this->no("{$at}.path", 'path_changes');
        }

        foreach (['body', 'query'] as $part) {
            foreach ((array) ($ask[$part] ?? []) as $name => $value) {
                in_array($letters((string) $name), self::EXCHANGED, true) && is_scalar($value) && ! self::saysItChanges([$name => $value]) || $this->no("{$at}.{$part}.{$name}", 'not_of_an_exchange');
                $this->blanks("{$at}.{$part}.{$name}", $value, $settings, $words, $secrets);
            }
        }

        $this->headers($at, $ask['headers'] ?? [], $settings);

        if (isset($ask['basic']) && (! is_array($ask['basic']) || array_diff($ask['basic'], $secrets) !== [] || count($ask['basic']) !== 2)) {
            $this->no("{$at}.basic", 'missing');
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function probe(mixed $told, array $settings, array $hosts, string $key): void
    {
        $this->question('probe', $told, $settings, $hosts, $key, ['lately']);

        // An answer nobody holds to anything is no proof that the right works.
        if (is_array($told) && ($told['must'] ?? []) === []) {
            $this->no('probe.must', 'missing');
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function sources(mixed $told, array $settings, array $hosts, string $key): void
    {
        if (! is_array($told) || (isset($told['one']) === isset($told['list']))) {
            $this->no('sources', 'missing');

            return;
        }

        $this->onlyThese('sources', $told, ['kind', 'is_one_everywhere', 'one', 'list']);
        $this->among('sources.kind', $told['kind'] ?? null, ConnectSource::KINDS);

        // A word somebody typed is never proof that two of the same name are one thing at the provider.
        if (! is_bool($told['is_one_everywhere'] ?? false)) {
            $this->no('sources.is_one_everywhere', 'not_yes_or_no');
        }

        $way = isset($told['one']) ? 'one' : 'list';
        $one = (array) $told[$way];

        foreach (['key', 'name'] as $must) {
            if (! isset($one[$must])) {
                $this->no("sources.{$way}.{$must}", 'missing');
            }
        }

        foreach (['key', 'name', 'currency', 'zone', 'is_tax_inside'] as $field) {
            $place = $one[$field] ?? null;

            if ($place !== null && ! (is_array($place) ? array_key_exists('is', $place) || isset($settings[$place['setting'] ?? '']) : Place::isOne($place))) {
                $this->no("sources.{$way}.{$field}", 'not_a_place');
            }
        }

        // A name that is one of its kind only under something a person typed.
        if (isset($one['under']) && ($way !== 'list' || ! is_string($one['under']) || ! isset($settings[$one['under']]))) {
            $this->no("sources.{$way}.under", 'not_a_place');
        }

        if ($way === 'list') {
            $this->question('sources.list', (array) ($one['ask'] ?? []), $settings, $hosts, $key, ['size', 'page', 'offset', 'cursor']);
            $this->pages('sources.list.pages', $one['pages'] ?? ['kind' => 'none'], (array) ($one['ask'] ?? []));
            $this->rows('sources.list', $one);
        }
    }

    private function limits(mixed $told): void
    {
        $told = is_array($told) ? $told : [];
        $this->onlyThese('limits', $told, ['every_ms', 'left', 'again_after', 'a_day']);

        if (! is_int($told['every_ms'] ?? null) || $told['every_ms'] < 0 || $told['every_ms'] > 60_000) {
            $this->no('limits.every_ms', 'not_a_number');
        }

        if (isset($told['a_day']) && (! is_int($told['a_day']) || $told['a_day'] < 1)) {
            $this->no('limits.a_day', 'not_a_number');
        }

        if (isset($told['left']) && (! is_string($told['left']['header'] ?? null) || ! in_array($told['left']['as'] ?? null, ['used/of', 'left'], true))) {
            $this->no('limits.left', 'missing');
        }

        if (isset($told['left']['resets_as'])) {
            $this->among('limits.left.resets_as', $told['left']['resets_as'], ['seconds', 'unix']);
        }
    }

    private function errors(mixed $told): void
    {
        $told = is_array($told) ? $told : [];
        $words = [Refused::AUTHORITY_ENDED, Refused::NOT_ALLOWED, Refused::TOO_FAST, Refused::GONE, Refused::BAD_QUESTION, Refused::THEIR_FAULT, Refused::NOT_AN_ANSWER, Refused::ERROR_INSIDE];

        foreach ((array) ($told['body'] ?? []) as $nth => $rule) {
            if (! is_array($rule) || ! Place::isOne($rule['when'] ?? null)) {
                $this->no("errors.body.{$nth}.when", 'not_a_place');

                continue;
            }

            $this->among("errors.body.{$nth}.is", $rule['is'] ?? null, $words);

            foreach ((array) ($rule['words'] ?? []) as $word => $is) {
                $this->among("errors.body.{$nth}.words.{$word}", $is, $words);
            }

            if (isset($rule['says']) && ! Place::isOne($rule['says'])) {
                $this->no("errors.body.{$nth}.says", 'not_a_place');
            }
        }

        foreach ((array) ($told['status'] ?? []) as $status => $is) {
            if (! is_int($status) || $status < 400 || $status > 599) {
                $this->no("errors.status.{$status}", 'not_a_number');
            }

            $this->among("errors.status.{$status}", $is, $words);
        }
    }

    /**
     * @param  array<array-key, mixed>  $told
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function dataset(string $at, Dataset $dataset, array $told, array $settings, array $hosts, string $key): void
    {
        $this->onlyThese($at, $told, ['ask', 'pages', 'rows', 'rows_may_miss', 'one_row', 'must', 'by', 'days', 'every_minutes', 'whole', 'keeps', 'zone', 'map', 'keep_if', 'with', 'then', 'one', 'shape', 'report', 'made', 'gaps', 'says', 'beside', 'parts', 'costs']);
        isset($told['costs']) && $this->costs("{$at}.costs", $told['costs']);

        if (isset($told['made'])) {
            $this->made($at, $told, $settings, $hosts, $key);
        } elseif (isset($told['report'])) {
            if (! Known::has(Known::REPORT, $told['report']['kind'] ?? null)) {
                $this->no("{$at}.report.kind", 'unknown_adapter');
            }

            foreach (['order', 'take'] as $must) {
                if (! isset($told['report']['asks'][$must])) {
                    $this->no("{$at}.report.asks.{$must}", 'missing');
                }
            }

            foreach ((array) ($told['report']['asks'] ?? []) as $name => $ask) {
                in_array($name, ['order', 'look', 'address', 'take'], true) || $this->no("{$at}.report.asks.{$name}", 'unknown_word');
                $this->question("{$at}.report.asks.{$name}", $ask, $settings, $hosts, $key, Blanks::WORDS);
            }
        } else {
            $this->question("{$at}.ask", $told['ask'] ?? null, $settings, $hosts, $key, Blanks::WORDS);
            $this->pages("{$at}.pages", $told['pages'] ?? null, (array) ($told['ask'] ?? []));
        }

        isset($told['made']) || $this->rows($at, $told);
        $by = (array) ($told['by'] ?? []);
        $this->among("{$at}.by.kind", $by['kind'] ?? null, self::BY);
        $words = Blanks::in([$told['ask']['path'] ?? '', $told['ask']['query'] ?? [], $told['ask']['body'] ?? [], $told['report']['asks'] ?? [], $told['made']['asks']['ask']['path'] ?? '', $told['made']['asks']['ask']['query'] ?? [], $told['made']['asks']['ask']['body'] ?? []]);

        if (isset($by['settles_minutes']) && (! is_int($by['settles_minutes']) || $by['settles_minutes'] < 1 || ($by['kind'] ?? null) !== 'changed' || $by['settles_minutes'] >= ($by['overlap_minutes'] ?? 10))) {
            $this->no("{$at}.by.settles_minutes", 'out_of_bounds');
        }

        if (isset($told['pages']['sorted_by'])) {
            $why = FieldTold::whyNot(Field::read('sorted_by', 'moment'), $told['pages']['sorted_by']) ?? (($by['kind'] ?? null) === 'changed' && in_array($told['pages']['kind'] ?? null, ['number', 'offset'], true) ? null : 'unknown_word');
            $why === null || $this->no("{$at}.pages.sorted_by", $why);
        } elseif (($by['kind'] ?? null) === 'changed' && in_array($told['pages']['kind'] ?? null, ['number', 'offset'], true) && ! isset($told['pages']['of'])) {
            // A thing that changes while the pages are turned leaves its place, and each that follows moves up by one. Somebody has to notice.
            $this->no("{$at}.pages.sorted_by", 'moves_unseen');
        }

        // What says that only the new is asked for, and does not put the moment anywhere, would read everything each time and not say so.
        if (in_array($by['kind'] ?? null, ['changed', 'day'], true) && ! isset($told['report']) && array_intersect(['since', 'day', 'since_day'], $words) === []) {
            $this->no("{$at}.by", 'since_nowhere');
        }

        if (($by['kind'] ?? null) === 'cursor' && ! Place::isOne($by['next'] ?? null)) {
            $this->no("{$at}.by.next", 'not_a_place');
        }

        $atOnce = $told['days']['at_once'] ?? null;

        if ($atOnce !== null && ! (is_int($atOnce) && $atOnce > 0) && ! ($atOnce === 'month' && ($by['kind'] ?? null) === 'day')) {
            $this->no("{$at}.days.at_once", 'unknown_word');
        }

        $this->numbers($at, $dataset, $told, $by, $words, $settings);

        if (($told['pages']['kind'] ?? null) === 'days' && ($by['kind'] ?? null) !== 'day') {
            $this->no("{$at}.by.kind", 'days_without_days');
        }

        if (($told['whole'] ?? false) === true && ! in_array($by['kind'] ?? null, ['none', 'day'], true)) {
            $this->no("{$at}.whole", 'not_whole');
        }

        if (isset($told['keeps']) && ($told['keeps'] !== true || ($by['kind'] ?? null) !== 'day' || ($told['whole'] ?? false) === true)) {
            $this->no("{$at}.keeps", 'not_whole');
        }

        // How goods stand is what the last day names. Told only what moved since, every article nobody touched would be gone.
        if ($dataset->key === 'stock' && ($by['kind'] ?? null) === 'changed') {
            $this->no("{$at}.by.kind", 'not_whole');
        }

        $zone = $told['zone'] ?? 'source';

        if ($zone !== 'source' && ! in_array($zone, timezone_identifiers_list(), true)) {
            $this->no("{$at}.zone", 'not_a_zone');
        }

        foreach ((array) ($told['then'] ?? []) as $name => $one) {
            $isPaged = is_array($one) && isset($one['pages']);
            $this->question("{$at}.then.{$name}", $one, $settings, $hosts, $key, ['key', 'source', 'currency', 'size', ...($isPaged ? ['page', 'offset', 'cursor'] : [])]);

            if ($isPaged) {
                $this->pages("{$at}.then.{$name}.pages", $one['pages'], $one);
                $this->among("{$at}.then.{$name}.pages.kind", $one['pages']['kind'] ?? null, ['number', 'offset', 'cursor']);
            }

            if (! self::namesAQuestion($name)) {
                $this->no("{$at}.then.{$name}", 'not_a_key');
            }
        }

        $this->besides($at, $told, $settings, $hosts, $key);
        $this->parts($at, $dataset, $told, $settings, $hosts, $key);

        if (isset($told['one'])) {
            $this->question("{$at}.one", $told['one'], $settings, $hosts, $key, ['key', 'source', 'currency']);
        }

        if (isset($told['shape']) && ! Known::has(Known::SHAPE, $told['shape'])) {
            $this->no("{$at}.shape", 'unknown_adapter');
        }

        $this->map("{$at}.map", $dataset, $told['map'] ?? null, isChild: false, currencies: []);

        // A further question puts the number of a row into its address, and the provider knows it without our word before it.
        if (isset($told['map']['key']['under']) && (isset($told['one']) || ($told['then'] ?? []) !== [])) {
            $this->no("{$at}.map.key", 'wrong_kind');
        }
        $this->keepIf("{$at}.keep_if", $told['keep_if'] ?? []);

        // A day is told final, or no estimate any more, only when it is read once more after its last change, so the last days have to reach that far.
        foreach ((array) ($told['map'] ?? []) as $field => $one) {
            if (is_array($one) && ($age = $one['older_than'] ?? $one['younger_than'] ?? null) !== null && ($by['kind'] ?? null) === 'day' && ($by['overlap_days'] ?? 1) <= $age) {
                $this->no("{$at}.map.{$field}", 'never_said');
            }
        }

        // The costs of a month that is not over are not known yet, and a provider that does not say so is no reason to tell them as sure.
        if ($dataset->key === 'cost_lines' && ! isset($told['map']['is_estimate'])) {
            $this->no("{$at}.map.is_estimate", 'missing');
        }

        foreach ((array) ($told['with'] ?? []) as $child => $one) {
            if (! isset($dataset->children[$child]) || ! is_array($one)) {
                $this->no("{$at}.with.{$child}", 'unknown_dataset');

                continue;
            }

            $currencies = array_keys(array_filter($dataset->fields, static fn (Field $field): bool => $field->type === 'currency'));

            // Side by side in the row itself, or things of a list, and never both.
            if (isset($one['each'])) {
                $this->onlyThese("{$at}.with.{$child}", $one, ['each']);
                is_array($one['each']) && array_is_list($one['each']) && $one['each'] !== [] || $this->no("{$at}.with.{$child}.each", 'missing');

                foreach ((array) $one['each'] as $nth => $map) {
                    $this->map("{$at}.with.{$child}.each.{$nth}", $dataset->children[$child], $map, isChild: true, currencies: $currencies);
                }

                continue;
            }

            if (! Place::isOne($one['rows'] ?? null)) {
                $this->no("{$at}.with.{$child}.rows", 'not_a_place');
            }

            $this->keepIf("{$at}.with.{$child}.keep_if", $one['keep_if'] ?? []);
            $this->map("{$at}.with.{$child}.map", $dataset->children[$child], $one['map'] ?? null, isChild: true, currencies: $currencies);
        }

        foreach (array_keys((array) ($told['gaps'] ?? [])) as $field) {
            if (! isset($dataset->fields[$field]) && ! isset($dataset->children[$field]) && ! array_any($dataset->children, static fn (Dataset $child): bool => isset($child->fields[$field]))) {
                $this->no("{$at}.gaps.{$field}", 'unknown_field');
            }
        }
    }

    /**
     * An answer that is made first: the question that orders it, the one that looks after it, and where it may lie.
     *
     * @param  array<array-key, mixed>  $told
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function made(string $at, array $told, array $settings, array $hosts, string $key): void
    {
        foreach (['ask', 'pages', 'rows', 'rows_may_miss', 'one_row', 'must', 'report', 'then', 'one', 'beside', 'parts', 'shape'] as $word) {
            isset($told[$word]) && $this->no("{$at}.{$word}", 'not_with_a_report');
        }

        $made = is_array($told['made']) ? $told['made'] : [];
        $at .= '.made';
        $this->onlyThese($at, $made, ['asks', 'waits', 'lies_at']);
        [$asks, $waits, $lies] = array_map(static fn (string $step): array => is_array($made[$step] ?? null) ? $made[$step] : [], ['asks', 'waits', 'lies_at']);
        $this->onlyThese("{$at}.asks", $asks, ['ask', 'number']);
        $this->onlyThese("{$at}.waits", $waits, ['ask', 'state', 'ready', 'works', 'failed', 'again_after', 'most_minutes']);
        $this->onlyThese("{$at}.lies_at", $lies, ['address', 'alone_in', 'may_be_none', 'storage', 'family', 'packed', 'as', 'columns', 'day', 'below', 'most_packed', 'most_bytes', 'most_times']);
        $words = ['since', 'until', 'day', 'source', 'currency', ...Blanks::PARTS];
        $this->question("{$at}.asks.ask", $asks['ask'] ?? null, $settings, $hosts, $key, $words);
        $this->question("{$at}.waits.ask", $waits['ask'] ?? null, $settings, $hosts, $key, [...$words, 'report']);

        foreach (['asks' => $asks['ask'] ?? [], 'waits' => $waits['ask'] ?? []] as $step => $ask) {
            is_array($ask) && ($ask['answer'] ?? 'json') === 'json' && ! isset($ask['bare']) || $this->no("{$at}.{$step}.ask.answer", 'unknown_word');
        }

        in_array('report', Blanks::in([$waits['ask']['path'] ?? '', $waits['ask']['query'] ?? [], $waits['ask']['body'] ?? []]), true) || $this->no("{$at}.waits.ask", 'report_nowhere');

        foreach (["{$at}.asks.number" => $asks['number'] ?? null, "{$at}.waits.state" => $waits['state'] ?? null, "{$at}.lies_at.address" => $lies['address'] ?? null, ...(isset($lies['alone_in']) ? ["{$at}.lies_at.alone_in" => $lies['alone_in']] : [])] as $where => $place) {
            Place::isOne($place) || $this->no($where, 'not_a_place');
        }

        // Each word of the provider for how far it is stands in one of the three. One that stands in two says nothing.
        $states = array_map(static fn (string $one): array => is_array($waits[$one] ?? null) ? array_values($waits[$one]) : [], ['ready' => 'ready', 'works' => 'works', 'failed' => 'failed']);

        foreach ($states as $name => $all) {
            $all !== [] && array_all($all, static fn (mixed $one): bool => is_string($one)) || $this->no("{$at}.waits.{$name}", 'missing');
        }

        $flat = array_filter(array_merge(...array_values($states)), is_string(...));
        count($flat) === count(array_unique($flat)) || $this->no("{$at}.waits.works", 'unknown_word');
        $this->within("{$at}.waits.again_after", $waits['again_after'] ?? null, 30, 3_600);
        $this->within("{$at}.waits.most_minutes", $waits['most_minutes'] ?? null, 10, Made::LONGEST_MINUTES);

        // Where it may lie is said here, by whole names with the page that names them. Of a family only the end is known, and that opens nothing.
        [$storage, $family] = [is_array($lies['storage'] ?? []) ? $lies['storage'] ?? [] : [''], is_array($lies['family'] ?? []) ? $lies['family'] ?? [] : ['']];
        $storage === [] && $family === [] && $this->no("{$at}.lies_at.storage", 'missing');

        foreach (['storage' => $storage, 'family' => $family] as $which => $names) {
            foreach ($names as $name => $page) {
                self::isAName((string) $name) || $this->no("{$at}.lies_at.{$which}.{$name}", 'not_a_host');
                is_string($page) && preg_match('~https://[a-z0-9.-]+/\S+~', $page) === 1 || $this->no("{$at}.lies_at.{$which}.{$name}", 'storage_without_proof');
            }
        }

        $this->among("{$at}.lies_at.packed", $lies['packed'] ?? 'gzip', ['gzip', 'zip']);
        $this->among("{$at}.lies_at.as", $lies['as'] ?? null, ['csv', 'json']);
        $columns = is_array($lies['columns'] ?? null) ? $lies['columns'] : [];
        $columns !== [] && array_is_list($columns) && array_all($columns, static fn (mixed $one): bool => is_string($one) && $one !== '') || $this->no("{$at}.lies_at.columns", 'missing');
        ($told['by']['kind'] ?? null) === 'day' && ! isset($lies['day']) && $this->no("{$at}.lies_at.day", 'missing');
        isset($lies['day']) && ! in_array($lies['day'], $columns, true) && $this->no("{$at}.lies_at.day", 'unknown_field');
        // What begins like a number may be a day in another form, and that is no line under the days.
        $below = $lies['below'] ?? [];
        is_array($below) && array_is_list($below) && ($below === [] || isset($lies['day'])) && array_all($below, static fn (mixed $one): bool => is_string($one) && preg_match('/^[^\s\p{N}]/u', $one) === 1) || $this->no("{$at}.lies_at.below", 'out_of_bounds');
        in_array($told['by']['kind'] ?? null, ['day', 'none'], true) || $this->no("{$at}.by.kind", 'not_with_a_report');
        $this->within("{$at}.lies_at.most_packed", $lies['most_packed'] ?? Made::MOST_PACKED, 1, Made::MOST_PACKED);
        $this->within("{$at}.lies_at.most_bytes", $lies['most_bytes'] ?? Made::MOST_BYTES, 1, Made::MOST_BYTES);
        $this->within("{$at}.lies_at.most_times", $lies['most_times'] ?? Made::MOST_TIMES, 2, Made::MOST_TIMES);
    }

    private function within(string $at, mixed $given, int $least, int $most): void
    {
        is_int($given) && $given >= $least && $given <= $most || $this->no($at, 'out_of_bounds');
    }

    /**
     * A provider that is asked about the numbers of parcels a company knows. Whose they are has to be said, or the
     * parcels of one carrier would be told to another.
     *
     * @param  array<array-key, mixed>  $told
     * @param  array<array-key, mixed>  $by
     * @param  list<string>  $words
     * @param  array<string, array<string, mixed>>  $settings
     */
    private function numbers(string $at, Dataset $dataset, array $told, array $by, array $words, array $settings): void
    {
        $isMany = str_contains((string) json_encode($told['ask']['body'] ?? []), '{"'.Blanks::EACH.'":');

        if (($by['kind'] ?? null) !== 'numbers') {
            $isMany && $this->no("{$at}.ask.body", 'numbers_without_numbers');

            return;
        }

        $this->onlyThese("{$at}.by", $by, ['kind', 'at_once', 'carriers', 'like', 'proves', 'after_its_end', 'together']);
        $atOnce = $by['at_once'] ?? 1;

        if ($dataset->key !== 'parcels' || isset($told['report']) || ($told['pages']['kind'] ?? null) !== 'none' || ! in_array('key', $words, true)) {
            $this->no("{$at}.by.kind", 'numbers_not_asked');
        }

        if (! is_int($atOnce) || $atOnce < 1 || $atOnce > 100 || ($atOnce > 1) !== $isMany || ($isMany && isset($by['together']))) {
            $this->no("{$at}.by.at_once", 'numbers_not_asked');
        }

        $carriers = $by['carriers'] ?? null;

        if (! is_array($carriers) || $carriers === [] || array_any($carriers, static fn (mixed $one): bool => ! is_string($one) || trim($one) === '' || $one !== mb_strtolower($one))) {
            $this->no("{$at}.by.carriers", 'missing');
        }

        $this->blanks("{$at}.by.carriers", $carriers, $settings, []);

        if (isset($by['like']) ? ! is_string($by['like']) || preg_match('~^/\\^[A-Za-z0-9\\[\\]{}(),|?:\\\\-]{1,120}\\$/$~D', $by['like']) !== 1 || @preg_match($by['like'], '') === false : isset($by['proves'])) {
            $this->no("{$at}.by.like", 'not_a_pattern');
        }
    }

    /**
     * What another question tells of the same rows.
     *
     * @param  array<array-key, mixed>  $told
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function besides(string $at, array $told, array $settings, array $hosts, string $key): void
    {
        foreach ((array) ($told['beside'] ?? []) as $name => $one) {
            $here = "{$at}.beside.{$name}";
            $one = is_array($one) ? $one : [];
            $on = $one['on'] ?? null;
            $this->question($here, $one, $settings, $hosts, $key, Blanks::WORDS);
            $this->rows($here, $one);

            if (isset($one['pages'])) {
                $this->pages("{$here}.pages", $one['pages'], $one);
                $this->among("{$here}.pages.kind", $one['pages']['kind'] ?? null, ['number', 'offset', 'cursor']);
            }

            if (! is_array($on) || $on === [] || array_any(array_keys($on), static fn (int|string $place): bool => ! Place::isOne($place)) || array_any($on, static fn (mixed $place): bool => ! Place::isOne($place))) {
                $this->no("{$here}.on", 'not_a_place');
            }

            // Of a page that was made as a report nobody knows which days a second question would have to be asked for.
            if (! self::namesAQuestion($name) || isset($told['then'][$name]) || isset($told['report'])) {
                $this->no($here, 'not_a_key');
            }
        }
    }

    /**
     * Further questions whose rows stand in the same list: advertisements beside campaigns, runs beside changes. The end
     * of one is never the end of all. Where only what is new is asked for, each asks its own question and says how: one
     * that borrowed the first would ask the same again.
     *
     * @param  array<array-key, mixed>  $told
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     */
    private function parts(string $at, Dataset $dataset, array $told, array $settings, array $hosts, string $key): void
    {
        foreach ((array) ($told['parts'] ?? []) as $name => $one) {
            $isWhole = ($told['by']['kind'] ?? null) === 'none';

            if (! self::namesAQuestion($name) || isset($told['then'][$name]) || isset($told['beside'][$name]) || isset($told['report']) || ($told['by']['kind'] ?? null) === 'cursor' || (! $isWhole && ! isset($one['ask']))
                // A part of a whole list that is itself not whole would make gone what it only left out.
                || ($isWhole && isset($one['by']) && $one['by']['kind'] !== 'none') || ($one['by']['kind'] ?? null) === 'cursor') {
                $this->no("{$at}.parts.{$name}", 'not_a_key');
            }

            $one = is_array($one) ? $one : [];
            $this->onlyThese("{$at}.parts.{$name}", $one, ['ask', 'pages', 'rows', 'rows_may_miss', 'one_row', 'must', 'by', 'days', 'map', 'keep_if', 'with', 'shape', 'keeps']);

            // What stands now beside the days of the others. Its rows are told from theirs by what their number stands under.
            if (isset($one['keeps']) && ($one['keeps'] !== true || ($told['by']['kind'] ?? null) !== 'day' || ($one['by']['kind'] ?? null) !== 'none' || ! isset($one['map']['key']['under']))) {
                $this->no("{$at}.parts.{$name}.keeps", 'not_whole');
            }

            // Asked by another moment than the one something changed at: which of its rows a question had to bring is seen by that field, and which rows are its own by what is the same in all of them.
            if (isset($one['by']['on']) && ($one['by']['kind'] !== 'changed' || ($dataset->fields[$one['by']['on']]->type ?? null) !== 'moment' || ! isset($one['map'][$one['by']['on']]) || Reads::constants((array) $one['map']) === [])) {
                $this->no("{$at}.parts.{$name}.by.on", 'wrong_kind');
            }

            unset($one['keeps']);
            $this->dataset("{$at}.parts.{$name}", $dataset, $one + array_diff_key($told, ['parts' => 1, 'keep_if' => 1, 'with' => 1, 'shape' => 1, 'one' => 1, 'then' => 1, 'beside' => 1, 'gaps' => 1, 'costs' => 1]), $settings, $hosts, $key);
        }
    }

    private static function namesAQuestion(mixed $name): bool
    {
        return preg_match('/^[a-z][a-z0-9_]*$/D', (string) $name) === 1 && ! in_array($name, ['one', 'order', 'look', 'address', 'take', 'read_at', 'read_on'], true);
    }

    /**
     * One question: its host, its path, what is put into it, and that it reads.
     *
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $hosts
     * @param  list<string>  $words
     */
    private function question(string $at, mixed $ask, array $settings, array $hosts, string $key, array $words): void
    {
        if (! is_array($ask)) {
            $this->no($at, 'missing');

            return;
        }

        $path = $ask['path'] ?? null;
        $isBare = ($ask['bare'] ?? false) === true;
        $method = strtoupper(is_string($ask['method'] ?? 'GET') ? $ask['method'] ?? 'GET' : '');
        $this->host($at, $ask, $hosts);

        if (! is_string($path) || ! ($isBare && $path === '*' ? true : preg_match('~^/[^\s?#\\\\]*$~D', $path) === 1 && preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path) !== 1)) {
            $this->no("{$at}.path", 'not_a_path');

            return;
        }

        if ($isBare && $method !== 'GET') {
            $this->no("{$at}.method", 'method_changes');
        }

        $last = strtolower((string) preg_replace('~\.json$~', '', (string) preg_replace('~^.*[/:]~', '', rtrim($path, '/'))));
        $isGraph = $last === 'graphql';

        if ($method === 'POST') {
            if (! in_array($last, self::READING_WORDS, true) && ! isset(self::READING_POSTS[$key][$path])) {
                $this->no("{$at}.path", 'post_not_known_to_read');
            }

            if (! is_string($ask['reading'] ?? null) || preg_match('~https://\S+~', $ask['reading']) !== 1) {
                $this->no("{$at}.reading", 'post_without_proof');
            }

            if (! is_array($ask['body'] ?? null)) {
                $this->no("{$at}.body", 'missing');
            }
        } elseif ($method !== 'GET') {
            $this->no("{$at}.method", 'method_changes');
        } elseif (isset($ask['body'])) {
            $this->no("{$at}.body", 'body_with_get');
        }

        // Its path names a deed, and its documentation says that nothing but a report is made by it.
        if ((self::isADeed($path) && ! isset(self::READING_POSTS[$key][$path])) || self::saysItChanges($ask['query'] ?? [])) {
            $this->no("{$at}.path", 'path_changes');
        }

        // What a graph is told is judged by its whole text below.
        if (self::saysItChanges($isGraph ? array_diff_key((array) ($ask['body'] ?? []), ['query' => 1]) : $ask['body'] ?? [])) {
            $this->no("{$at}.body", 'path_changes');
        }

        if ($method === 'POST' && in_array($last, self::READS_OR_CHANGES, true) && self::namesAState([$ask['body'] ?? [], $ask['query'] ?? []])) {
            $this->no("{$at}.body", 'path_changes');
        }

        if ($isGraph) {
            $text = $ask['body']['query'] ?? null;

            if (! is_string($text) || ! self::onlyReads($text)) {
                $this->no("{$at}.body.query", 'graph_changes');
            }
        }

        $this->blanks("{$at}.path", $path, $settings, $words);

        foreach (['query', 'body'] as $part) {
            foreach ((array) ($ask[$part] ?? []) as $name => $value) {
                if (! ($isGraph && $part === 'body' && $name === 'query')) {
                    $this->blanks("{$at}.{$part}.{$name}", $value, $settings, $words);
                }
            }
        }

        $this->headers($at, $ask['headers'] ?? [], $settings, $words);
        $this->among("{$at}.answer", $ask['answer'] ?? 'json', self::ANSWERS);
        $this->among("{$at}.body_as", $ask['body_as'] ?? 'json', ['json', 'form']);

        if (isset($ask['content']) && (! is_string($ask['content']) || preg_match('~^application/[a-z0-9.+-]*json[a-z0-9.+-]*$~D', $ask['content']) !== 1)) {
            $this->no("{$at}.content", 'unknown_word');
        }

        if (($ask['answer'] ?? 'json') === 'text' && ! Known::has(Known::FORMAT, $ask['format'] ?? null)) {
            $this->no("{$at}.format", 'unknown_adapter');
        }

        $table = (array) ($ask['table'] ?? []);
        $this->onlyThese("{$at}.table", $table, ['separator', 'encoding', 'skip', 'decimal', 'thousands']);
        $this->among("{$at}.table.separator", $table['separator'] ?? ',', [',', ';', "\t", '|']);
        $this->among("{$at}.table.encoding", $table['encoding'] ?? 'utf-8', Table::ENCODINGS);
        $this->among("{$at}.table.decimal", $table['decimal'] ?? '.', ['.', ',']);
        $this->among("{$at}.table.thousands", $table['thousands'] ?? '', ['', ',', '.', ' ', "'"]);

        foreach ((array) ($ask['told_as'] ?? []) as $kind) {
            if (! is_string($kind) || str_contains(strtolower($kind), 'html')) {
                $this->no("{$at}.told_as", 'page_as_answer');
            }
        }

        foreach ((array) ($ask['must'] ?? []) as $place) {
            Place::isOne($place) || $this->no("{$at}.must", 'not_a_place');
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $words
     */
    private function headers(string $at, mixed $headers, array $settings, array $words = []): void
    {
        foreach ((array) $headers as $name => $value) {
            if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9-]{0,63}$/D', $name) !== 1 || in_array(strtolower($name), self::NOT_A_HEADER, true) || ! is_string($value) || preg_match('/^[\x20-\x7e]{0,200}$/D', $value) !== 1) {
                $this->no("{$at}.headers.{$name}", 'header_unfit');
            }

            // Some name what is to be done in a header, and one address then stands for everything they can do.
            if (is_string($value) && strtolower((string) $name) === 'x-amz-target' && self::saysItChanges((string) preg_replace('/^.*\./', '', $value), 'action')) {
                $this->no("{$at}.headers.{$name}", 'path_changes');
            }

            // `{once}` is a number of its own for each question, which some want in order to find it again.
            $this->blanks("{$at}.headers.{$name}", $value, $settings, ['once', ...array_intersect(['source'], $words)]);
        }
    }

    /**
     * Whether what goes along with a question says that something is to be changed, however deep it stands: by a word
     * under a name that tells what to do, or by a text that does.
     */
    private static function saysItChanges(mixed $told, string $under = ''): bool
    {
        if (is_array($told)) {
            return array_any($told, static fn (mixed $one, int|string $name): bool => self::saysItChanges($one, is_int($name) ? $under : strtolower($name)));
        }

        if (! is_string($told)) {
            return false;
        }

        if (in_array($under, self::SAYS_WHAT_TO_DO, true) && (preg_match('/^(?:get|list|read|search|query|describe)/i', $told) !== 1 || self::isADeed($told))) {
            return true;
        }

        return preg_match(self::TEXT_CHANGES, self::withoutRemarks($told) ?? $told) !== 0;
    }

    /** Whether a path, or the word for an act, says that something is changed: `/orders/9/refund`, `/cancelOrder`. */
    public static function isADeed(string $path): bool
    {
        return preg_match(self::CHANGES, self::apart($path)) === 1;
    }

    /** @param  array<array-key, mixed>  $told */
    private static function namesAState(array $told): bool
    {
        return array_any($told, static fn (mixed $one, int|string $name): bool => preg_match(self::A_STATE, strtolower(self::apart((string) $name))) === 1 || (is_array($one) && self::namesAState($one)));
    }

    /** `cancelOrder` as the words it is made of. */
    private static function apart(string $name): string
    {
        return (string) preg_replace(['/([a-z0-9])([A-Z])/', '/([A-Z])([A-Z][a-z])/'], '$1_$2', $name);
    }

    /** @return ?string null where the text is too tangled to be taken apart */
    private static function withoutRemarks(string $text): ?string
    {
        return preg_replace(['/^\xEF\xBB\xBF/', '/"""[\s\S]*?"""/', '/"(?:[^"\\\\\n]|\\\\.)*"/', '/#[^\n]*/', '~/\*[\s\S]*?\*/~', '/--[^\n]*/'], ' ', $text);
    }

    /** Text of a question to a graph: every part of it at the top is a query or a fragment. */
    public static function onlyReads(string $text): bool
    {
        $bare = (string) preg_replace(['/"""[\s\S]*?"""/', '/"(?:[^"\\\\\n]|\\\\.)*"/', '/#[^\n]*/'], ' ', $text);

        if (preg_match('/^\s*query\b/', $bare) !== 1 || str_contains($bare, '"')) {
            return false;
        }

        [$depth, $top] = [0, ''];

        foreach (str_split($bare) as $sign) {
            $depth += match ($sign) {
                '{', '(', '[' => 1, '}', ')', ']' => -1, default => 0
            };
            $top .= $depth === 0 ? $sign : '';

            if ($depth < 0) {
                return false;
            }
        }

        return $depth === 0 && preg_match('/^(?:\s*(?:query(?:\s+\w+)?|fragment\s+\w+\s+on\s+\w+)\s*(?:@\w+\s*)*[)}\]]?\s*[)}\]]?)+$/', $top) === 1 && preg_match('/\b(?:mutation|subscription)\b/i', $top) !== 1;
    }

    /** @param  array<array-key, mixed>  $ask */
    private function pages(string $at, mixed $told, array $ask): void
    {
        $told = is_array($told) ? $told : [];
        $kind = is_string($told['kind'] ?? null) ? $told['kind'] : null;
        $this->among("{$at}.kind", $kind, self::PAGES);
        $this->onlyThese($at, $told, ['kind', 'param', 'from', 'of', 'of_is', 'next', 'more', 'words', 'size', 'sorted_by']);
        $filled = Blanks::in([$ask['path'] ?? '', $ask['query'] ?? [], $ask['body'] ?? []]);
        $turned = ['number' => 'page', 'offset' => 'offset', 'cursor' => 'cursor'][$kind] ?? null;

        if ($turned !== null && ! is_string($told['param'] ?? null) && ! in_array($turned, $filled, true)) {
            $this->no("{$at}.param", 'missing');
        }

        foreach (match ($kind) {
            'cursor', 'address' => ['next'], default => []
        } as $must) {
            Place::isOne($told[$must] ?? null) || $this->no("{$at}.{$must}", 'not_a_place');
        }

        foreach (['of', 'more'] as $may) {
            if (isset($told[$may]) && ! Place::isOne($told[$may])) {
                $this->no("{$at}.{$may}", 'not_a_place');
            }
        }

        // Without them the next address could bring in a word nobody named.
        if (in_array($kind, ['link', 'address'], true) && ((array) ($told['words'] ?? []) === [] || array_any((array) $told['words'], static fn (mixed $word): bool => ! is_string($word)))) {
            $this->no("{$at}.words", 'missing');
        }

        if (in_array($kind, ['number', 'offset'], true) && ! isset($told['of']) && ! is_int($ask['size'] ?? null)) {
            $this->no("{$at}.of", 'end_unknown');
        }

        if (isset($told['of_is'])) {
            $this->among("{$at}.of_is", $told['of_is'], ['rows', 'pages']);
        }
    }

    /** @param  array<array-key, mixed>  $told */
    private function rows(string $at, array $told): void
    {
        if (! is_string($told['rows'] ?? null) || ($told['rows'] !== '' && ! Place::isOne($told['rows']))) {
            $this->no("{$at}.rows", 'not_a_place');
        }

        foreach ((array) ($told['must'] ?? []) as $place) {
            Place::isOne($place) || $this->no("{$at}.must", 'not_a_place');
        }

        if (! in_array($told['one_row'] ?? false, [true, false, 'list'], true) || (($told['one_row'] ?? false) === 'list' && ! isset($told['shape']))) {
            $this->no("{$at}.one_row", 'unknown_word');
        }

        // "No rows" and "another answer" would look the same.
        if (($told['rows_may_miss'] ?? false) === true && (array) ($told['must'] ?? []) === []) {
            $this->no("{$at}.must", 'missing');
        }
    }

    private function keepIf(string $at, mixed $told): void
    {
        foreach (is_array($told) ? $told : [''] as $place => $values) {
            $values = is_array($values) && array_keys($values) === ['not'] ? $values['not'] : $values;

            if (! Place::isOne($place) || ! is_array($values) || $values === [] || array_any($values, static fn (mixed $one): bool => is_array($one))) {
                $this->no("{$at}.{$place}", 'not_a_place');
            }
        }
    }

    /** @param  list<string>  $currencies  fields of what it belongs to that say a currency */
    private function map(string $at, Dataset $dataset, mixed $map, bool $isChild, array $currencies): void
    {
        if (! is_array($map) || $map === []) {
            $this->no($at, 'missing');

            return;
        }

        foreach ($isChild ? ['key'] : ['key'] as $must) {
            isset($map[$must]) || $this->no("{$at}.{$must}", 'missing');
        }

        foreach ($dataset->required() as $field) {
            // An amount of a child may lean on the currency of its parent.
            if (! isset($map[$field]) && ! ($field === 'currency' && $isChild && in_array('currency', $currencies, true))) {
                $this->no("{$at}.{$field}", 'required_field');
            }
        }

        foreach ($map as $field => $told) {
            $type = in_array($field, self::OF_EVERY_ROW, true) && ! ($isChild && $field !== 'key')
                ? Field::read($field, ['key' => 'key', 'seen_at' => 'moment', 'is_gone' => 'flag'][$field])
                : $dataset->fields[$field] ?? null;

            if ($type === null) {
                $this->no("{$at}.{$field}", 'unknown_field');

                continue;
            }

            $why = FieldTold::whyNot($type, $told);

            if ($why !== null) {
                $this->no("{$at}.{$field}", $why);

                continue;
            }

            $read = FieldTold::read($type, $told);

            if ($read->needsACurrency() && ! isset($map[$read->currencyField]) && ! in_array($read->currencyField, $currencies, true)) {
                $this->no("{$at}.{$field}", 'currency_nowhere');
            }
        }

        if (array_any($dataset->fields, static fn (Field $field): bool => $field->type === 'money' && WhatWasTaken::currencyOf($field) === 'currency' && isset($map[$field->key])) && isset($dataset->fields['currency']) && ! isset($map['currency']) && ! in_array('currency', $currencies, true)) {
            $this->no("{$at}.currency", 'currency_nowhere');
        }
    }

    /**
     * @param  array<array-key, mixed>  $datasets
     * @param  array<array-key, mixed>  $hosts
     */
    private function messages(mixed $told, array $datasets, array $hosts): void
    {
        if ($told === null) {
            return;
        }

        if (! is_array($told) || ! is_array($told['signed'] ?? null)) {
            $this->no('messages.signed', 'missing');

            return;
        }

        $this->onlyThese('messages', $told, ['signed', 'once', 'kind', 'means', 'source', 'takes', 'how', 'secrets']);
        $signed = $told['signed'];
        $this->onlyThese('messages.signed', $signed, ['kind', 'header', 'before', 'parts', 'over', 'as', 'moment', 'within_minutes']);
        $this->among('messages.signed.kind', $signed['kind'] ?? null, ['hmac_sha256', 'hmac_sha1', 'hmac_sha512', 'token']);
        $this->among('messages.signed.over', $signed['over'] ?? 'body', ['body', 't.body']);
        $this->among('messages.signed.as', $signed['as'] ?? 'hex', ['hex', 'base64']);
        $this->among('messages.secrets', $told['secrets'] ?? Messages::OURS, [Messages::OURS, Messages::THEIRS]);
        is_string($signed['header'] ?? null) && preg_match('/^[A-Za-z0-9-]{1,64}$/D', $signed['header']) === 1 || $this->no('messages.signed.header', 'missing');
        is_string($signed['before'] ?? '') || $this->no('messages.signed.before', 'unknown_word');
        $parts = $signed['parts'] ?? null;

        if ($parts !== null && (! is_array($parts) || array_any([...$parts, $parts['mark'] ?? null], static fn (mixed $one): bool => ! is_string($one) || preg_match('/^[a-z0-9_]{1,16}$/iD', $one) !== 1))) {
            $this->no('messages.signed.parts', 'unknown_word');
        }

        if (isset($signed['moment']) && (! is_string($signed['moment']) || preg_match('/^[A-Za-z0-9-]{1,64}$/D', $signed['moment']) !== 1)) {
            $this->no('messages.signed.moment', 'missing');
        }

        if (! is_int($signed['within_minutes'] ?? 5) || ($signed['within_minutes'] ?? 5) < 1 || ($signed['within_minutes'] ?? 5) > 60) {
            $this->no('messages.signed.within_minutes', 'out_of_bounds');
        }

        if (($signed['over'] ?? 'body') === 't.body' && ! isset($signed['moment']) && ! (is_array($parts) && isset($parts['moment']))) {
            $this->no('messages.signed.moment', 'missing');
        }

        foreach (['once', 'kind', 'source'] as $place) {
            $given = $told[$place] ?? null;

            // Some name the store by the address it is read at and not by its number.
            if ($place === 'source' && is_array($given)) {
                array_keys($given) === [0, 1] && in_array($given[1], $hosts, true) || $this->no('messages.source', 'host_not_named');
                $given = $given[0] ?? '';
            }

            if (($given !== null || $place !== 'source') && ! (is_string($given) && $given !== '' && (Messages::isAHeader($given) || Place::isOne($given)))) {
                $this->no("messages.{$place}", 'missing');
            }
        }

        $takes = $told['takes'] ?? false;
        is_bool($takes) || $this->no('messages.takes', 'unknown_word');
        $meant = [];

        foreach ((array) ($told['means'] ?? []) as $kind => $means) {
            $dataset = is_array($means) ? ($means[0] ?? null) : null;

            if (! is_string($dataset) || ! isset($datasets[$dataset]) || ! Place::isOne($means[1] ?? null) || (isset($means[2]) && ! Place::isOne($means[2]))) {
                $this->no("messages.means.{$kind}", 'unknown_dataset');

                continue;
            }

            $meant[$dataset] = true;
            $takes === true || isset($datasets[$dataset]['one']) || $this->no("messages.means.{$kind}", 'no_question_for_one');
            // Two states come in any order, and a row is not whole where a further question belongs to it.
            $takes !== true || (isset($datasets[$dataset]['map']['seen_at']) && ! isset($datasets[$dataset]['then'])) || $this->no("messages.means.{$kind}", 'not_a_whole_row');
        }

        // What is taken as it stands has to be signed with everything that says what it is.
        if ($takes === true && (in_array($signed['kind'] ?? null, ['token', 'hmac_sha1'], true) || (count($meant) > 1 && is_string($told['kind'] ?? null) && Messages::isAHeader($told['kind'])))) {
            $this->no('messages.takes', 'not_signed_well_enough');
        }

        $this->words('messages.how', $told['how'] ?? null);
    }

    /**
     * Every place that is filled has something to be filled with.
     *
     * @param  array<string, array<string, mixed>>  $settings
     * @param  list<string>  $words
     * @param  list<string>  $secrets  only where a right is made of them
     */
    private function blanks(string $at, mixed $template, array $settings, array $words, array $secrets = []): void
    {
        foreach (Blanks::in($template) as $blank) {
            if (! isset($settings[$blank]) && ! in_array($blank, $words, true) && ! in_array($blank, array_map(static fn (string $one): string => 'secret:'.$one, $secrets), true)) {
                $this->no($at, 'blank_unknown');
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $ask
     * @param  list<string>  $hosts
     */
    private function host(string $at, array $ask, array $hosts): void
    {
        if (isset($ask['host']) && ! in_array($ask['host'], $hosts, true)) {
            $this->no("{$at}.host", 'host_not_named');
        }
    }

    private function costs(string $at, mixed $told): void
    {
        $this->words($at, $told);
        $each = is_array($told) ? ($told['each'] ?? null) : null;

        if ($each !== null && (! is_array($each) || preg_match('/^\d{1,6}(\.\d{1,6})?$/D', (string) ($each['amount'] ?? '')) !== 1 || preg_match('/[1-9]/', (string) $each['amount']) !== 1 || preg_match('/^[A-Z]{3}$/D', (string) ($each['currency'] ?? '')) !== 1)) {
            $this->no("{$at}.each", 'not_a_price');
        }
    }

    private function retired(mixed $told): void
    {
        if ($told === null || is_string($told)) {
            return;
        }

        $this->words('retired', $told);
        $to = is_array($told) ? ($told['to'] ?? null) : null;

        if ($to !== null && (! is_string($to) || preg_match('/^[a-z][a-z0-9_]{1,62}$/D', $to) !== 1)) {
            $this->no('retired.to', 'not_a_key');
        }
    }

    private function words(string $at, mixed $told): void
    {
        if (! is_array($told) || trim((string) (is_string($told['en'] ?? null) ? $told['en'] : '')) === '' || trim((string) (is_string($told['ar'] ?? null) ? $told['ar'] : '')) === '') {
            $this->no($at, 'words_missing');
        }
    }

    /** @param  list<string>  $words */
    private function among(string $at, mixed $given, array $words): void
    {
        if (! in_array($given, $words, true)) {
            $this->no($at, $given === null ? 'missing' : 'unknown_word');
        }
    }

    /**
     * A word the contract does not know is a mistake or a wish, and either way nothing would come of it.
     *
     * @param  array<array-key, mixed>  $told
     * @param  list<string>  $known
     */
    private function onlyThese(string $at, array $told, array $known): void
    {
        foreach (array_diff(array_map(strval(...), array_keys($told)), $known) as $unknown) {
            $this->no(ltrim("{$at}.{$unknown}", '.'), 'unknown_word');
        }
    }
}
