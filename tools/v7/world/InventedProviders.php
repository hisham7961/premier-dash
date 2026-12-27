<?php

declare(strict_types=1);

namespace World;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectAccount;

/**
 * The providers nobody can sign up with: a manifest for each, held to the same check as those of real ones, and the
 * two questions that are asked when an account is connected. Their hosts end in `.example`, and none is ever reached.
 */
final class InventedProviders implements GivesManifests
{
    /** Names, area, kind of source, datasets. */
    private const ALL = [
        'invented_shop' => ['Marsa Shop', 'متجر مرسى', 'commerce', 'store', ['orders', 'returns', 'listings', 'promotions']],
        'invented_market' => ['Nakhla Marketplace', 'سوق نخلة', 'commerce', 'marketplace', ['orders', 'returns', 'payouts']],
        'invented_pay' => ['Tadfuq Pay', 'تدفّق للدفع', 'payments', 'payment_account', ['charges', 'refunds', 'disputes', 'payouts']],
        'invented_later' => ['Taqseet Later', 'تقسيط لاحقاً', 'payments', 'payment_account', ['charges', 'refunds', 'payouts']],
        'invented_bank' => ['Rimal Bank', 'بنك رمال', 'banking', 'bank_account', ['movements', 'balances']],
        'invented_ads' => ['Dalil Ads', 'إعلانات دليل', 'marketing', 'ad_account', ['campaigns', 'creatives', 'ad_days']],
        'invented_social' => ['Majlis Social', 'مجلس الاجتماعي', 'marketing', 'ad_account', ['campaigns', 'creatives', 'ad_days']],
        'invented_analytics' => ['Athar Analytics', 'تحليلات أثر', 'marketing', 'web_property', ['web_days', 'search_days']],
        'invented_carrier' => ['Qafila Express', 'قافلة إكسبرس', 'logistics', 'carrier', ['parcels', 'payouts']],
        'invented_courier' => ['Sahra Cargo', 'صحراء للشحن', 'logistics', 'carrier', ['parcels']],
        'invented_warehouse' => ['Rafid Warehouse', 'مستودع رافد', 'logistics', 'warehouse', ['stock', 'defects']],
        'invented_imports' => ['Mina Imports', 'ميناء للاستيراد', 'logistics', 'system', ['supplies', 'freights']],
        'invented_desk' => ['Diwan Desk', 'مكتب ديوان', 'own', 'system', ['case_events']],
        'invented_cloud' => ['Sahab Cloud', 'سحاب', 'technology', 'project', ['cost_lines', 'usage_days', 'resources']],
        'invented_watch' => ['Yaqiz Monitoring', 'يقظ للمراقبة', 'technology', 'project', ['service_checks', 'incidents']],
        'invented_code' => ['Mirsal Code', 'مرسال للشيفرة', 'technology', 'project', ['work_items']],
        'invented_billing' => ['Ishtirak Billing', 'اشتراك للفوترة', 'technology', 'project', ['plans', 'subscriptions', 'bills']],
        'invented_apps' => ['Dawam in the app store', 'دوام في متجر التطبيقات', 'technology', 'app', ['usage_days']],
    ];

    public function origin(): string
    {
        return ConnectAccount::SHIPPED;
    }

    public function all(?int $company = null): array
    {
        return array_map(self::manifest(...), array_keys(self::ALL));
    }

    public function find(string $provider, ?int $version, int $company): ?array
    {
        return isset(self::ALL[$provider]) && in_array($version, [null, 1], true) ? self::manifest($provider) : null;
    }

    public static function host(string $provider): string
    {
        return 'api.'.str_replace('_', '-', $provider).'.example';
    }

    /** @return array<string, mixed> */
    public static function manifest(string $provider): array
    {
        [$name, $nameAr, $area, $kind, $datasets] = self::ALL[$provider];
        // One of them runs on a server of the company's own, so that a host is asked for and let through.
        $isOwn = $provider === 'invented_desk';
        $documents = 'https://docs.'.str_replace('_', '-', $provider).'.example/reading';

        return [
            'key' => $provider, 'version' => 1, 'names' => ['en' => $name.' (example)', 'ar' => $nameAr.' (مثال)'], 'area' => $area,
            'api' => ['version' => '1', 'read_on' => '2026-12-26', 'documents' => ['reading' => $documents]],
            'hosts' => [$isOwn ? '{own:server}' : self::host($provider)],
            ...($isOwn ? ['settings' => [['key' => 'server', 'names' => ['en' => 'Its server', 'ar' => 'خادمه'], 'example' => self::host($provider), 'is' => 'host']]] : []),
            'auth' => [
                'kind' => 'header', 'name' => 'X-Invented-Token', 'reads' => ['read_everything'], 'refuses' => ['write_*'],
                'secrets' => [['key' => 'token', 'names' => ['en' => 'Access token', 'ar' => 'رمز الوصول'], 'says' => ['en' => 'Any words will do: nobody checks them.', 'ar' => 'أي كلمات تكفي، فلا أحد يتحقق منها.']]],
                'granted' => ['path' => '/v1/rights', 'rows' => 'rights', 'field' => 'name'],
                'how' => ['en' => 'This provider was invented for looking at pages. There is nothing to sign in to.', 'ar' => 'هذا المزوّد مُختلق لمعاينة الصفحات، ولا يوجد ما يُسجَّل الدخول إليه.'],
            ],
            'probe' => ['path' => '/v1/me', 'must' => ['id'], 'name' => 'name'],
            'sources' => ['kind' => $kind, 'list' => ['ask' => ['path' => '/v1/sources', 'query' => ['after' => '{cursor}']], 'pages' => ['kind' => 'cursor', 'next' => 'after'], 'rows' => 'data', 'key' => 'id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'zone']],
            'limits' => ['every_ms' => 0, 'again_after' => 'Retry-After', 'a_day' => null],
            'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.code', 'words' => ['token_revoked' => 'authority_ended']]]],
            'datasets' => array_combine($datasets, array_map(self::reads(...), $datasets)),
            'gaps' => ['en' => ['Everything it tells is made up'], 'ar' => ['كل ما يقوله مُختلق']],
            'costs' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function reads(string $key): array
    {
        $dataset = Datasets::get($key);

        return [
            'ask' => ['path' => '/v1/sources/{source}/'.$key, 'query' => ['after' => '{cursor}', 'changed_since' => '{since}', 'limit' => '{size}'], 'size' => 500],
            'pages' => ['kind' => 'cursor', 'next' => 'after'], 'rows' => 'data', 'must' => ['data'], 'rows_may_miss' => false,
            // A store counts all it has every evening: asked only for what moved, every article nobody touched would be gone.
            'by' => $key === 'stock' ? ['kind' => 'day', 'overlap_days' => 3, 'as' => 'date'] : ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 1_000], 'every_minutes' => ['least' => 10, 'usual' => 1_440],
            'map' => ['key' => 'key', 'seen_at' => 'changed_at'] + self::fields($dataset),
            ...($dataset->children === [] ? [] : ['with' => array_map(static fn (Dataset $part): array => ['rows' => $part->key, 'map' => ['key' => 'key'] + self::fields($part)], $dataset->children)]),
        ];
    }

    /** @return array<string, mixed> each field under its own name */
    private static function fields(Dataset $dataset): array
    {
        $map = [];

        foreach ($dataset->fields as $name => $field) {
            // `source` alone is the word for the source itself.
            $where = $name === 'source' ? 'came_from' : $name;

            if ($name !== 'seen_at') {
                $map[$name] = match ($field->type) {
                    'one_of' => [$where, 'one_of' => array_combine($field->words, $field->words)],
                    'person' => [$where, 'person:customer'],
                    'list' => ['list_of' => $where],
                    'map' => ['map_of' => $where],
                    default => $where,
                };
            }
        }

        return $map;
    }
}
